<?php

namespace App\Http\Controllers\SuperUsuario;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOfertaCupoRequest;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\PeriodoEscolar;
use App\Services\OfertaMateriaService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Cupo de las ofertas de CA/FL (Plan 13, RN-CAFL-07). Solo el SuperUsuario (rol 0): el administrador abre las ofertas con cupo 40
 * y solo el SuperUsuario puede cambiarlo. El listado es de consulta y sirve para llegar a la pantalla de cupo de cada oferta.
 * Nunca por debajo de los alumnos inscritos; no se cambia en periodos que ya terminaron.
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación llegan en $errors.
 */
class OfertaCupoController extends Controller
{
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    public function __construct(private OfertaMateriaService $servicio)
    {
    }

    // Ofertas de un periodo (por defecto el vigente) con su cupo e inscritos, filtradas por tipo (CA/FL) y semestre
    public function index(Request $request)
    {
        $periodoVigente = PeriodoEscolar::vigente();

        $idPeriodo = ctype_digit((string) $request->query('periodo')) ? (int) $request->query('periodo') : $periodoVigente?->id;
        $tipo = (string) $request->query('tipo', 'todos');         // '3' CA, '4' FL o 'todos'
        $semestre = (string) $request->query('semestre', 'todos'); // '1'..'6' o 'todos'

        $ofertas = OfertaMateria::query()
            ->select('oferta_materia.*')
            ->join('materia as m', 'm.id', '=', 'oferta_materia.id_materia')
            ->with(['materia.opcion', 'docente.usuario'])
            ->conInscritos()
            ->when($idPeriodo !== null, fn ($q) => $q->delPeriodo($idPeriodo), fn ($q) => $q->whereRaw('false'))
            ->when(array_key_exists($tipo, OpcionCaFl::TIPOS), fn ($q) => $q->where('m.tipo', (int) $tipo))
            ->when(in_array($semestre, ['1', '2', '3', '4', '5', '6'], true), fn ($q) => $q->where('m.semestre', (int) $semestre))
            ->orderBy('m.tipo')
            ->orderBy('m.semestre')
            ->orderBy('m.nombre')
            ->paginate(15)
            ->withQueryString();

        return view('superusuario.ofertas.index', [
            'ofertas' => $ofertas,
            'periodos' => PeriodoEscolar::orderByDesc('fecha_inicio')->get(),
            'periodoVigente' => $periodoVigente,
            'idPeriodo' => $idPeriodo,
            'tipo' => $tipo,
            'semestre' => $semestre,
            'tipos' => OpcionCaFl::TIPOS,
        ]);
    }

    // Pantalla para cambiar el cupo de una oferta
    public function edit(OfertaMateria $oferta)
    {
        $oferta->load(['periodo', 'materia.opcion', 'docente.usuario']);

        return view('superusuario.ofertas.cupo', [
            'oferta' => $oferta,
            'inscritos' => $oferta->totalInscritos(),
            'editable' => $oferta->permiteEditarHorario(),
            'cupoInicial' => OfertaMateria::CAPACIDAD_INICIAL,
            'cupoMaximo' => OfertaMateria::CAPACIDAD_MAXIMA_BD,
        ]);
    }

    // Guarda el cupo nuevo; si no se puede (periodo terminado, menos que los inscritos), no cambia nada y dice el motivo
    public function update(UpdateOfertaCupoRequest $request, OfertaMateria $oferta): RedirectResponse
    {
        $cupo = (int) $request->validated()['capacidad_max'];

        try {
            $resultado = $this->servicio->cambiarCupo($oferta, $cupo);
        } catch (QueryException $error) {
            Log::error('Error al actualizar el cupo de la oferta de CA/FL', ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

            return back()->withInput()->with('error', self::MENSAJE_ERROR);
        }

        if (! $resultado['ok']) {
            return back()->withInput()->withErrors(['capacidad_max' => $resultado['mensaje']]);
        }

        $oferta->load('materia.opcion');
        $opcion = $oferta->materia->opcion;

        return redirect()
            ->route('superusuario.ofertas.index', ['periodo' => $oferta->id_periodo])
            ->with('exito', "El cupo de {$opcion->siglas} {$opcion->nombre} ({$oferta->materia->semestre}.º) ahora es de {$cupo} alumnos.");
    }
}
