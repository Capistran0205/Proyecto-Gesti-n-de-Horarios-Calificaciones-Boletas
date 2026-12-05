<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Models\DetalleHorarioGrupo;
use App\Models\PeriodoEscolar;
use App\Services\ValidadorHorario;

// Pantalla "Mi horario" del alumno: muestra el horario semanal de su grupo en el periodo en curso. Es solo para consultar.
// El alumno únicamente puede ver su propio horario, porque se toma de su sesión y no de la dirección de la página.
/**
 * Mi horario (HU-12): el alumno consulta el horario de su grupo en el periodo vigente. Solo lectura, rol 3.
 * Su id sale de la sesión, nunca de la URL; no se consultan periodos anteriores.
 */
class MiHorarioController extends Controller
{
    // Se recibe el servicio ValidadorHorario, que aquí se usa para obtener las materias del grupo y sus horas.
    public function __construct(private ValidadorHorario $validador)
    {
    }

    // Arma la pantalla con el horario del alumno que inició sesión.
    public function index()
    {
        // Cuenta del alumno que inició sesión y sus datos propios (semestre, especialidad, etc.).
        $usuario = auth()->user();
        $perfil = $usuario->alumno;

        // Si la cuenta no es de un alumno (no tiene datos de alumno), no se permite entrar.
        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de alumno.');
        }

        // Periodo escolar en curso y grupo del alumno en ese periodo (puede no tener grupo).
        $periodo = PeriodoEscolar::vigente();
        $grupo = $periodo ? $perfil->grupoVigenteConDatos() : null;

        // Valores iniciales: sin clases ni materias. Se llenan solo si el alumno está en un grupo.
        $cuadricula = [];
        $materias = [];
        $opciones = [];
        $sinClases = false;

        // Solo si el alumno está en un grupo hay un horario que mostrar.
        if ($grupo) {
            // Clases del alumno acomodadas por día y bloque, para que la pantalla ponga cada una en su celda: las de su grupo y las de su
            // currículum ampliado o formación laboral (Plan 13). Cada clase trae la clave de la materia, el docente, el edificio y el salón
            // (se leen de la vista de la base de datos vw_horario_alumno_completo); las de una opción traen id_oferta.
            $clases = $perfil->clasesDelPeriodo($periodo->id);
            $cuadricula = DetalleHorarioGrupo::cuadriculaDe($clases);

            // Aviso de "sin horario": el grupo todavía no tiene clases propias (las de la opción no cuentan)
            $sinClases = $clases->whereNotNull('id_grupo')->isEmpty();

            // Lista "Mis opciones": las materias de CA/FL en que está inscrito en este periodo, con sus horas y el docente de la oferta
            $opciones = $perfil->inscripcionesOpcion()
                ->where('id_periodo', $periodo->id)
                ->with('materia.opcion')
                ->get()
                ->map(function ($inscripcion) use ($clases) {
                    $materia = $inscripcion->materia;
                    $docente = $clases->firstWhere('id_materia', $materia->id)?->docente_nombre;

                    return [
                        'clave' => $materia->clave,
                        'nombre' => $materia->nombre,
                        'siglas' => $materia->opcion->siglas,
                        'opcion' => $materia->opcion->nombre,
                        'docente' => $docente,
                        'horas' => $materia->horas_semana,
                        'con_horario' => $docente !== null,
                    ];
                })
                ->sortBy('siglas')
                ->values()
                ->all();

            // Lista "Materias del grupo": las materias que le corresponden por semestre y especialidad (tengan o no clase todavía),
            // con su nombre y sus horas a la semana.
            $materias = array_map(fn ($materia) => [
                'clave' => $materia['clave'],
                'nombre' => $materia['nombre'],
                'horas' => $materia['requeridas'],
            ], $this->validador->resumenHorasGrupoPlano($grupo)['materias']);
        }

        // Se envía a la pantalla todo lo necesario. "sinClases" es verdadero cuando el alumno tiene grupo pero su horario todavía está vacío (para mostrar un aviso).
        return view('alumno.horario.index', [
            'alumno' => $usuario,
            'perfil' => $perfil,
            'periodo' => $periodo,
            'grupo' => $grupo,
            'cuadricula' => $cuadricula,
            'materias' => $materias,
            'opciones' => $opciones,
            'sinClases' => $grupo !== null && $sinClases,
        ]);
    }
}
