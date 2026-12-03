<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Models\PeriodoEscolar;
use App\Services\CalificacionesDelAlumno;

/**
 * Pantalla "Mis calificaciones" (HU-13): el alumno consulta sus calificaciones por parcial y la final de cada materia de su grupo en el periodo en curso.
 * Solo se consulta (rol 3). Su número sale de la sesión, nunca de la dirección de la página, y no se ven periodos anteriores.
 * Las finales ya llegan calculadas (App\Support\Calificacion): la vista no hace cuentas.
 */
class MisCalificacionesController extends Controller
{
    // El servicio que arma las filas se recibe aquí. Es el mismo que usa la boleta, para que las dos pantallas muestren lo mismo.
    public function __construct(private CalificacionesDelAlumno $calificaciones)
    {
    }

    // Muestra las calificaciones del alumno que inició sesión.
    public function index()
    {
        // Cuenta del alumno que inició sesión y su perfil de alumno.
        $usuario = auth()->user();
        $perfil = $usuario->alumno;

        // Si la cuenta no es de un alumno, se niega el acceso (error 403).
        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de alumno.');
        }

        // Periodo en curso y grupo del alumno en ese periodo (quedan vacíos si no hay periodo o si el alumno todavía no tiene grupo).
        $periodo = PeriodoEscolar::vigente();
        $grupo = $periodo ? $perfil->grupoVigenteConDatos() : null;

        return view('alumno.calificaciones.index', [
            'alumno' => $usuario,
            'perfil' => $perfil,
            'periodo' => $periodo,
            'grupo' => $grupo,
            // Una fila por cada materia del grupo: clave, nombre, los tres parciales y la final. Queda vacía si el alumno no tiene grupo.
            'filas' => $grupo ? $this->calificaciones->filas($perfil, $grupo, $periodo) : [],
        ]);
    }
}
