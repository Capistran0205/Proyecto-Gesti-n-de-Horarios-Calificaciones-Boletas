<?php

namespace App\Services;

use App\Models\CalificacionAlumno;
use App\Models\CalificacionCriterio;
use App\Models\Docente;
use App\Support\Calificacion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Captura de calificaciones por criterio (Plan 09, HU-11), para grupos y para ofertas de CA/FL.
 * El docente escribe los puntos de cada alumno en cada criterio del bloque; la calificación del bloque es la suma,
 * con piso de 5 y máximo de 10, y se guarda en calificacion_alumno junto con los puntos en calificacion_criterio, en una sola transacción.
 * Reglas: solo se captura con los tres bloques definidos (CriteriosEvaluacionService::capturaHabilitada), se revisa otra vez al guardar;
 * un punto vacío es "sin capturar" y 0 es un valor válido; la fila de un alumno se captura completa o no se captura;
 * una fila totalmente vacía se ignora (nunca se borran calificaciones).
 * En CA/FL el grupo va vacío ($idGrupo = null): se califica sin grupo.
 */
class CapturaCalificacionesService
{
    // Un punto: uno o dos dígitos y, si acaso, un solo decimal con punto (0, 4.5, 10)
    private const PATRON_PUNTO = '/^\d{1,2}(\.\d)?$/';

    public function __construct(private CriteriosEvaluacionService $criterios)
    {
    }

    /**
     * Puntos ya capturados de un conjunto de alumnos en los criterios de un bloque: [id_alumno => [id_criterio => 'x.x']].
     * Los alumnos o criterios sin captura simplemente no aparecen.
     */
    public function puntosCapturados(Collection $criterios, array $idsAlumnos): array
    {
        $puntos = [];

        CalificacionCriterio::whereIn('id_criterio', $criterios->pluck('id'))
            ->whereIn('id_alumno', $idsAlumnos)
            ->get()
            ->each(function ($fila) use (&$puntos) {
                $puntos[$fila->id_alumno][$fila->id_criterio] = number_format((float) $fila->puntaje_obtenido, 1, '.', '');
            });

        return $puntos;
    }

    /**
     * Guarda la captura de un bloque.
     * $matriz: [id_alumno => [id_criterio => punto]] tal como llega del formulario ('' o null = sin capturar).
     * $idsPermitidos: alumnos que el docente puede calificar aquí (los del grupo o los inscritos en la oferta); cualquier otro se rechaza.
     * Los errores se reúnen por alumno con la llave "calificaciones.{id_alumno}" y los generales con "calificaciones".
     * Devuelve ['guardadas' => cuántos alumnos, 'primera_captura' => si el bloque no tenía calificaciones antes (quedó bloqueado)].
     */
    public function guardar(Docente $docente, int $idMateria, int $idPeriodo, int $bloque, ?int $idGrupo, array $idsPermitidos, array $matriz): array
    {
        return DB::transaction(function () use ($docente, $idMateria, $idPeriodo, $bloque, $idGrupo, $idsPermitidos, $matriz) {
            // Mismo candado que al guardar criterios: no se edita un bloque mientras se captura su primera calificación
            $this->criterios->bloquearDocente($docente->id_docente);

            $faltantes = $this->criterios->bloquesFaltantes($docente->id_docente, $idMateria, $idPeriodo);
            if ($faltantes !== []) {
                throw ValidationException::withMessages([
                    'calificaciones' => 'No se puede capturar: faltan los criterios del bloque ' . implode(', ', $faltantes) . '.',
                ]);
            }

            $criterios = $this->criterios->criterios($docente->id_docente, $idMateria, $idPeriodo, $bloque)->keyBy('id');
            $calculos = $this->validarYCalcular($criterios, $idsPermitidos, $matriz);

            if ($calculos === []) {
                throw ValidationException::withMessages(['calificaciones' => 'No hay calificaciones por guardar. Captura al menos una.']);
            }

            $primeraCaptura = ! $this->criterios->bloqueBloqueado($docente->id_docente, $idMateria, $idPeriodo, $bloque);

            $filasPuntos = [];
            $filasCalificacion = [];
            foreach ($calculos as $idAlumno => $calculo) {
                foreach ($calculo['puntos'] as $idCriterio => $punto) {
                    $filasPuntos[] = [
                        'id_criterio' => $idCriterio,
                        'id_alumno' => $idAlumno,
                        'puntaje_obtenido' => number_format($punto, 1, '.', ''),
                    ];
                }

                $filasCalificacion[] = [
                    'id_docente' => $docente->id_docente,
                    'id_alumno' => $idAlumno,
                    'id_grupo' => $idGrupo,
                    'id_materia' => $idMateria,
                    'id_periodo' => $idPeriodo,
                    'bloque' => $bloque,
                    'calificacion' => number_format($calculo['calificacion'], 1, '.', ''),
                ];
            }

            // Insertar o actualizar: si el alumno ya tenía puntos o calificación, se cambian; si no, se crean (nunca se duplican)
            DB::table('calificacion_criterio')->upsert($filasPuntos, ['id_criterio', 'id_alumno'], ['puntaje_obtenido']);
            CalificacionAlumno::upsert(
                $filasCalificacion,
                ['id_alumno', 'id_materia', 'id_periodo', 'bloque'],
                ['id_docente', 'id_grupo', 'calificacion']
            );

            return ['guardadas' => count($calculos), 'primera_captura' => $primeraCaptura];
        });
    }

