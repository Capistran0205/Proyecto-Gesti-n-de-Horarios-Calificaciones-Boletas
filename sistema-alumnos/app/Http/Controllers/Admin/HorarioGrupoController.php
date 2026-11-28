<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DetalleHorarioGrupo;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PeriodoEscolar;
use App\Models\Salon;
use App\Services\ValidadorHorario;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Horarios de los grupos (HU-07 y HU-08). Solo el Administrador (rol 1).
 * Hay un solo horario: el del grupo. La cuadrícula es de 5 días × 7 bloques (config/horario.php);
 * el horario de un docente es la suma de sus clases en los grupos y no se guarda aparte.
 * El horario solo se arma o modifica en el periodo vigente o en uno futuro; los periodos pasados son de solo lectura.
 *
 * Las clases se capturan en ClaseHorarioController (panel lateral con fetch).
 */
class HorarioGrupoController extends Controller
{
    public function __construct(private ValidadorHorario $validador)
    {
    }

    // Grupos de un periodo (por defecto el vigente) con su estado: horario completo o incompleto
    public function index(Request $request)
    {
        $periodoVigente = PeriodoEscolar::vigente();
        $periodos = PeriodoEscolar::orderByDesc('fecha_inicio')->get();

        $idPeriodo = ctype_digit((string) $request->query('periodo')) ? (int) $request->query('periodo') : $periodoVigente?->id;
        $semestre = (string) $request->query('semestre', 'todos'); // '1'..'6' o 'todos'
        $estado = (string) $request->query('estado', 'todos');     // 'completo', 'incompleto', 'sin_horario' o 'todos'

        $grupos = Grupo::with(['periodo', 'especialidad'])
            ->when($idPeriodo !== null, fn ($consulta) => $consulta->delPeriodo($idPeriodo), fn ($consulta) => $consulta->whereRaw('false'))
            ->when(in_array($semestre, ['1', '2', '3', '4', '5', '6'], true), fn ($consulta) => $consulta->where('semestre', (int) $semestre))
            ->ordenados()
            ->get();

        // Horas asignadas contra requeridas de todos los grupos del periodo, con consultas agrupadas
        $resumenes = $this->validador->resumenHorasGrupos($grupos);

        // Sin horario = ninguna clase; incompleto = con clases pero sin cumplir las horas de todas sus materias
        if (in_array($estado, ['completo', 'incompleto', 'sin_horario'], true)) {
            $grupos = $grupos->filter(fn ($grupo) => match ($estado) {
                'completo' => $resumenes[$grupo->id]['completo'],
                'sin_horario' => $resumenes[$grupo->id]['clases'] === 0,
                default => $resumenes[$grupo->id]['clases'] > 0 && ! $resumenes[$grupo->id]['completo'],
            })->values();
        }

        $pagina = max(1, (int) $request->query('page', 1));
        $paginador = new LengthAwarePaginator(
            $grupos->forPage($pagina, 15)->values(),
            $grupos->count(),
            15,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.horarios.index', [
            'grupos' => $paginador,
            'resumenes' => $resumenes,
            'periodos' => $periodos,
            'periodoVigente' => $periodoVigente,
            'periodo' => $periodos->firstWhere('id', $idPeriodo),
            'idPeriodo' => $idPeriodo,
            'semestre' => $semestre,
            'estado' => $estado,
        ]);
    }

    // Cuadrícula de captura del grupo: crea su horario si no existe (solo si el periodo permite editarlo)
    public function edit(Grupo $grupo)
    {
        $grupo->load(['periodo', 'especialidad']);
        $editable = $grupo->permiteEditarHorario();

        if ($editable) {
            DB::table('horario_grupo')->insertOrIgnore(['id_grupo' => $grupo->id]);
        }

        return view('admin.horarios.edit', [
            'grupo' => $grupo,
            'editable' => $editable,
            'cuadricula' => $this->cuadriculaDelGrupo($grupo),
            'resumen' => $this->validador->resumenHorasGrupoPlano($grupo),
            // Materias que se pueden asignar a este grupo (las de baja ya no)
            'materias' => Materia::activas()->paraGrupo($grupo->semestre, $grupo->id_especialidad)->orderBy('clave')->get(),
            'salones' => Salon::orderBy('edificio')->orderBy('descripcion')->get(),
        ]);
    }

    // El horario del grupo tal como lo ven sus alumnos: solo consulta (Plan 10 muestra el mismo horario a cada alumno)
    public function alumno(Grupo $grupo)
    {
        $grupo->load(['periodo', 'especialidad'])->loadCount('alumnos');

        return view('admin.horarios.alumno', [
            'grupo' => $grupo,
            'cuadricula' => DetalleHorarioGrupo::cuadriculaDe($grupo->clasesParaAlumno()),
            'resumen' => $this->validador->resumenHorasGrupoPlano($grupo),
        ]);
    }

    // cuadricula[dia][bloque] = clase (arreglo simple, ver DetalleHorarioGrupo::comoCelda)
    private function cuadriculaDelGrupo(Grupo $grupo): array
    {
        $cuadricula = [];

        DetalleHorarioGrupo::delGrupo($grupo->id)
            ->with(['materia', 'docente.usuario', 'salon'])
            ->get()
            ->each(function ($clase) use (&$cuadricula) {
                $cuadricula[$clase->dia_semana][$clase->bloque] = $clase->comoCelda();
            });

        return $cuadricula;
    }
}
