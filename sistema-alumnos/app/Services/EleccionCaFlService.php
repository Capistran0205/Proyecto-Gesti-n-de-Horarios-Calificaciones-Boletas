<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\AlumnoMateria;
use App\Models\Materia;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\PeriodoEscolar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Elección de CA/FL del alumno (Plan 13, RN-CAFL-03, 04 y 09).
 * El alumno elige una oferta abierta de su semestre: la CA en 1.º y la FL en 3.º. Al elegir, la opción queda en su registro
 * y se inscribe en esa oferta. Todo se valida de nuevo al guardar, con la oferta bloqueada para respetar el cupo.
 */
class EleccionCaFlService
{
    // Códigos del resultado de elegir(): el controlador los traduce a mensajes y respuestas
    public const CODIGO_OK = 'ok';
    public const CODIGO_NO_PERMITIDO = 'no_permitido';
    public const CODIGO_OFERTA_INVALIDA = 'oferta_invalida';
    public const CODIGO_CUPO = 'cupo';
    public const CODIGO_CHOQUE = 'choque';

    public function __construct(private ChoqueHorarioService $choques)
    {
    }

    /**
     * Motivo por el que el alumno no puede elegir ahora, o null si puede. Lo revisan la pantalla (para no mostrar opciones)
     * y elegir() (para no guardar nada).
     */
    public function motivoNoPuedeElegir(Alumno $alumno, ?PeriodoEscolar $periodo): ?string
    {
        if (! $periodo) {
            return 'No hay un periodo escolar vigente.';
        }

        if ($periodo->fecha_fin->toDateString() < now()->toDateString()) {
            return "El periodo {$periodo->nombre} ya terminó: la opción solo se elige en el periodo vigente.";
        }

        if ($alumno->tipoPorElegir() === null) {
            return 'No te toca elegir una opción en este semestre.';
        }

        if ($alumno->grupoVigente() === null) {
            return 'Todavía no tienes grupo en este periodo. Pide al administrador que te asigne uno para poder elegir.';
        }

        return null;
    }

    /**
     * Ofertas que el alumno puede ver para elegir: las del periodo, del tipo y semestre que le toca y con el horario completo.
     * Cada fila: ['oferta' => OfertaMateria, 'lugares' => n, 'choques' => [textos], 'estado' => 'disponible'|'llena'|'choque'].
     * Una oferta llena o que choca con su horario se muestra, pero no se puede elegir (la llena tiene prioridad sobre el choque).
     */
    public function ofertasParaElegir(Alumno $alumno, PeriodoEscolar $periodo): Collection
    {
        $tipo = $alumno->tipoPorElegir();

        if ($tipo === null) {
            return collect();
        }

        return OfertaMateria::paraElegir($periodo->id, $tipo, $alumno->semestre)->get()
            ->filter(fn (OfertaMateria $oferta) => $oferta->horarioCompleto())
            ->map(function (OfertaMateria $oferta) use ($alumno) {
                $choques = $this->choques->choques($alumno, $oferta);

                return [
                    'oferta' => $oferta,
                    'lugares' => $oferta->lugaresDisponibles(),
                    'choques' => $choques,
                    'estado' => match (true) {
                        $oferta->estaLlena() => 'llena',
                        $choques !== [] => 'choque',
                        default => 'disponible',
                    },
                ];
            })
            ->sortBy(fn (array $fila) => mb_strtolower($fila['oferta']->materia->opcion->nombre))
            ->values();
    }

    /**
     * Guarda la elección del alumno en una transacción: bloquea al alumno y a la oferta, vuelve a validar todo
     * (periodo, tipo y semestre, oferta abierta y completa, cupo y choque), registra su opción y lo inscribe.
     * Devuelve ['ok' => bool, 'codigo' => CODIGO_*, 'mensaje' => texto, 'choques' => [textos]]; si no es ok, no se guardó nada.
     */
    public function elegir(Alumno $alumno, int $idOferta): array
    {
        return DB::transaction(function () use ($alumno, $idOferta) {
            // Primero el alumno y luego la oferta, siempre en ese orden
            $alumno = Alumno::lockForUpdate()->findOrFail($alumno->id_alumno);
            $periodo = PeriodoEscolar::vigente();

            if ($motivo = $this->motivoNoPuedeElegir($alumno, $periodo)) {
                return $this->fallo(self::CODIGO_NO_PERMITIDO, $motivo);
            }

            $oferta = OfertaMateria::lockForUpdate()->find($idOferta);
            $tipo = $alumno->tipoPorElegir();

            if (! $oferta || $oferta->id_periodo !== $periodo->id) {
                return $this->fallo(self::CODIGO_OFERTA_INVALIDA, 'Esa opción ya no está disponible.');
            }

            $oferta->load(['materia.opcion', 'clases']);
            $materia = $oferta->materia;

            if ($materia->tipo !== $tipo || $materia->semestre !== $alumno->semestre
                || $materia->estado !== Materia::ESTADO_ACTIVA || ! $oferta->horarioCompleto()) {
                return $this->fallo(self::CODIGO_OFERTA_INVALIDA, 'Esa opción ya no está disponible.');
            }

            if ($oferta->estaLlena()) {
                return $this->fallo(self::CODIGO_CUPO, "La opción {$materia->opcion->nombre} se llenó mientras decidías. No se guardó nada: elige otra.");
            }

            $choques = $this->choques->choques($alumno, $oferta);

            if ($choques !== []) {
                return $this->fallo(self::CODIGO_CHOQUE, "La opción {$materia->opcion->nombre} choca con tu horario. No se guardó nada.", $choques);
            }

            // La opción queda ligada al alumno y se inscribe en la oferta
            $columna = $tipo === OpcionCaFl::TIPO_CA ? 'id_opcion_ca' : 'id_opcion_fl';
            $alumno->forceFill([$columna => $materia->id_opcion])->save();

            AlumnoMateria::firstOrCreate([
                'id_alumno' => $alumno->id_alumno,
                'id_periodo' => $oferta->id_periodo,
                'id_materia' => $oferta->id_materia,
            ]);

            return ['ok' => true, 'codigo' => self::CODIGO_OK, 'mensaje' => "Quedaste inscrito en {$materia->opcion->nombre}.", 'choques' => []];
        });
    }

    // Resultado de una elección que no se guardó
    private function fallo(string $codigo, string $mensaje, array $choques = []): array
    {
        return ['ok' => false, 'codigo' => $codigo, 'mensaje' => $mensaje, 'choques' => $choques];
    }
}
