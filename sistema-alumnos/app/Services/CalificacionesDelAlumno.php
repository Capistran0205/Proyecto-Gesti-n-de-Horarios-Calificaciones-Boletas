<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\Grupo;
use App\Models\PeriodoEscolar;
use App\Support\Calificacion;

/**
 * Calificaciones del alumno en el periodo vigente, una fila por materia del grupo (Planes 10 y 11).
 * La usan "Mis calificaciones" y la boleta, para que ambas muestren exactamente lo mismo.
 * Las materias son las que le corresponden al grupo por semestre y especialidad (las mismas de "Materias del grupo"
 * del horario), tengan o no calificación todavía.
 */
class CalificacionesDelAlumno
{
    public function __construct(private ValidadorHorario $validador)
    {
    }

    /**
     * Devuelve [{id, clave, nombre, bloques => [1 => ?float, 2 => ?float, 3 => ?float], final => ?float}].
     * Un bloque sin capturar vale null; la final es null si falta alguno (App\Support\Calificacion).
     */
    public function filas(Alumno $alumno, Grupo $grupo, PeriodoEscolar $periodo): array
    {
        $capturadas = $alumno->calificacionesDelPeriodo($periodo->id);
        $materias = $this->validador->resumenHorasGrupoPlano($grupo)['materias'];

        return array_map(function ($materia) use ($capturadas) {
            $bloques = [];

            foreach (Calificacion::BLOQUES as $bloque) {
                $bloques[$bloque] = $capturadas[$materia['id']][$bloque] ?? null;
            }

            return [
                'id' => $materia['id'],
                'clave' => $materia['clave'],
                'nombre' => $materia['nombre'],
                'bloques' => $bloques,
                'final' => Calificacion::final($bloques),
            ];
        }, $materias);
    }

    /**
     * Datos de la boleta final de semestre (Plan 11), para la vista previa y el PDF.
     * Disponible solo si el grupo tiene materias y todas tienen los tres bloques capturados; si no, 'incompletas'
     * dice qué materias y qué bloques faltan, y no hay promedio general.
     *
     * [alumno, matricula, semestre, periodo, grupo, especialidad (?string), filas => [{clave, materia, final}],
     *  promedio_general (?float), incompletas => [{clave, nombre, faltan => [bloques]}], disponible (bool)]
     */
    public function boleta(Alumno $alumno, Grupo $grupo, PeriodoEscolar $periodo): array
    {
        $filas = $this->filas($alumno, $grupo, $periodo);
        $incompletas = [];

        foreach ($filas as $fila) {
            $faltan = array_keys(array_filter($fila['bloques'], fn ($valor) => $valor === null));

            if ($faltan !== []) {
                $incompletas[] = ['clave' => $fila['clave'], 'nombre' => $fila['nombre'], 'faltan' => $faltan];
            }
        }

        $disponible = $filas !== [] && $incompletas === [];
        $usuario = $alumno->usuario;

        return [
            'alumno' => $usuario->nombre_completo,
            'matricula' => $usuario->usuario,
            'semestre' => $grupo->semestre,
            'periodo' => $periodo->rango_corto,
            'grupo' => $grupo->nombre_grupo,
            // Solo los grupos de 5.º y 6.º tienen especialidad
            'especialidad' => $grupo->especialidad?->descripcion,
            'filas' => array_map(fn ($fila) => [
                'clave' => $fila['clave'],
                'materia' => $fila['nombre'],
                'final' => $fila['final'],
            ], $filas),
            'promedio_general' => $disponible ? Calificacion::promedioGeneral(array_column($filas, 'final')) : null,
            'incompletas' => $incompletas,
            'disponible' => $disponible,
        ];
    }
}
