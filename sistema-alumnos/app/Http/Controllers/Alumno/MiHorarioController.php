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

        // Solo si el alumno está en un grupo hay un horario que mostrar.
        if ($grupo) {
            // Clases del grupo acomodadas por día y bloque, para que la pantalla ponga cada una en su celda. Cada clase trae la clave de la materia,
            // el docente, el edificio y el salón (se leen de la vista de la base de datos vw_horario_alumno).
            $cuadricula = DetalleHorarioGrupo::cuadriculaDe($grupo->clasesParaAlumno());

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
            'sinClases' => $grupo !== null && $cuadricula === [],
        ]);
    }
}
