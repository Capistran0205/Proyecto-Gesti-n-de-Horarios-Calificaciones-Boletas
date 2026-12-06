<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarCalificacionesRequest;
use App\Models\CalificacionAlumno;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\PeriodoEscolar;
use App\Models\User;
use App\Services\CapturaCalificacionesService;
use App\Services\CriteriosEvaluacionService;
use App\Support\Calificacion;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Captura de calificaciones por criterio (HU-11, Plan 09). Solo para el Docente (rol 2).
 * El docente captura en el grupo y la materia que da en el periodo en curso, o en su oferta de CA/FL (Plan 13, sin grupo);
 * su número sale de la sesión. Los puntos de cada criterio se escriben en una matriz alumnos × criterios y la calificación del bloque
 * es la suma, con piso de 5. Solo se captura cuando los tres bloques de la materia tienen criterios con suma 10; si no, la pantalla
 * explica qué bloques faltan. Si captura de nuevo, se actualiza lo que ya existía. Una fila vacía no cambia nada: nunca se borran calificaciones.
 *
 * Los avisos de éxito y de error llegan a la vista como session('exito') y session('error').
 * Los errores de cada alumno llegan en $errors con la llave "calificaciones.{número del alumno}", para marcarlos en su fila.
 * Aquí "bloque" es el parcial (1, 2 o 3), no el bloque de hora del horario.
 */
class CalificacionController extends Controller
{
    // Mensaje general que se muestra si falla el guardado en la base de datos (sin detalles técnicos).
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    public function __construct(
        private CriteriosEvaluacionService $criterios,
        private CapturaCalificacionesService $captura,
    ) {
    }

    // Pantalla "Mis grupos y materias": una fila por cada grupo y materia que el docente da en el periodo en curso, más una por cada
    // oferta de CA/FL que imparte. Cada parcial trae el avance de captura y el estado de sus criterios. Sin periodo en curso, la lista queda vacía.
    public function index()
    {
        $docente = $this->docente();
        $periodo = PeriodoEscolar::vigente();

        return view('docente.calificaciones.index', [
            'docente' => $docente->usuario,
            'periodo' => $periodo,
            'filas' => $periodo ? $this->conEstadoDeCriterios($docente, $periodo, array_merge(
                $this->avancePorGrupoYMateria($docente, $periodo),
                $this->avanceDeOfertas($docente, $periodo),
            )) : [],
        ]);
    }

    // Captura de un parcial de un grupo y una materia (matriz alumnos × criterios).
    public function edit(Grupo $grupo, Materia $materia, int $bloque)
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();

        // Permiso: si el docente no da esa materia en ese grupo, el sistema responde "prohibido" (error 403).
        abort_unless($docente->imparte($grupo->id, $materia->id, $periodo->id), 403, 'No impartes esta materia en este grupo.');

        // Solo alumnos activos: los dados de baja no se califican
        $alumnos = $grupo->usuariosInscritos()->activos()->get()->map(fn ($usuario) => [
            'id' => $usuario->id,
            'matricula' => $usuario->usuario,
            'nombre' => $usuario->nombre_completo,
            'grupo' => null,
        ])->all();

