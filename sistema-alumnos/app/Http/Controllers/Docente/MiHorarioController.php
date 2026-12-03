<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Models\DetalleHorarioGrupo;
use App\Models\PeriodoEscolar;

// Pantalla "Mi horario" del docente: muestra sus clases de la semana en el periodo en curso (materia, grupo y aula)
// y cuántas horas lleva de las de su plaza. Es solo para consultar. El docente únicamente puede ver su propio horario,
// porque se toma de su sesión y no de la dirección de la página.
/**
 * Mi horario (HU-09): el docente consulta sus clases del periodo vigente. Solo lectura, rol 2.
 * Su id sale de la sesión, nunca de la URL.
 */
class MiHorarioController extends Controller
{
    // Arma la pantalla con el horario del docente que inició sesión.
    public function index()
    {
        // Cuenta del docente que inició sesión y sus datos propios (área, horas de plaza, etc.).
        $usuario = auth()->user();
        $perfil = $usuario->docente;

        // Si la cuenta no es de un docente (no tiene datos de docente), no se permite entrar.
        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        // Periodo escolar en curso.
        $periodo = PeriodoEscolar::vigente();
        // Clases del docente en ese periodo, de todos sus grupos. Si no hay periodo, no hay clases.
        $clases = $periodo ? $perfil->clasesDelPeriodo($periodo->id) : collect();

        // Se envía a la pantalla todo lo necesario para mostrar el horario y el resumen de horas.
        return view('docente.horario.index', [
            'docente' => $usuario,
            'periodo' => $periodo,
            // Clases acomodadas por día y bloque, para que la pantalla ponga cada una en su celda. Cada clase trae la clave de la materia, el grupo y el aula
            // (se leen de la vista de la base de datos vw_horario_docente).
            'cuadricula' => DetalleHorarioGrupo::cuadriculaDe($clases),
            // Lista "Materias que imparte": clave, nombre, grupos donde la da y horas a la semana de cada una.
            'materias' => $periodo ? $perfil->horasPorMateria($periodo->id) : [],
            // Cada clase vale 1 hora, así que las horas asignadas son el número de clases; la plaza es el total de horas que le corresponde.
            'horasAsignadas' => $clases->count(),
            'horasPlaza' => $perfil->horas_plaza,
            // Diferencia entre las horas que tiene y las de su plaza: 0 significa plaza cubierta, un número negativo que le faltan horas
            // y uno positivo que le sobran.
            'diferenciaPlaza' => $clases->count() - $perfil->horas_plaza,
        ]);
    }
}
