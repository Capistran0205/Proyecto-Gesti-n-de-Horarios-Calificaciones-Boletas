<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Models\DetalleHorarioGrupo;
use App\Models\PeriodoEscolar;
use App\Services\ValidadorHorario;

/**
 * Mi horario (HU-12): el alumno consulta el horario de su grupo en el periodo vigente. Solo lectura, rol 3.
 * Su id sale de la sesión, nunca de la URL; no se consultan periodos anteriores.
 */
class MiHorarioController extends Controller
{
    public function __construct(private ValidadorHorario $validador)
    {
    }

    public function index()
    {
        $usuario = auth()->user();
        $perfil = $usuario->alumno;

        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de alumno.');
        }

        $periodo = PeriodoEscolar::vigente();
        $grupo = $periodo ? $perfil->grupoVigenteConDatos() : null;

        $cuadricula = [];
        $materias = [];

        if ($grupo) {
            // cuadricula[dia][bloque] = clase (claves de vw_horario_alumno: clave de la materia, docente, edificio y salón)
            $cuadricula = DetalleHorarioGrupo::cuadriculaDe($grupo->clasesParaAlumno());

            // "Materias del grupo": las que le corresponden por semestre y especialidad, tengan o no clase todavía
            $materias = array_map(fn ($materia) => [
                'clave' => $materia['clave'],
                'nombre' => $materia['nombre'],
                'horas' => $materia['requeridas'],
            ], $this->validador->resumenHorasGrupoPlano($grupo)['materias']);
        }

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
