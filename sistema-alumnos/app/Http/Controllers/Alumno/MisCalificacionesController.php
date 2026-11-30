<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Models\PeriodoEscolar;
use App\Services\CalificacionesDelAlumno;

/**
 * Mis calificaciones (HU-13): el alumno consulta los bloques y la final de su grupo en el periodo vigente.
 * Solo lectura, rol 3. Su id sale de la sesión, nunca de la URL; no se consultan periodos anteriores.
 * Las finales ya vienen calculadas (App\Support\Calificacion): la vista no hace cálculos.
 */
class MisCalificacionesController extends Controller
{
    public function __construct(private CalificacionesDelAlumno $calificaciones)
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

        return view('alumno.calificaciones.index', [
            'alumno' => $usuario,
            'perfil' => $perfil,
            'periodo' => $periodo,
            'grupo' => $grupo,
            // filas {id, clave, nombre, bloques [1..3], final}; vacío si no tiene grupo
            'filas' => $grupo ? $this->calificaciones->filas($perfil, $grupo, $periodo) : [],
        ]);
    }
}
