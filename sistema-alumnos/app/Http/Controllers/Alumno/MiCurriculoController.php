<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Http\Requests\EleccionOpcionRequest;
use App\Models\Alumno;
use App\Models\Materia;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\PeriodoEscolar;
use App\Services\EleccionCaFlService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * Mi currículum (Plan 13): el alumno elige su currículum ampliado (en 1.º) o su formación laboral (en 3.º) entre las ofertas abiertas
 * de su semestre, y consulta las opciones que ya tiene. Rol 3. Su id sale de la sesión, nunca de la URL.
 */
class MiCurriculoController extends Controller
{
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    public function __construct(private EleccionCaFlService $servicio)
    {
    }

    // Pantalla con las ofertas para elegir (si le toca) y las opciones que ya tiene registradas
    public function index()
    {
        $usuario = auth()->user();
        $perfil = $this->perfilDelAlumno();
        $periodo = PeriodoEscolar::vigente();

        // Tipo que le toca elegir (3 = CA, 4 = FL) o null; si le toca, el motivo por el que todavía no puede (null = sí puede)
        $tipo = $perfil->tipoPorElegir();
        $motivo = $tipo !== null ? $this->servicio->motivoNoPuedeElegir($perfil, $periodo) : null;

        // Solo si puede elegir se arma la lista de ofertas: abiertas, completas, con lugares y choques de cada una
        $ofertas = $tipo !== null && $motivo === null
            ? $this->servicio->ofertasParaElegir($perfil, $periodo)
            : collect();

        return view('alumno.curriculo.index', [
            'alumno' => $usuario,
            'perfil' => $perfil,
            'periodo' => $periodo,
            'grupo' => $periodo ? $perfil->grupoVigente() : null,
            'tipo' => $tipo,
            'siglas' => $tipo !== null ? OpcionCaFl::SIGLAS[$tipo] : null,
            'motivo' => $motivo,
            'ofertas' => $ofertas,
            'registradas' => $periodo ? $this->opcionesRegistradas($perfil, $periodo) : [],
        ]);
    }

    // Guarda la opción elegida. Si no se puede (cupo, choque, etc.) no guarda nada y regresa con el motivo
    public function store(EleccionOpcionRequest $request): RedirectResponse
    {
        $perfil = $this->perfilDelAlumno();

        try {
            $resultado = $this->servicio->elegir($perfil, (int) $request->validated()['id_oferta']);
        } catch (QueryException $error) {
            Log::error('Error al registrar la opción de CA/FL del alumno', ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

            return back()->with('error', self::MENSAJE_ERROR);
        }

        if ($resultado['ok']) {
            return redirect()->route('alumno.curriculo.index')
                ->with('exito', $resultado['mensaje'] . ' En los siguientes semestres se te inscribirá automáticamente en esta misma opción; no tendrás que elegir de nuevo.');
        }

        // Si no se pudo, regresa con la oferta que había elegido (withInput) para que la pantalla la deje marcada.
        // Un choque de horario se muestra con el detalle de las clases que chocan; los demás motivos, como error general.
        if ($resultado['codigo'] === EleccionCaFlService::CODIGO_CHOQUE) {
            return back()->withInput()->with('choque_eleccion', ['mensaje' => $resultado['mensaje'], 'choques' => $resultado['choques']]);
        }

        return back()->withInput()->with('error', $resultado['mensaje']);
    }

    // Perfil del alumno de la sesión; si la cuenta no es de un alumno, no entra
    private function perfilDelAlumno(): Alumno
    {
        $perfil = auth()->user()->alumno;

        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de alumno.');
        }

        return $perfil;
    }

    /**
     * Opciones que el alumno ya tiene (CA y FL), una fila por cada una, con lo que se cursa en su semestre:
     * ['tipo', 'siglas', 'opcion', 'materia' (la de su semestre o null), 'oferta' (la del periodo o null), 'inscrito' (bool), 'clases'].
     * Sin materia: la opción no se cursa en este semestre. Con materia pero sin oferta: todavía no se abre. Con oferta: sus clases salen de su horario.
     */
    private function opcionesRegistradas(Alumno $perfil, PeriodoEscolar $periodo): array
    {
        $clases = $perfil->clasesDelPeriodo($periodo->id);
        $filas = [];

        foreach ([OpcionCaFl::TIPO_CA, OpcionCaFl::TIPO_FL] as $tipo) {
            $opcion = $perfil->opcionDeTipo($tipo);

            if (! $opcion) {
                continue;
            }

            // Materia de la opción para el semestre del alumno (una por opción y semestre) y su oferta en el periodo
            $materia = Materia::where('id_opcion', $opcion->id)->where('semestre', $perfil->semestre)->first();
            $oferta = $materia
                ? OfertaMateria::delPeriodo($periodo->id)->where('id_materia', $materia->id)->with('docente.usuario')->first()
                : null;

            $filas[] = [
                'tipo' => $tipo,
                'siglas' => OpcionCaFl::SIGLAS[$tipo],
                'opcion' => $opcion,
                'materia' => $materia,
                'oferta' => $oferta,
                'inscrito' => $oferta !== null && $perfil->inscripcionesOpcion()
                    ->where('id_periodo', $periodo->id)->where('id_materia', $materia->id)->exists(),
                'clases' => $oferta ? $clases->where('id_oferta', $oferta->id)->values() : collect(),
            ];
        }

        return $filas;
    }
}
