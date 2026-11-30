<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarCalificacionesRequest;
use App\Models\CalificacionAlumno;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PeriodoEscolar;
use App\Models\User;
use App\Support\Calificacion;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Carga y edición de calificaciones por bloque (HU-11). Solo el Docente (rol 2).
 * Captura únicamente en el grupo y la materia que imparte en el periodo vigente; su id sale de la sesión.
 * Capturar de nuevo actualiza (upsert); una fila vacía no cambia nada (no se borran calificaciones).
 *
 * Mensajes para la ventana emergente genérica de la vista: session('exito') y session('error');
 * los errores de validación llegan en $errors, por fila, bajo la clave "calificaciones.{id_alumno}".
 */
class CalificacionController extends Controller
{
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Mis grupos y materias: cada combinación que imparte en el periodo vigente, con el avance de captura por bloque
    public function index()
    {
        $docente = $this->docente();
        $periodo = PeriodoEscolar::vigente();

        return view('docente.calificaciones.index', [
            'docente' => $docente->usuario,
            'periodo' => $periodo,
            'filas' => $periodo ? $this->avancePorGrupoYMateria($docente, $periodo) : [],
        ]);
    }

    // Captura de un bloque: alumnos del grupo con su calificación actual
    public function edit(Grupo $grupo, Materia $materia, int $bloque)
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();

        abort_unless($docente->imparte($grupo->id, $materia->id, $periodo->id), 403, 'No impartes esta materia en este grupo.');

        $inscritos = $grupo->usuariosInscritos()->get();
        $idsAlumnos = $inscritos->pluck('id')->all();

        $actuales = CalificacionAlumno::where('id_materia', $materia->id)
            ->where('id_periodo', $periodo->id)
            ->where('bloque', $bloque)
            ->whereIn('id_alumno', $idsAlumnos)
            ->pluck('calificacion', 'id_alumno');

        $alumnos = $inscritos->values()->map(fn ($usuario, $posicion) => [
            'numero' => $posicion + 1,
            'id' => $usuario->id,
            'matricula' => $usuario->usuario,
            'nombre' => $usuario->nombre_completo,
            // Con un decimal, tal como se capturó; vacío si aún no tiene calificación
            'valor' => isset($actuales[$usuario->id]) ? Calificacion::formato((float) $actuales[$usuario->id]) : '',
        ])->all();

        // Capturadas por bloque (para las pestañas Bloque 1, 2 y 3)
        $capturadasPorBloque = CalificacionAlumno::where('id_materia', $materia->id)
            ->where('id_periodo', $periodo->id)
            ->whereIn('id_alumno', $idsAlumnos)
            ->groupBy('bloque')
            ->selectRaw('bloque, count(*) as total')
            ->pluck('total', 'bloque');

        $bloques = [];
        foreach (Calificacion::BLOQUES as $numero) {
            $bloques[$numero] = ['capturadas' => (int) ($capturadasPorBloque[$numero] ?? 0), 'total' => count($alumnos)];
        }

