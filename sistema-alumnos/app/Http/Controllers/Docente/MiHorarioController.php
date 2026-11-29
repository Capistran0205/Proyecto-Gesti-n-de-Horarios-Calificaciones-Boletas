<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Models\DetalleHorarioGrupo;
use App\Models\PeriodoEscolar;

/**
 * Mi horario (HU-09): el docente consulta sus clases del periodo vigente. Solo lectura, rol 2.
 * Su id sale de la sesión, nunca de la URL.
 */
class MiHorarioController extends Controller
{
    public function index()
    {
        $usuario = auth()->user();
        $perfil = $usuario->docente;

        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        $periodo = PeriodoEscolar::vigente();
        $clases = $periodo ? $perfil->clasesDelPeriodo($periodo->id) : collect();

        return view('docente.horario.index', [
            'docente' => $usuario,
            'periodo' => $periodo,
            // cuadricula[dia][bloque] = clase (claves de vw_horario_docente)
            'cuadricula' => DetalleHorarioGrupo::cuadriculaDe($clases),
            // Materias que imparte: clave, nombre, grupos y horas totales
            'materias' => $periodo ? $perfil->horasPorMateria($periodo->id) : [],
            'horasAsignadas' => $clases->count(),
            'horasPlaza' => $perfil->horas_plaza,
            // 0 = plaza cubierta; negativo = faltan horas; positivo = sobran horas
            'diferenciaPlaza' => $clases->count() - $perfil->horas_plaza,
        ]);
    }
}
