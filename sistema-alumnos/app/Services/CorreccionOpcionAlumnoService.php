<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\AlumnoMateria;
use App\Models\Materia;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\PeriodoEscolar;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Corrección de la opción de CA/FL de un alumno por el administrador (Plan 13, RN-CAFL-10).
 * Registra, cambia o quita la opción mientras el alumno no tenga calificaciones en la que tiene. Todo se valida con el alumno bloqueado.
 * Al cambiarla, quita sus inscripciones de la opción anterior en el periodo vigente (el historial no se toca, RN-CAFL-14) y lo inscribe
 * en la oferta de la nueva si ya existe. No se rechaza por cupo ni por choque de horario: se aplica y se avisa (RN-CAFL-06).
 */
class CorreccionOpcionAlumnoService
{
    // Códigos del resultado de cambiar(): el controlador los traduce a respuestas
    public const CODIGO_OK = 'ok';
    public const CODIGO_SIN_CAMBIO = 'sin_cambio';
    public const CODIGO_NO_PERMITIDO = 'no_permitido';
    public const CODIGO_BLOQUEADA = 'bloqueada';

    public function __construct(
        private InscripcionAutomaticaService $inscripcion,
        private ChoqueHorarioService $choques,
    ) {
    }

    /**
     * Pone la opción de un tipo (CA o FL) del alumno; $idOpcion = null la quita.
     * Devuelve ['ok' => bool, 'codigo' => CODIGO_*, 'mensaje' => texto, 'avisos' => [textos]]; si no es ok, no se guardó nada.
     * Los avisos (sobrecupo, choque de horario, sin oferta abierta) no impiden el cambio.
     */
    public function cambiar(Alumno $alumno, int $tipo, ?int $idOpcion): array
    {
        return DB::transaction(function () use ($alumno, $tipo, $idOpcion) {
            $alumno = Alumno::lockForUpdate()->findOrFail($alumno->id_alumno);
            $siglas = OpcionCaFl::SIGLAS[$tipo];
            $columna = $tipo === OpcionCaFl::TIPO_CA ? 'id_opcion_ca' : 'id_opcion_fl';

            if ($alumno->usuario->estado !== User::ESTADO_ACTIVO) {
                return $this->fallo(self::CODIGO_NO_PERMITIDO, 'El alumno está de baja. Reactívalo para poder modificar su opción.');
            }

            if (! $alumno->puedeTenerOpcion($tipo)) {
                return $this->fallo(self::CODIGO_NO_PERMITIDO, "La {$siglas} se registra desde " . OpcionCaFl::SEMESTRES[$tipo][0] . '.º semestre.');
            }

            $nueva = null;

            if ($idOpcion !== null) {
                $nueva = OpcionCaFl::find($idOpcion);

                if (! $nueva || $nueva->tipo !== $tipo) {
                    return $this->fallo(self::CODIGO_NO_PERMITIDO, "Esa opción no es una opción de {$siglas}.");
                }
            }

            $anterior = $alumno->{$columna};

            if ($anterior === $idOpcion) {
                return $this->fallo(self::CODIGO_SIN_CAMBIO, 'La opción ya estaba registrada así. No se cambió nada.');
            }

            // Con calificaciones en la opción actual ya no se puede cambiar ni quitar
            if ($anterior !== null && $alumno->tieneCalificacionesEnOpcion($tipo)) {
                return $this->fallo(self::CODIGO_BLOQUEADA, 'El alumno ya tiene calificaciones en su opción actual: no se puede cambiar ni quitar.');
            }

            $alumno->forceFill([$columna => $idOpcion])->save();

            $avisos = $this->actualizarInscripciones($alumno, $tipo, $anterior, $nueva);

            $mensaje = $nueva
                ? "La {$siglas} del alumno quedó registrada: {$nueva->nombre}."
                : "Se quitó la {$siglas} del alumno.";

            return ['ok' => true, 'codigo' => self::CODIGO_OK, 'mensaje' => $mensaje, 'avisos' => $avisos];
        });
    }

    /**
     * Ajusta las inscripciones del periodo vigente (si no ha terminado): quita las de la opción anterior e inscribe en la nueva.
     * Devuelve los avisos que correspondan.
     */
    private function actualizarInscripciones(Alumno $alumno, int $tipo, ?int $anterior, ?OpcionCaFl $nueva): array
    {
        $periodo = PeriodoEscolar::vigente();

        if (! $periodo || $periodo->fecha_fin->toDateString() < now()->toDateString()) {
            return [];
        }

        if ($anterior !== null) {
            AlumnoMateria::where('id_alumno', $alumno->id_alumno)
                ->where('id_periodo', $periodo->id)
                ->whereIn('id_materia', Materia::where('id_opcion', $anterior)->select('id'))
                ->delete();
        }

        if ($nueva === null) {
            return [];
        }

        $oferta = $this->inscripcion->inscribirAlumno($alumno, $tipo, $periodo->id);

        if ($oferta === null) {
            return $this->avisoSinOferta($alumno, $nueva);
        }

        $oferta->load(['materia', 'clases']);
        $avisos = [];

        if ($oferta->sobrecupo() > 0) {
            $avisos[] = "La oferta de {$nueva->nombre} quedó con {$oferta->totalInscritos()} inscritos y su cupo es de {$oferta->capacidad_max}.";
        }

        // Choque con su grupo o con otras ofertas (la oferta propia no cuenta)
        foreach ($this->choques->choques($alumno, $oferta) as $choque) {
            $avisos[] = "La clase de {$nueva->nombre} choca con su horario: {$choque}.";
        }

        return $avisos;
    }

    // Aviso cuando la opción nueva todavía no tiene oferta para el semestre del alumno
    private function avisoSinOferta(Alumno $alumno, OpcionCaFl $opcion): array
    {
        $hayMateria = Materia::where('id_opcion', $opcion->id)->where('semestre', $alumno->semestre)->exists();

        return [$hayMateria
            ? "{$opcion->nombre} todavía no tiene oferta abierta en este periodo: se inscribirá al alumno cuando se abra."
            : "{$opcion->nombre} no tiene materia en {$alumno->semestre}.º semestre: no hay nada que inscribir este semestre."];
    }

    private function fallo(string $codigo, string $mensaje): array
    {
        return ['ok' => false, 'codigo' => $codigo, 'mensaje' => $mensaje, 'avisos' => []];
    }
}