    /**
     * Revisa la matriz y calcula la calificación de cada alumno que trae captura.
     * Devuelve [id_alumno => ['puntos' => [id_criterio => float], 'suma' => float, 'calificacion' => float, 'piso' => bool]]
     * solo con los alumnos que escribieron algo. Si algo está mal, lanza ValidationException con todos los errores juntos.
     */
    public function validarYCalcular(Collection $criterios, array $idsPermitidos, array $matriz): array
    {
        $errores = [];
        $calculos = [];
        $permitidos = array_map('intval', $idsPermitidos);

        foreach ($matriz as $idAlumno => $puntosAlumno) {
            $llave = "calificaciones.{$idAlumno}";

            if (! in_array((int) $idAlumno, $permitidos, true)) {
                $errores['calificaciones'] = 'Hay alumnos que no corresponden a esta captura.';
                continue;
            }

            $puntosAlumno = (array) $puntosAlumno;
            $escritos = array_filter($puntosAlumno, fn ($valor) => $valor !== null && trim((string) $valor) !== '');

            // Fila totalmente vacía: alumno sin capturar todavía, se ignora
            if ($escritos === []) {
                continue;
            }

            // Si llega un criterio que no es del bloque, la captura está manipulada
            if (array_diff(array_map('intval', array_keys($puntosAlumno)), $criterios->keys()->map(fn ($id) => (int) $id)->all()) !== []) {
                $errores[$llave] = 'Los criterios de la captura no corresponden a este bloque.';
                continue;
            }

            $puntos = [];
            $mensaje = null;

            foreach ($criterios as $idCriterio => $criterio) {
                $valor = isset($puntosAlumno[$idCriterio]) ? trim((string) $puntosAlumno[$idCriterio]) : '';

                if ($valor === '') {
                    $mensaje = "Falta «{$criterio->nombre}»: escribe 0 si no obtuvo puntos.";
                    break;
                }
                if (! preg_match(self::PATRON_PUNTO, $valor)) {
                    $mensaje = is_numeric($valor) ? "«{$criterio->nombre}»: usa un solo decimal, por ejemplo 4.5." : "«{$criterio->nombre}»: escribe solo números, con punto para el decimal.";
                    break;
                }
                if ((float) $valor > $criterio->puntaje) {
                    $mensaje = "El máximo de «{$criterio->nombre}» es {$criterio->puntaje}.";
                    break;
                }

                $puntos[$idCriterio] = (float) $valor;
            }

            if ($mensaje !== null) {
                $errores[$llave] = $mensaje;
                continue;
            }

            $calculos[(int) $idAlumno] = ['puntos' => $puntos] + Calificacion::deCriterios($puntos);
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return $calculos;
    }
}
