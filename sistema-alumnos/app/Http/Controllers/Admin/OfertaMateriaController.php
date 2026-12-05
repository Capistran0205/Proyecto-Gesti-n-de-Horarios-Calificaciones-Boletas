<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarHorarioOfertaRequest;
use App\Http\Requests\StoreOfertaRequest;
use App\Http\Requests\UpdateOfertaDocenteRequest;
use App\Models\DetalleHorarioGrupo;
use App\Models\Docente;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\PeriodoEscolar;
use App\Models\Salon;
use App\Models\User;
use App\Services\HorarioOpcionValidator;
use App\Services\OfertaMateriaService;
use App\Services\ValidadorHorario;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ofertas de CA/FL del periodo (Plan 13, etapa A). Solo el Administrador (rol 1).
 * Abrir una oferta (materia de una opción + docente, cupo 40) inscribe a los alumnos que ya tienen esa opción.
 * Su horario se arma eligiendo las celdas (dentro del bloque reservado del semestre, si lo tiene) y una sola aula.
 *
 * Mensajes para la ventana emergente genérica: session('exito') y session('error'); los errores de validación en $errors.
 * Concurrencia del horario: se bloquean la oferta, su docente y el aula (el mismo orden que la captura del horario de grupo).
 */
class OfertaMateriaController extends Controller
{
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    public function __construct(
        private OfertaMateriaService $servicio,
        private HorarioOpcionValidator $validadorOferta,
        private ValidadorHorario $validador,
    ) {
    }

