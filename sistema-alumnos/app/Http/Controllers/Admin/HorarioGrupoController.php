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

// Este archivo controla las pantallas de horarios del administrador: la lista de grupos con el estado de su horario,
// la cuadrícula donde se arma el horario de un grupo y la vista "como lo ve el alumno".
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
    // Se recibe el servicio ValidadorHorario, que calcula las horas asignadas y las reglas del horario
    public function __construct(private ValidadorHorario $validador)
    {
    }

    // Lista de grupos de un periodo (por defecto el vigente) y, para cada uno, el estado de su horario: completo, incompleto o sin horario.
    public function index(Request $request)
    {
        $periodoVigente = PeriodoEscolar::vigente();
        $periodos = PeriodoEscolar::orderByDesc('fecha_inicio')->get();

        // Periodo y filtros que se eligieron en pantalla. Si no se eligió periodo, se usa el vigente ("todos" significa sin filtrar).
        $idPeriodo = ctype_digit((string) $request->query('periodo')) ? (int) $request->query('periodo') : $periodoVigente?->id;
        $semestre = (string) $request->query('semestre', 'todos'); // '1'..'6' o 'todos'
        $estado = (string) $request->query('estado', 'todos');     // 'completo', 'incompleto', 'sin_horario' o 'todos'

        // Grupos del periodo, ordenados por semestre y letra, con el filtro de semestre si se eligió. Si no hay periodo, la lista queda vacía.
        $grupos = Grupo::with(['periodo', 'especialidad'])
            ->when($idPeriodo !== null, fn ($consulta) => $consulta->delPeriodo($idPeriodo), fn ($consulta) => $consulta->whereRaw('false'))
            ->when(in_array($semestre, ['1', '2', '3', '4', '5', '6'], true), fn ($consulta) => $consulta->where('semestre', (int) $semestre))
            ->ordenados()
            ->get();

        // Para cada grupo, calcula cuántas horas de clase tiene asignadas y cuántas necesita (todos los grupos juntos, en pocas consultas).
        $resumenes = $this->validador->resumenHorasGrupos($grupos);

        // Filtro por estado del horario. Sin horario: no tiene ninguna clase. Incompleto: tiene clases, pero a alguna materia le faltan o le sobran horas.
        // Completo: todas sus materias tienen exactamente sus horas.
        if (in_array($estado, ['completo', 'incompleto', 'sin_horario'], true)) {
            $grupos = $grupos->filter(fn ($grupo) => match ($estado) {
                'completo' => $resumenes[$grupo->id]['completo'],
                'sin_horario' => $resumenes[$grupo->id]['clases'] === 0,
                default => $resumenes[$grupo->id]['clases'] > 0 && ! $resumenes[$grupo->id]['completo'],
            })->values();
        }

        // La lista se pagina a mano (15 por página), porque el estado del horario se calcula después de traer los grupos.
        $pagina = max(1, (int) $request->query('page', 1));
        $paginador = new LengthAwarePaginator(
            $grupos->forPage($pagina, 15)->values(),
            $grupos->count(),
            15,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Se envía a la pantalla la lista de grupos, sus resúmenes de horas y los filtros elegidos.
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

    // Pantalla donde se arma el horario de un grupo (la cuadrícula de 5 días por 7 bloques).
    // Si el periodo todavía permite cambios, crea la hoja de horario del grupo cuando aún no existe.
    public function edit(Grupo $grupo)
    {
        $grupo->load(['periodo', 'especialidad']);
        // Solo se puede modificar el horario de un periodo vigente o futuro; si ya terminó, la pantalla es solo de consulta.
        $editable = $grupo->permiteEditarHorario();

        // Crea el horario del grupo si no existía (si ya existe, no hace nada).
        if ($editable) {
            DB::table('horario_grupo')->insertOrIgnore(['id_grupo' => $grupo->id]);
        }

        return view('admin.horarios.edit', [
            'grupo' => $grupo,
            'editable' => $editable,
            // Clases que el grupo ya tiene, acomodadas por día y bloque.
            'cuadricula' => $this->cuadriculaDelGrupo($grupo),
            // Horas asignadas y requeridas de cada materia del grupo.
            'resumen' => $this->validador->resumenHorasGrupoPlano($grupo),
            // Materias que se pueden poner en este grupo: las activas de su semestre (y de su especialidad, en 5.º y 6.º).
            'materias' => Materia::activas()->paraGrupo($grupo->semestre, $grupo->id_especialidad)->orderBy('clave')->get(),
            // Todas las aulas, para elegir en cuál se da la clase.
            'salones' => Salon::orderBy('edificio')->orderBy('descripcion')->get(),
        ]);
    }

    // Muestra el horario del grupo tal como lo ven sus alumnos. Es solo para consultar: para cambiarlo se usa la cuadrícula del grupo.
    public function alumno(Grupo $grupo)
    {
        $grupo->load(['periodo', 'especialidad'])->loadCount('alumnos');

        return view('admin.horarios.alumno', [
            'grupo' => $grupo,
            // Las clases se leen de una vista de la base de datos que muestra el horario desde el lado del alumno (con el nombre del docente).
            'cuadricula' => DetalleHorarioGrupo::cuadriculaDe($grupo->clasesParaAlumno()),
            'resumen' => $this->validador->resumenHorasGrupoPlano($grupo),
        ]);
    }

    // Acomoda las clases del grupo por día y bloque, para que la pantalla encuentre rápido la clase de cada celda
    // (los datos de cada clase se arman en DetalleHorarioGrupo, función comoCelda).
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
