<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\GenerarHorarioRequest;
use App\Models\DetalleHorarioGrupo;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PeriodoEscolar;
use App\Models\Salon;
use App\Services\GeneradorHorario;
use App\Services\ValidadorHorario;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Este archivo controla las pantallas de horarios del administrador: la lista de grupos con el estado de su horario,
// la cuadrícula donde se arma el horario de un grupo y la vista "como lo ve el alumno".
/**
 * Horarios de los grupos (HU-07 y HU-08). Solo el Administrador (rol 1).
 * Hay un solo horario: el del grupo. La cuadrícula es de 5 días × 7 bloques (config/horario.php);
 * el horario de un docente es la suma de sus clases en los grupos y no se guarda aparte.
 * El horario solo se arma o modifica en el periodo vigente o en uno futuro; los periodos pasados son de solo lectura.
 *
 * Las clases se capturan en ClaseHorarioController (panel lateral con fetch). Los grupos de 1.º a 4.º semestre
 * también se pueden generar automáticamente (generar(), con App\Services\GeneradorHorario).
 */
class HorarioGrupoController extends Controller
{
    // Mensaje general que se muestra cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Se reciben los servicios ValidadorHorario (horas asignadas y reglas del horario) y GeneradorHorario (armado automático)
    public function __construct(private ValidadorHorario $validador, private GeneradorHorario $generador)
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
        $grupo->load(['periodo', 'especialidad', 'salon']);
        // Solo se puede modificar el horario de un periodo vigente o futuro; si ya terminó, la pantalla es solo de consulta.
        $editable = $grupo->permiteEditarHorario();

        // Crea el horario del grupo si no existía (si ya existe, no hace nada).
        if ($editable) {
            DB::table('horario_grupo')->insertOrIgnore(['id_grupo' => $grupo->id]);
        }

        return view('admin.horarios.edit', [
            'grupo' => $grupo,
            'editable' => $editable,
            // Se puede generar automáticamente solo si el horario se puede modificar y el grupo es de 1.º a 4.º semestre
            'generable' => $editable && GeneradorHorario::aplicaA($grupo),
            // Clases que el grupo ya tiene, acomodadas por día y bloque.
            'cuadricula' => $this->cuadriculaDelGrupo($grupo),
            // Celdas reservadas para las opciones de CA/FL del semestre ("día-bloque"): el horario del grupo no las usa (Plan 13)
            'celdasReservadas' => array_map(fn ($c) => "{$c[0]}-{$c[1]}", $grupo->celdasReservadas()),
            // Horas asignadas y requeridas de cada materia del grupo.
            'resumen' => $this->validador->resumenHorasGrupoPlano($grupo),
            // Materias que se pueden poner en este grupo: las activas de su semestre (y de su especialidad, en 5.º y 6.º).
            'materias' => Materia::activas()->paraGrupo($grupo->semestre, $grupo->id_especialidad)->orderBy('clave')->get(),
            // Todas las aulas, para elegir en cuál se da la clase. Si el grupo tiene aula fija, la pantalla no las ofrece: usa $grupo->salon.
            'salones' => Salon::orderBy('edificio')->orderBy('descripcion')->get(),
        ]);
    }

    // Genera automáticamente el horario de un grupo de 1.º a 4.º semestre. Modo "completar": respeta las clases que ya tiene y llena lo que falta;
    // modo "rehacer": quita sus clases y genera todo de nuevo. Lo que no se pueda acomodar se reporta para completarlo a mano.
    /**
     * JSON éxito: { message, creadas, pendientes: [{id_materia, clave, nombre, faltan, motivo}], cuadricula, resumen }.
     * JSON error: 422 { message, errores } (grupo de especialidad, semestre mayor a 4 o periodo cerrado) o 500 si falla la base de datos.
     */
    public function generar(GenerarHorarioRequest $request, Grupo $grupo): JsonResponse|RedirectResponse
    {
        $grupo->load('periodo');

        // Solo se genera si el horario se puede modificar y el grupo es de 1.º a 4.º semestre.
        $error = match (true) {
            ! $grupo->permiteEditarHorario() => "El periodo {$grupo->periodo->nombre} ya terminó: su horario no se puede modificar.",
            ! GeneradorHorario::aplicaA($grupo) => 'La generación automática es solo para grupos de 1.º a 4.º semestre; los grupos de especialidad se arman a mano.',
            default => null,
        };

        if ($error !== null) {
            return $request->expectsJson()
                ? response()->json(['message' => $error, 'errores' => [$error]], 422)
                : redirect()->route('admin.horarios.edit', $grupo)->with('error', $error);
        }

        try {
            $resultado = $this->generador->generar($grupo, $request->validated()['modo']);
        } catch (QueryException $falla) {
            Log::error('Error al generar el horario automáticamente', ['grupo' => $grupo->id, 'detalle' => $falla->errorInfo[2] ?? $falla->getCode()]);

            return $request->expectsJson()
                ? response()->json(['message' => self::MENSAJE_ERROR, 'errores' => [self::MENSAJE_ERROR]], 500)
                : redirect()->route('admin.horarios.edit', $grupo)->with('error', self::MENSAJE_ERROR);
        }

        $mensaje = $this->mensajeDeGeneracion($resultado);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $mensaje,
                'creadas' => $resultado['creadas'],
                'pendientes' => $resultado['pendientes'],
                // Cuadrícula y resumen actualizados, para que la pantalla se refresque sin recargar
                'cuadricula' => (object) $this->cuadriculaDelGrupo($grupo),
                'resumen' => $this->validador->resumenHorasGrupoPlano($grupo),
            ]);
        }

        return redirect()->route('admin.horarios.edit', $grupo)->with('exito', $mensaje);
    }

    // Texto del resultado de la generación: cuántas clases se agregaron y si quedaron horas pendientes.
    private function mensajeDeGeneracion(array $resultado): string
    {
        $creadas = $resultado['creadas'];
        $pendientes = array_sum(array_column($resultado['pendientes'], 'faltan'));

        $agregadas = $creadas === 1 ? 'Se agregó 1 clase' : "Se agregaron {$creadas} clases";

        if ($pendientes === 0) {
            return $creadas === 0 ? 'El horario ya estaba completo: no faltaba ninguna hora.' : "{$agregadas}. El horario quedó completo.";
        }

        return $pendientes === 1
            ? "{$agregadas}. Quedó 1 hora sin acomodar: complétala a mano en la cuadrícula."
            : "{$agregadas}. Quedaron {$pendientes} horas sin acomodar: complétalas a mano en la cuadrícula.";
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