    // Ofertas de un periodo (por defecto el vigente), con filtros de tipo (CA/FL) y semestre, y los avisos del periodo
    public function index(Request $request)
    {
        $periodoVigente = PeriodoEscolar::vigente();
        $periodos = PeriodoEscolar::orderByDesc('fecha_inicio')->get();

        $idPeriodo = ctype_digit((string) $request->query('periodo')) ? (int) $request->query('periodo') : $periodoVigente?->id;
        $tipo = (string) $request->query('tipo', 'todos');         // '3' CA, '4' FL o 'todos'
        $semestre = (string) $request->query('semestre', 'todos'); // '1'..'6' o 'todos'
        $periodo = $periodos->firstWhere('id', $idPeriodo);

        $filtrarTipo = array_key_exists($tipo, OpcionCaFl::TIPOS);
        $filtrarSemestre = in_array($semestre, ['1', '2', '3', '4', '5', '6'], true);

        $ofertas = OfertaMateria::query()
            ->select('oferta_materia.*')
            ->join('materia as m', 'm.id', '=', 'oferta_materia.id_materia')
            ->with(['materia.opcion', 'docente.usuario', 'clases'])
            ->conInscritos()
            ->when($idPeriodo !== null, fn ($q) => $q->delPeriodo($idPeriodo), fn ($q) => $q->whereRaw('false'))
            ->when($filtrarTipo, fn ($q) => $q->where('m.tipo', (int) $tipo))
            ->when($filtrarSemestre, fn ($q) => $q->where('m.semestre', (int) $semestre))
            ->get();

        // Se pueden abrir ofertas solo en el periodo vigente, si no ha terminado y quedan materias sin oferta
        $abierto = $periodoVigente !== null && $periodoVigente->fecha_fin->toDateString() >= now()->toDateString();
        $esPeriodoAbierto = $abierto && $idPeriodo === $periodoVigente->id;
        $materiasSinOferta = $esPeriodoAbierto ? $this->servicio->materiasSinOferta($idPeriodo) : collect();

        // Una fila por oferta y, en el periodo donde se pueden abrir, una fila "Sin oferta" por cada materia pendiente (con los mismos filtros)
        $filas = $ofertas->map(fn (OfertaMateria $oferta) => ['materia' => $oferta->materia, 'oferta' => $oferta])
            ->concat(
                $materiasSinOferta
                    ->when($filtrarTipo, fn ($c) => $c->where('tipo', (int) $tipo))
                    ->when($filtrarSemestre, fn ($c) => $c->where('semestre', (int) $semestre))
                    ->map(fn ($materia) => ['materia' => $materia, 'oferta' => null])
            )
            ->sortBy(fn (array $fila) => sprintf('%d-%d-%s', $fila['materia']->tipo, $fila['materia']->semestre, mb_strtolower($fila['materia']->nombre)))
            ->values();

        // Se pagina a mano (15 por página) porque la lista junta ofertas y materias sin oferta
        $pagina = max(1, (int) $request->query('page', 1));
        $paginador = new LengthAwarePaginator(
            $filas->forPage($pagina, 15)->values(),
            $filas->count(),
            15,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.ofertas.index', [
            'filas' => $paginador,
            'periodos' => $periodos,
            'periodo' => $periodo,
            'periodoVigente' => $periodoVigente,
            'idPeriodo' => $idPeriodo,
            'tipo' => $tipo,
            'semestre' => $semestre,
            'tipos' => OpcionCaFl::TIPOS,
            'avisos' => $idPeriodo !== null ? $this->servicio->avisos($idPeriodo) : [],
            'puedeAbrir' => $materiasSinOferta->isNotEmpty(),
        ]);
    }

    // Formulario "Abrir oferta": materias de CA/FL sin oferta en el periodo vigente, con los docentes que pueden darlas
    // y cuántos alumnos se inscribirían al abrirla
    public function create()
    {
        $periodo = $this->periodoParaAbrir();

        if (! $periodo) {
            return redirect()->route('admin.ofertas.index')->with('error', 'No hay un periodo vigente o futuro para abrir ofertas.');
        }

        $materias = $this->servicio->materiasSinOferta($periodo->id);

        if ($materias->isEmpty()) {
            return redirect()->route('admin.ofertas.index')->with('error', "Todas las materias de CA y FL ya tienen oferta en el periodo {$periodo->nombre}.");
        }

        // Docentes activos con cada materia (una sola consulta): [id_materia => [{id, nombre, asignadas, plaza}]]
        // asignadas: horas que ya tiene en el periodo; plaza: sus horas de plaza (para avisar si la oferta las rebasa)
        $filasDocentes = DB::table('docente_materia as dm')
            ->join('usuario as u', 'u.id', '=', 'dm.id_docente')
            ->where('dm.estado', 1)
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->whereIn('dm.id_materia', $materias->pluck('id'))
            ->orderBy('u.apellido_pat')->orderBy('u.apellido_mat')->orderBy('u.nombre')
            ->get(['dm.id_materia', 'u.id', 'u.nombre', 'u.apellido_pat', 'u.apellido_mat']);

        $plazas = Docente::whereIn('id_docente', $filasDocentes->pluck('id')->unique())->pluck('horas_plaza', 'id_docente');
        $horasAsignadas = $filasDocentes->pluck('id')->unique()
            ->mapWithKeys(fn ($id) => [$id => $this->validador->horasAsignadasDocente($id, $periodo->id)]);

        $docentesPorMateria = $filasDocentes
            ->groupBy('id_materia')
            ->map(fn ($filas) => $filas->map(fn ($f) => [
                'id' => $f->id,
                'nombre' => trim("{$f->nombre} {$f->apellido_pat} {$f->apellido_mat}"),
                'asignadas' => $horasAsignadas[$f->id],
                'plaza' => $plazas[$f->id] ?? null,
            ])->values())
            ->all();

        $alumnos = $this->alumnosPorOpcionYSemestre();

        return view('admin.ofertas.create', [
            'periodo' => $periodo,
            'materias' => $materias->map(fn ($m) => [
                'id' => $m->id,
                'clave' => $m->clave,
                'nombre' => $m->nombre,
                'tipo' => $m->tipo,
                'siglas' => OpcionCaFl::SIGLAS[$m->tipo],
                'opcion' => $m->opcion->nombre,
                'semestre' => $m->semestre,
                // Semestre en que el alumno elige la opción (CA en 1.º, FL en 3.º)
                'semestre_eleccion' => OpcionCaFl::SEMESTRES[$m->tipo][0],
                'horas' => $m->horas_semana,
                // Alumnos activos del semestre con esa opción: se inscriben al abrir la oferta
                'alumnos' => $alumnos["{$m->tipo}-{$m->id_opcion}-{$m->semestre}"] ?? 0,
            ])->values(),
            'docentesPorMateria' => $docentesPorMateria,
            'tipos' => OpcionCaFl::TIPOS,
        ]);
    }

    // Abre la oferta e inscribe a los alumnos; después lleva a armar su horario
    public function store(StoreOfertaRequest $request): RedirectResponse
    {
        $periodo = PeriodoEscolar::vigente();
        $datos = $request->validated();

        try {
            $resultado = $this->servicio->abrir($periodo->id, (int) $datos['id_materia'], (int) $datos['id_docente']);
        } catch (QueryException $error) {
            // Dos administradores abrieron la misma oferta a la vez: la base de datos lo impide (uq_oferta_periodo_materia)
            if ($error->getCode() === '23505' && str_contains($error->getMessage(), 'uq_oferta_periodo_materia')) {
                return back()->withInput()->withErrors(['id_materia' => 'Esa materia ya tiene oferta en el periodo vigente.']);
            }

            return $this->falloDeBaseDeDatos('abrir oferta de CA/FL', $error)->withInput();
        }

        $oferta = $resultado['oferta']->load('materia.opcion');
        $inscritos = $resultado['inscritos'];

        return redirect()
            ->route('admin.ofertas.horario', $oferta)
            ->with('exito', "Se abrió la oferta de {$this->nombreOferta($oferta)} con {$inscritos} "
                . ($inscritos === 1 ? 'alumno inscrito' : 'alumnos inscritos') . '. Ahora arma su horario.');
    }

    // Cambia el docente de la oferta (sus clases cambian con él)
    public function cambiarDocente(UpdateOfertaDocenteRequest $request, OfertaMateria $oferta): RedirectResponse
    {
        $oferta->load(['periodo', 'materia.opcion']);

        if (! $oferta->permiteEditarHorario()) {
            return back()->with('error', "El periodo {$oferta->periodo->nombre} ya terminó: la oferta no se puede modificar.");
        }

        try {
            $motivos = $this->servicio->cambiarDocente($oferta, (int) $request->validated()['id_docente']);
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos('cambiar docente de la oferta', $error);
        }

        if ($motivos !== []) {
            return back()->withErrors(['id_docente' => $motivos]);
        }

        $docente = Docente::with('usuario')->find($request->validated()['id_docente']);

        return back()->with('exito', "{$docente->usuario->nombre_completo} imparte ahora la oferta de {$this->nombreOferta($oferta)}.");
    }

    // Pantalla del horario de la oferta: celdas permitidas, sus clases y, por celda, qué está ocupado (docente, aulas y grupos del semestre)
    public function horario(OfertaMateria $oferta)
    {
        $oferta->load(['periodo', 'materia.opcion', 'docente.usuario']);
        $permitidas = $oferta->celdasPermitidas();
        $clases = DetalleHorarioGrupo::deLaOferta($oferta->id)->orderBy('dia_semana')->orderBy('bloque')->get();

        return view('admin.ofertas.horario', [
            'oferta' => $oferta,
            'editable' => $oferta->permiteEditarHorario(),
            'filas' => DetalleHorarioGrupo::filasDeLaCuadricula(),
            // null: el semestre no tiene bloque reservado (se puede usar cualquier celda, sin dejar a un grupo sin opción)
            'celdasPermitidas' => $permitidas === null ? null : array_map(fn ($c) => "{$c[0]}-{$c[1]}", $permitidas),
            'celdasActuales' => $clases->map(fn ($c) => "{$c->dia_semana}-{$c->bloque}")->all(),
            'aulaActual' => $clases->first()?->id_salon,
            'ocupacion' => $this->ocupacionPorCelda($oferta),
            'aulas' => Salon::orderBy('edificio')->orderBy('descripcion')->get()
                ->map(fn (Salon $s) => ['id' => $s->id, 'texto' => $s->etiqueta, 'tipo' => $s->tipo])->values(),
            'docentes' => $this->servicio->docentesDeLaMateria($oferta->id_materia)
                ->map(fn (Docente $d) => ['id' => $d->id_docente, 'nombre' => $d->usuario->nombre_completo])->values(),
            'inscritos' => $oferta->totalInscritos(),
            'horasAsignadasDocente' => $this->validador->horasAsignadasDocente($oferta->id_docente, $oferta->id_periodo),
        ]);
    }

    // Guarda el horario completo de la oferta: reemplaza sus clases por las celdas elegidas, todas en la misma aula.
    // Cada celda se revisa con HorarioOpcionValidator; si alguna falla, no se guarda nada y se dice qué celda y por qué.
    public function guardarHorario(GuardarHorarioOfertaRequest $request, OfertaMateria $oferta): RedirectResponse
    {
        $oferta->load(['periodo', 'materia.opcion']);

        if (! $oferta->permiteEditarHorario()) {
            return redirect()->route('admin.ofertas.horario', $oferta)
                ->with('error', "El periodo {$oferta->periodo->nombre} ya terminó: el horario de la oferta no se puede modificar.");
        }

        $datos = $request->validated();
        // Celdas como [día, bloque], en orden de día y bloque (así los mensajes salen ordenados)
        $celdas = collect($datos['celdas'])->map(fn ($celda) => array_map('intval', explode('-', $celda)))->sort()->values();

        DB::beginTransaction();

        try {
            // Bloqueos en el mismo orden que la captura: la oferta, su docente y el aula
            $oferta = OfertaMateria::with('materia.opcion')->lockForUpdate()->findOrFail($oferta->id);
            Docente::whereKey($oferta->id_docente)->lockForUpdate()->first();
            if (! empty($datos['id_salon'])) {
                Salon::whereKey($datos['id_salon'])->lockForUpdate()->first();
            }

            // Se quitan las clases actuales y se vuelven a crear las elegidas (si algo falla, el rollBack las devuelve)
            DetalleHorarioGrupo::deLaOferta($oferta->id)->delete();

            $errores = [];
            $avisos = [];

            foreach ($celdas as [$dia, $bloque]) {
                $resultado = $this->validadorOferta->validarClase([
                    'id_oferta' => $oferta->id,
                    'id_salon' => $datos['id_salon'],
                    'dia_semana' => $dia,
                    'bloque' => $bloque,
                ]);

                if ($resultado['errores'] !== []) {
                    $cuando = ucfirst($this->validador->textoDiaBloque($dia, $bloque));
                    foreach ($resultado['errores'] as $error) {
                        $errores[] = "{$cuando}: {$error}";
                    }

                    continue;
                }

                DetalleHorarioGrupo::create([
                    'id_oferta' => $oferta->id,
                    'id_docente' => $oferta->id_docente,
                    'id_materia' => $oferta->id_materia,
                    'id_salon' => $datos['id_salon'],
                    'dia_semana' => $dia,
                    'bloque' => $bloque,
                ]);

                // El aviso de horas de plaza de la última clase ya trae el total final
                $avisos = $resultado['avisos'];
            }

            if ($errores !== []) {
                DB::rollBack();

                return back()->withInput()->withErrors(['horario' => $errores]);
            }

            DB::commit();
        } catch (QueryException $error) {
            DB::rollBack();

            return $this->falloDeBaseDeDatos('guardar horario de la oferta', $error)->withInput();
        }

        $horas = $oferta->materia->horas_semana;
        $mensaje = $celdas->isEmpty()
            ? "La oferta de {$this->nombreOferta($oferta)} quedó sin clases."
            : "Se guardó el horario de la oferta de {$this->nombreOferta($oferta)}: {$celdas->count()} de {$horas} horas.";

        return redirect()
            ->route('admin.ofertas.horario', $oferta)
            ->with('exito', trim($mensaje . ' ' . implode(' ', array_map(fn ($aviso) => "Aviso: {$aviso}", $avisos))));
    }

    // Periodo donde se pueden abrir ofertas: el vigente, si no ha terminado
    private function periodoParaAbrir(): ?PeriodoEscolar
    {
        $periodo = PeriodoEscolar::vigente();

        return ($periodo && $periodo->fecha_fin->toDateString() >= now()->toDateString()) ? $periodo : null;
    }

    // Alumnos activos con opción, por tipo, opción y semestre: ["3-5-1" => n] (tipo-id_opcion-semestre)
    private function alumnosPorOpcionYSemestre(): array
    {
        $conteos = [];

        foreach ([OpcionCaFl::TIPO_CA => 'id_opcion_ca', OpcionCaFl::TIPO_FL => 'id_opcion_fl'] as $tipo => $columna) {
            $filas = DB::table('alumno as a')
                ->join('usuario as u', 'u.id', '=', 'a.id_alumno')
                ->where('u.estado', User::ESTADO_ACTIVO)
                ->whereNotNull("a.{$columna}")
                ->groupBy("a.{$columna}", 'a.semestre')
                ->get([DB::raw("a.{$columna} as id_opcion"), 'a.semestre', DB::raw('count(*) as total')]);

            foreach ($filas as $fila) {
                $conteos["{$tipo}-{$fila->id_opcion}-{$fila->semestre}"] = (int) $fila->total;
            }
        }

        return $conteos;
    }

    /**
     * Qué hay en cada celda del periodo fuera de esta oferta: ["1-4" => ['docente' => texto|null, 'aulas' => [id_salon => "1°A"], 'grupos' => ["1°A"]]].
     * 'docente': por qué el docente de la oferta no puede ("Tiene clase en el grupo 1°A" o "No está disponible").
     * 'grupos': grupos del semestre de la materia con clase en esa celda (sus alumnos chocarían con la opción).
     */
    private function ocupacionPorCelda(OfertaMateria $oferta): array
    {
        $docente = $oferta->docente;
        $semestre = $oferta->materia->semestre;
        $ocupacion = [];

        foreach (array_keys(config('horario.dias')) as $dia) {
            foreach (array_keys(config('horario.bloques')) as $bloque) {
                $ocupacion["{$dia}-{$bloque}"] = [
                    'docente' => $docente->estaDisponible($dia, $bloque) ? null : 'No está disponible',
                    'aulas' => [],
                    'grupos' => [],
                ];
            }
        }

        $clases = DetalleHorarioGrupo::delPeriodo($oferta->id_periodo)
            ->where(fn ($q) => $q->whereNull('id_oferta')->orWhere('id_oferta', '!=', $oferta->id))
            ->with(DetalleHorarioGrupo::CON_UBICACION)
            ->get();

        foreach ($clases as $clase) {
            $celda = "{$clase->dia_semana}-{$clase->bloque}";
            $ocupacion[$celda]['aulas'][$clase->id_salon] = $clase->lugar_corto;

            if ($clase->id_docente === $docente->id_docente) {
                $ocupacion[$celda]['docente'] = "Tiene clase en {$clase->ubicacion}";
            }

            if ($clase->horario?->grupo?->semestre === $semestre) {
                $ocupacion[$celda]['grupos'][] = $clase->horario->grupo->nombre_grupo;
            }
        }

        return $ocupacion;
    }

    // "CA Música (1.º)"
    private function nombreOferta(OfertaMateria $oferta): string
    {
        $opcion = $oferta->materia->opcion;

        return "{$opcion->siglas} {$opcion->nombre} ({$oferta->materia->semestre}.º)";
    }

    private function falloDeBaseDeDatos(string $accion, QueryException $error): RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        return back()->with('error', self::MENSAJE_ERROR);
    }
}
