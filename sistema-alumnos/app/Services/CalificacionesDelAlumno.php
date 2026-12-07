<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\OpcionCaFl;
use App\Models\PeriodoEscolar;
use App\Support\Calificacion;

/**
 * Calificaciones del alumno en el periodo en curso, una fila por cada materia del grupo (Planes 10 y 11).
 * Las usan "Mis calificaciones" y la boleta, para que las dos muestren exactamente lo mismo.
 * Las materias son las que le tocan al grupo por semestre y especialidad (las mismas de "Materias del grupo" del horario),
 * tengan o no calificación todavía.
 */
class CalificacionesDelAlumno
{
    // ValidadorHorario ya sabe cuáles son las materias de un grupo; aquí se reutiliza para no repetir esa lógica.
    public function __construct(private ValidadorHorario $validador, private BoletaRequisitosService $requisitos)
    {
    }

    /**
     * Devuelve una fila por materia: [{id, clave, nombre, bloques => [1 => ?float, 2 => ?float, 3 => ?float], final => ?float}].
     * Un parcial sin capturar vale null (vacío); la final es null si falta alguno de los tres (se calcula con App\Support\Calificacion).
     */
    public function filas(Alumno $alumno, Grupo $grupo, PeriodoEscolar $periodo): array
    {
        // Calificaciones que el alumno ya tiene en el periodo: [materia => [parcial => calificación]].
        $capturadas = $alumno->calificacionesDelPeriodo($periodo->id);
        // Materias que le tocan al grupo (con o sin calificación).
        // Más la materia de su currículum ampliado y la de su formación laboral (Plan 13, RN-CAFL-11): entran igual que las demás.
        $materias = array_merge($this->validador->resumenHorasGrupoPlano($grupo)['materias'], $this->materiasDeOpciones($alumno, $grupo));

        // Se arma una fila por cada materia.
        return array_map(function ($materia) use ($capturadas) {
            // Los tres parciales de la materia; el que no se ha capturado queda en null.
            $bloques = [];

            foreach (Calificacion::BLOQUES as $bloque) {
                $bloques[$bloque] = $capturadas[$materia['id']][$bloque] ?? null;
            }

            return [
                'id' => $materia['id'],
                'clave' => $materia['clave'],
                'nombre' => $materia['nombre'],
                'bloques' => $bloques,
                'final' => Calificacion::final($bloques), // Promedio de los tres parciales; vacío si falta alguno
            ];
        }, $materias);
    }

    /**
     * Datos de la boleta final de semestre (Plan 11), para la vista previa y el PDF.
     * Está disponible solo si el grupo tiene materias y todas tienen los tres parciales capturados;
     * si no, "incompletas" dice qué materias y qué parciales faltan, y no hay promedio general.
     *
     * Devuelve: alumno, matrícula, semestre, periodo, grupo, especialidad (solo 5.º y 6.º), filas (la final de cada materia),
     * promedio general, materias incompletas y si la boleta está disponible.
     */
    public function boleta(Alumno $alumno, Grupo $grupo, PeriodoEscolar $periodo): array
    {
        // Las mismas filas de "Mis calificaciones".
        $filas = $this->filas($alumno, $grupo, $periodo);
        // Materias a las que todavía les falta algún parcial.
        $incompletas = [];

        // Se revisa cada materia: si algún parcial está vacío, se anota cuáles faltan.
        foreach ($filas as $fila) {
            $faltan = array_keys(array_filter($fila['bloques'], fn ($valor) => $valor === null));

            if ($faltan !== []) {
                $incompletas[] = ['clave' => $fila['clave'], 'nombre' => $fila['nombre'], 'faltan' => $faltan];
            }
        }

        // La boleta se puede generar solo si hay materias y ninguna está incompleta.
        // Requisito de la boleta (RN-CAFL-12): debe tener registrada su CA (y su FL desde 3.º). Falta = no hay opción registrada.
        $faltanOpciones = $this->requisitos->faltantes($alumno);
        $disponible = $filas !== [] && $incompletas === [] && $faltanOpciones === [];
        // Datos de la cuenta del alumno (nombre y matrícula).
        $usuario = $alumno->usuario;

        return [
            'alumno' => $usuario->nombre_completo,
            'matricula' => $usuario->usuario,
            'semestre' => $grupo->semestre,
            'periodo' => $periodo->rango_corto,
            'grupo' => $grupo->nombre_grupo,
            // Solo los grupos de 5.º y 6.º semestre tienen especialidad (en los demás queda vacía).
            'especialidad' => $grupo->especialidad?->descripcion,
            'filas' => array_map(fn ($fila) => [
                'clave' => $fila['clave'],
                'materia' => $fila['nombre'],
                'final' => $fila['final'],
            ], $filas),
            'promedio_general' => $disponible ? Calificacion::promedioGeneral(array_column($filas, 'final')) : null, // Solo se calcula si la boleta está completa (promedio de las finales ya redondeadas)
            'incompletas' => $incompletas,
            // Opciones de CA/FL que le faltan registrar ([tipo => nombre]) y el mensaje que lo explica; vacíos si cumple.
            'opciones_faltantes' => $faltanOpciones,
            'mensaje_requisitos' => $this->requisitos->mensaje($alumno),
            'disponible' => $disponible,
        ];
    }

    /**
     * Materias de CA y FL del alumno que le tocan en el semestre del grupo: [{id, clave, nombre}].
     * Cada opción tiene una materia por semestre (uq_materia_opcion_semestre). Si el alumno no tiene la opción registrada,
     * o ese semestre no la tiene (la FL empieza en 3.º), no se agrega nada: lo que falta lo avisa BoletaRequisitosService.
     */
    private function materiasDeOpciones(Alumno $alumno, Grupo $grupo): array
    {
        $ids = array_filter([
            $alumno->puedeTenerOpcion(OpcionCaFl::TIPO_CA) ? $alumno->id_opcion_ca : null,
            $alumno->puedeTenerOpcion(OpcionCaFl::TIPO_FL) ? $alumno->id_opcion_fl : null,
        ]);

        if ($ids === []) {
            return [];
        }

        // Primero la CA y luego la FL (por tipo), después de las materias del grupo
        return Materia::whereIn('id_opcion', $ids)
            ->where('semestre', $grupo->semestre)
            ->orderBy('tipo')
            ->get()
            ->map(fn ($materia) => ['id' => $materia->id, 'clave' => $materia->clave, 'nombre' => $materia->nombre])
            ->all();
    }
}