        return view('docente.calificaciones.edit', [
            'grupo' => $grupo,
            'materia' => $materia,
            'periodo' => $periodo,
            'bloque' => $bloque,
            'alumnos' => $alumnos,
            'bloques' => $bloques,
        ]);
    }

    public function update(GuardarCalificacionesRequest $request, Grupo $grupo, Materia $materia, int $bloque): RedirectResponse
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();

        // Se ignoran las filas vacías (alumno sin capturar todavía); lo capturado se guarda tal cual, con un decimal
        $filas = [];
        foreach ($request->validated()['calificaciones'] as $idAlumno => $valor) {
            if ($valor === null || $valor === '') {
                continue;
            }

            $filas[] = [
                'id_docente' => $docente->id_docente,
                'id_alumno' => (int) $idAlumno,
                'id_grupo' => $grupo->id,
                'id_materia' => $materia->id,
                'id_periodo' => $periodo->id,
                'bloque' => $bloque,
                'calificacion' => number_format((float) $valor, 1, '.', ''),
            ];
        }

        if ($filas === []) {
            return back()->with('error', 'No hay calificaciones por guardar. Captura al menos una.');
        }

        try {
            DB::transaction(function () use ($filas) {
                CalificacionAlumno::upsert(
                    $filas,
                    ['id_alumno', 'id_materia', 'id_periodo', 'bloque'],
                    ['id_docente', 'id_grupo', 'calificacion']
                );
            });
        } catch (QueryException $error) {
            Log::error('Error al guardar calificaciones', [
                'grupo' => $grupo->id,
                'materia' => $materia->id,
                'bloque' => $bloque,
                'detalle' => $error->errorInfo[2] ?? $error->getCode(),
            ]);

            return back()->withInput()->with('error', self::MENSAJE_ERROR);
        }

        $total = count($filas);

        return redirect()
            ->route('docente.calificaciones.edit', [$grupo, $materia, $bloque])
            ->with('exito', ($total === 1 ? 'Se guardó 1 calificación' : "Se guardaron {$total} calificaciones")
                . " del bloque {$bloque} de {$materia->clave} en el grupo {$grupo->nombre_grupo}.");
    }

    private function docente(): Docente
    {
        $docente = auth()->user()->docente;

        if (! $docente) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        return $docente;
    }

    private function periodoVigente(): PeriodoEscolar
    {
        return PeriodoEscolar::vigente() ?? abort(404, 'No hay un periodo escolar registrado.');
    }

    /**
     * Una fila por grupo + materia que imparte en el periodo, con las capturadas por bloque sobre los alumnos activos
     * del grupo: [{id_grupo, grupo, id_materia, clave, materia, alumnos, bloques => [1 => {capturadas, total, estado}, ...]}].
     * estado: 'completo' (todos), 'incompleto' (faltan alumnos) o 'sin_captura' (ninguna).
     */
    private function avancePorGrupoYMateria(Docente $docente, PeriodoEscolar $periodo): array
    {
        $clases = DB::table('vw_horario_docente')
            ->where('id_docente', $docente->id_docente)
            ->where('id_periodo', $periodo->id)
            ->select('id_grupo', 'grupo_nombre', 'id_materia', 'materia_clave', 'materia_nombre')
            ->distinct()
            ->orderBy('grupo_nombre')
            ->orderBy('materia_clave')
            ->get();

        if ($clases->isEmpty()) {
            return [];
        }

        $idsGrupos = $clases->pluck('id_grupo')->unique()->all();
        $idsMaterias = $clases->pluck('id_materia')->unique()->all();

        // Alumnos activos por grupo
        $alumnosPorGrupo = DB::table('detalle_grupo as d')
            ->join('usuario as u', 'u.id', '=', 'd.id_alumno')
            ->whereIn('d.id_grupo', $idsGrupos)
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->groupBy('d.id_grupo')
            ->selectRaw('d.id_grupo, count(*) as total')
            ->pluck('total', 'id_grupo');

        // Calificaciones capturadas por grupo + materia + bloque (solo de alumnos activos que siguen en el grupo)
        $capturadas = DB::table('calificacion_alumno as c')
            ->join('detalle_grupo as d', fn ($union) => $union->on('d.id_alumno', '=', 'c.id_alumno')->on('d.id_grupo', '=', 'c.id_grupo'))
            ->join('usuario as u', 'u.id', '=', 'c.id_alumno')
            ->where('c.id_periodo', $periodo->id)
            ->whereIn('c.id_grupo', $idsGrupos)
            ->whereIn('c.id_materia', $idsMaterias)
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->groupBy('c.id_grupo', 'c.id_materia', 'c.bloque')
            ->selectRaw('c.id_grupo, c.id_materia, c.bloque, count(*) as total')
            ->get()
            ->mapWithKeys(fn ($fila) => ["{$fila->id_grupo}-{$fila->id_materia}-{$fila->bloque}" => (int) $fila->total]);

        return $clases->map(function ($clase) use ($alumnosPorGrupo, $capturadas) {
            $total = (int) ($alumnosPorGrupo[$clase->id_grupo] ?? 0);
            $bloques = [];

            foreach (Calificacion::BLOQUES as $bloque) {
                $hechas = $capturadas["{$clase->id_grupo}-{$clase->id_materia}-{$bloque}"] ?? 0;

                $bloques[$bloque] = [
                    'capturadas' => $hechas,
                    'total' => $total,
                    'estado' => match (true) {
                        $hechas === 0 => 'sin_captura',
                        $hechas >= $total => 'completo',
                        default => 'incompleto',
                    },
                ];
            }

            return [
                'id_grupo' => (int) $clase->id_grupo,
                'grupo' => $clase->grupo_nombre,
                'id_materia' => (int) $clase->id_materia,
                'clave' => $clase->materia_clave,
                'materia' => $clase->materia_nombre,
                'alumnos' => $total,
                'bloques' => $bloques,
            ];
        })->all();
    }
}