        return view('docente.calificaciones.edit', $this->datosDeCaptura($docente, $materia, $periodo, $bloque, $alumnos) + [
            'grupo' => $grupo,
            'oferta' => null,
            'rutaGuardar' => route('docente.calificaciones.update', [$grupo, $materia, $bloque]),
        ]);
    }

    // Guarda la captura de un parcial de un grupo. Antes de llegar aquí, GuardarCalificacionesRequest ya revisó el permiso y la forma de los datos.
    public function update(GuardarCalificacionesRequest $request, Grupo $grupo, Materia $materia, int $bloque): RedirectResponse
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();
        $idsAlumnos = $grupo->usuariosInscritos()->activos()->pluck('id')->all();

        return $this->guardar(
            $docente, $materia, $periodo, $bloque, $grupo->id, $idsAlumnos, (array) $request->validated('puntos'),
            route('docente.calificaciones.edit', [$grupo, $materia, $bloque]),
            "de {$materia->clave} en el grupo {$grupo->nombre_grupo}",
        );
    }

    // Captura de un parcial de una oferta de CA/FL: los alumnos vienen de alumno_materia y pueden ser de varios grupos (RN-CAFL-11).
    public function editOferta(OfertaMateria $oferta, int $bloque)
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();
        $this->exigirOferta($docente, $oferta, $periodo);

        $materia = $oferta->materia;

        return view('docente.calificaciones.edit', $this->datosDeCaptura($docente, $materia, $periodo, $bloque, $oferta->alumnosParaCalificar()) + [
            'grupo' => null,
            'oferta' => $oferta,
            'rutaGuardar' => route('docente.calificaciones.oferta.update', [$oferta, $bloque]),
        ]);
    }

    // Guarda la captura de un parcial de una oferta: se califica sin grupo (id_grupo vacío).
    public function updateOferta(GuardarCalificacionesRequest $request, OfertaMateria $oferta, int $bloque): RedirectResponse
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();
        $materia = $oferta->materia;
        $idsAlumnos = array_column($oferta->alumnosParaCalificar(), 'id');

        return $this->guardar(
            $docente, $materia, $periodo, $bloque, null, $idsAlumnos, (array) $request->validated('puntos'),
            route('docente.calificaciones.oferta.edit', [$oferta, $bloque]),
            "de {$materia->clave} (grupo de opción)",
        );
    }

    // Guarda con el servicio de captura y vuelve a la pantalla de captura con el aviso. Los errores de validación del servicio
    // (puntos fuera de rango, falta un criterio, bloques sin criterios...) se muestran como los de cualquier formulario.
    private function guardar(Docente $docente, Materia $materia, PeriodoEscolar $periodo, int $bloque, ?int $idGrupo, array $idsAlumnos, array $matriz, string $volverA, string $donde): RedirectResponse
    {
        try {
            $resultado = $this->captura->guardar($docente, $materia->id, $periodo->id, $bloque, $idGrupo, $idsAlumnos, $matriz);
        } catch (QueryException $error) {
            // El detalle técnico se guarda en el registro del sistema (log); a la persona solo se le muestra un mensaje general,
            // y se regresa al formulario conservando lo que escribió.
            Log::error('Error al guardar calificaciones', [
                'materia' => $materia->id,
                'grupo' => $idGrupo,
                'bloque' => $bloque,
                'detalle' => $error->errorInfo[2] ?? $error->getCode(),
            ]);

            return back()->withInput()->with('error', self::MENSAJE_ERROR);
        }

        $total = $resultado['guardadas'];
        $aviso = ($total === 1 ? 'Se guardó 1 calificación' : "Se guardaron {$total} calificaciones") . " del bloque {$bloque} {$donde}.";

        if ($resultado['primera_captura']) {
            $aviso .= " Los criterios del bloque {$bloque} quedaron bloqueados.";
        }

        return redirect($volverA)->with('exito', $aviso);
    }

    // La oferta debe ser del docente y del periodo en curso; si no, el sistema responde "prohibido" (error 403)
    private function exigirOferta(Docente $docente, OfertaMateria $oferta, PeriodoEscolar $periodo): void
    {
        abort_unless(
            $oferta->id_periodo === $periodo->id && $docente->imparteOferta($oferta->id),
            403,
            'No impartes esta oferta.'
        );
    }

    /**
     * Datos de la pantalla de captura (grupo u oferta). $alumnos: [{id, matricula, nombre, grupo}] en el orden de la lista.
     * Si faltan criterios en algún bloque, "habilitada" es falso y la pantalla muestra la lista de bloques con y sin criterios
     * (sin matriz). Si no, trae los criterios del bloque, los puntos ya capturados de cada alumno y el avance de los tres bloques.
     */
    private function datosDeCaptura(Docente $docente, Materia $materia, PeriodoEscolar $periodo, int $bloque, array $alumnos): array
    {
        $estado = $this->criterios->estado($docente->id_docente, $materia->id, $periodo->id);
        $faltantes = array_keys(array_filter($estado, fn ($datos) => ! $datos['definido']));
        $habilitada = $faltantes === [];

        $ids = array_column($alumnos, 'id');
        $criterios = $estado[$bloque]['criterios'];

        // Puntos por criterio y calificación actual del bloque: [id_alumno => [id_criterio => 'x.x']] y [id_alumno => calificación]
        $puntos = $habilitada ? $this->captura->puntosCapturados($criterios, $ids) : [];
        $actuales = CalificacionAlumno::where('id_materia', $materia->id)
            ->where('id_periodo', $periodo->id)
            ->where('bloque', $bloque)
            ->whereIn('id_alumno', $ids)
            ->pluck('calificacion', 'id_alumno');

        // Cuántas calificaciones lleva cada bloque (para las pestañas "N / M capturadas") y si tiene candado
        $capturadasPorBloque = CalificacionAlumno::where('id_materia', $materia->id)
            ->where('id_periodo', $periodo->id)
            ->whereIn('id_alumno', $ids)
            ->groupBy('bloque')
            ->selectRaw('bloque, count(*) as total')
            ->pluck('total', 'bloque');

        $bloques = [];
        foreach (Calificacion::BLOQUES as $numero) {
            $bloques[$numero] = [
                'capturadas' => (int) ($capturadasPorBloque[$numero] ?? 0),
                'total' => count($alumnos),
                'definido' => $estado[$numero]['definido'],
                'bloqueado' => $estado[$numero]['bloqueado'],
                'criterios' => $estado[$numero]['criterios'],
            ];
        }

        $filas = array_map(fn ($alumno, $posicion) => $alumno + [
            'numero' => $posicion + 1,
            'puntos' => $puntos[$alumno['id']] ?? [],
            // Calificación actual del bloque con un decimal; vacía si el alumno todavía no tiene una
            'valor' => isset($actuales[$alumno['id']]) ? Calificacion::formato((float) $actuales[$alumno['id']]) : '',
        ], $alumnos, array_keys($alumnos));

        return [
            'materia' => $materia,
            'periodo' => $periodo,
            'bloque' => $bloque,
            'alumnos' => $filas,
            'bloques' => $bloques,
            'criterios' => $criterios,
            'bloqueado' => $estado[$bloque]['bloqueado'],
            'habilitada' => $habilitada,
            'faltantes' => $faltantes,
        ];
    }

    /**
     * A cada fila de "Mis grupos y materias" le agrega el estado de sus criterios (una consulta por materia, no por fila):
     * "habilitada" y "faltantes" de la materia y, por bloque, "bloqueado" y "celda", que es lo que pinta la tabla:
     * sin_criterios (el bloque no tiene criterios con suma 10), no_disponible (el bloque sí, pero faltan otros y no se puede capturar)
     * o el estado de captura: sin_captura, incompleto o completo.
     */
    private function conEstadoDeCriterios(Docente $docente, PeriodoEscolar $periodo, array $filas): array
    {
        $estados = [];

        return array_map(function ($fila) use ($docente, $periodo, &$estados) {
            $estado = $estados[$fila['id_materia']] ??= $this->criterios->estado($docente->id_docente, $fila['id_materia'], $periodo->id);
            $faltantes = array_keys(array_filter($estado, fn ($datos) => ! $datos['definido']));

            foreach ($fila['bloques'] as $bloque => $avance) {
                $fila['bloques'][$bloque]['bloqueado'] = $estado[$bloque]['bloqueado'];
                $fila['bloques'][$bloque]['celda'] = match (true) {
                    ! $estado[$bloque]['definido'] => 'sin_criterios',
                    $faltantes !== [] => 'no_disponible',
                    default => $avance['estado'],
                };
            }

            $fila['habilitada'] = $faltantes === [];
            $fila['faltantes'] = $faltantes;

            return $fila;
        }, $filas);
    }

    // Perfil de docente de quien inició sesión. Sale de la sesión y nunca del formulario, para que nadie pueda capturar a nombre de otro.
    private function docente(): Docente
    {
        $docente = auth()->user()->docente;

        if (! $docente) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        return $docente;
    }

    // Periodo escolar en curso; si no hay ninguno registrado, responde "no encontrado" (error 404).
    private function periodoVigente(): PeriodoEscolar
    {
        return PeriodoEscolar::vigente() ?? abort(404, 'No hay un periodo escolar registrado.');
    }

    // Estado de avance de un parcial: sin captura (ninguna), completo (todos los alumnos) o incompleto (faltan algunos)
    private function estadoDeAvance(int $hechas, int $total): string
    {
        return match (true) {
            $hechas === 0 => 'sin_captura',
            $hechas >= $total => 'completo',
            default => 'incompleto',
        };
    }

    /**
     * Arma la lista de "Mis grupos y materias": una fila por cada grupo y materia que el docente da en el periodo,
     * con las calificaciones capturadas de cada parcial sobre los alumnos activos del grupo.
     * Cada fila trae: grupo, materia, número de alumnos y, por parcial, cuántas lleva (capturadas), el total y su estado.
     */
    private function avancePorGrupoYMateria(Docente $docente, PeriodoEscolar $periodo): array
    {
        // Clases del docente en el periodo que son de un grupo (las de oferta van aparte), sin repetir (una materia puede darse varios días)
        $clases = DB::table('vw_horario_docente')
            ->where('id_docente', $docente->id_docente)
            ->where('id_periodo', $periodo->id)
            ->whereNotNull('id_grupo')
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

        // Cuántos alumnos activos tiene cada grupo (los dados de baja no cuentan).
        $alumnosPorGrupo = DB::table('detalle_grupo as d')
            ->join('usuario as u', 'u.id', '=', 'd.id_alumno')
            ->whereIn('d.id_grupo', $idsGrupos)
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->groupBy('d.id_grupo')
            ->selectRaw('d.id_grupo, count(*) as total')
            ->pluck('total', 'id_grupo');

        // Cuántas calificaciones hay capturadas por grupo, materia y parcial (solo alumnos activos que siguen en ese grupo).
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
                $bloques[$bloque] = ['capturadas' => $hechas, 'total' => $total, 'estado' => $this->estadoDeAvance($hechas, $total)];
            }

            return [
                'id_grupo' => (int) $clase->id_grupo,
                'id_oferta' => null,
                'grupo' => $clase->grupo_nombre,
                'id_materia' => (int) $clase->id_materia,
                'clave' => $clase->materia_clave,
                'materia' => $clase->materia_nombre,
                'alumnos' => $total,
                'bloques' => $bloques,
            ];
        })->all();
    }

    // Una fila por cada oferta de CA/FL que el docente imparte en el periodo ("CA 1.º", grupo de opción), con su avance de captura.
    // Mismas llaves que las filas de grupo, con id_grupo vacío e id_oferta con el número de la oferta.
    private function avanceDeOfertas(Docente $docente, PeriodoEscolar $periodo): array
    {
        return $docente->ofertas()
            ->delPeriodo($periodo->id)
            ->with('materia.opcion')
            ->get()
            ->sortBy(fn ($oferta) => $oferta->materia->tipo . '-' . $oferta->materia->semestre)
            ->map(function ($oferta) {
                $materia = $oferta->materia;
                $total = count($oferta->alumnosParaCalificar());
                $capturadas = $oferta->capturadasPorBloque();
                $bloques = [];

                foreach (Calificacion::BLOQUES as $bloque) {
                    $bloques[$bloque] = ['capturadas' => $capturadas[$bloque], 'total' => $total, 'estado' => $this->estadoDeAvance($capturadas[$bloque], $total)];
                }

                return [
                    'id_grupo' => null,
                    'id_oferta' => $oferta->id,
                    'grupo' => (OpcionCaFl::SIGLAS[$materia->tipo] ?? 'Opción') . " {$materia->semestre}.º, grupo de opción",
                    'id_materia' => $materia->id,
                    'clave' => $materia->clave,
                    'materia' => $materia->nombre,
                    'opcion' => $materia->opcion?->nombre,
                    'alumnos' => $total,
                    'bloques' => $bloques,
                ];
            })
            ->values()
            ->all();
    }
}
