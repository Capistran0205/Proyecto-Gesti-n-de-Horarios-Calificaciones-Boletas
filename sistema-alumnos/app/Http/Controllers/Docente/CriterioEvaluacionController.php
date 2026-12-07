<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Http\Requests\CopiarCriteriosRequest;
use App\Http\Requests\GuardarCriteriosRequest;
use App\Models\Docente;
use App\Models\Materia;
use App\Models\PeriodoEscolar;
use App\Services\CriteriosEvaluacionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Criterios de evaluación por materia y bloque (Plan 09, HU-11). Solo para el Docente (rol 2).
 * Un conjunto por docente + materia + periodo + bloque, compartido por todos sus grupos de esa materia y por su oferta de CA/FL.
 * El docente solo ve y edita las materias que imparte en el periodo en curso; su número sale de la sesión.
 * Las reglas (suma 10, bloqueo, copiar del bloque 1) viven en CriteriosEvaluacionService; los errores llegan a la vista en $errors.
 * Los avisos de éxito llegan como session('exito'); "criterios_completos" avisa que ya están los tres bloques.
 */
class CriterioEvaluacionController extends Controller
{
    public function __construct(private CriteriosEvaluacionService $criterios)
    {
    }

    // Pantalla "Criterios de evaluación por materia": una fila por materia que el docente imparte en el periodo,
    // con el estado de sus tres bloques y si la captura está habilitada. Sin periodo en curso, la lista queda vacía.
    public function index()
    {
        $docente = $this->docente();
        $periodo = PeriodoEscolar::vigente();

        return view('docente.criterios.index', [
            'docente' => $docente->usuario,
            'periodo' => $periodo,
            'filas' => $periodo ? $this->materiasDelDocente($docente, $periodo) : [],
        ]);
    }

    // Formulario para definir los criterios de un bloque (todo el conjunto en un solo formulario). Si el bloque ya tiene
    // calificaciones, la vista lo muestra en solo lectura. El formulario se llena con lo que escribió (si hubo errores) o con lo guardado.
    public function edit(Materia $materia, int $bloque)
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();
        abort_unless($docente->imparteMateria($materia->id, $periodo->id), 403, 'No impartes esta materia.');

        $estado = $this->criterios->estado($docente->id_docente, $materia->id, $periodo->id);

        return view('docente.criterios.edit', [
            'materia' => $materia,
            'periodo' => $periodo,
            'bloque' => $bloque,
            'grupos' => $this->gruposDeLaMateria($docente, $materia, $periodo),
            'estado' => $estado, // [bloque => criterios, suma, definido, bloqueado]
            'criterios' => $estado[$bloque]['criterios'],
            'bloqueado' => $estado[$bloque]['bloqueado'],
            'faltantes' => $this->faltantes($estado),
            'habilitada' => $this->faltantes($estado) === [],
            // Destinos de "copiar del bloque 1" que ya tienen criterios (la ventana pide confirmar el reemplazo)
            'conCriterios' => array_values(array_filter([2, 3], fn ($b) => $estado[$b]['criterios']->isNotEmpty())),
        ]);
    }

    // Guarda el conjunto completo del bloque. Si algo no cumple, el servicio lanza un error de validación (se regresa al formulario
    // con los mensajes y lo escrito). Al terminar avisa si ya están los tres bloques y se puede capturar.
    public function update(GuardarCriteriosRequest $request, Materia $materia, int $bloque): RedirectResponse
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();

        $this->criterios->guardarBloque($docente, $materia->id, $periodo->id, $bloque, (array) $request->validated('criterios', []));

        $faltantes = $this->criterios->bloquesFaltantes($docente->id_docente, $materia->id, $periodo->id);

        return redirect()
            ->route('docente.calificaciones.criterios.edit', [$materia, $bloque])
            ->with('exito', "Se guardaron los criterios del bloque {$bloque} de {$materia->clave}. " . $this->estadoDeLosTresBloques($faltantes));
    }

    // Copia los criterios del bloque 1 a los bloques elegidos. Si algún destino ya tiene criterios, solo reemplaza con "reemplazar" (confirmado en la ventana).
    public function copiar(CopiarCriteriosRequest $request, Materia $materia): RedirectResponse
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();

        $copiados = $this->criterios->copiarDelBloque1(
            $docente,
            $materia->id,
            $periodo->id,
            $request->validated('destinos'),
            $request->boolean('reemplazar'),
        );

        $faltantes = $this->criterios->bloquesFaltantes($docente->id_docente, $materia->id, $periodo->id);

        return redirect()
            ->route('docente.calificaciones.criterios.edit', [$materia, 1])
            ->with('exito', 'Se copiaron los criterios del bloque 1 ' . (count($copiados) === 1 ? "al bloque {$copiados[0]}" : 'a los bloques ' . implode(' y ', $copiados)) . '. ' . $this->estadoDeLosTresBloques($faltantes));
    }

    // Frase que dice si ya se puede capturar o qué bloques faltan por definir (se agrega al aviso de "Criterios guardados")
    private function estadoDeLosTresBloques(array $faltantes): string
    {
        if ($faltantes === []) {
            return 'Ya están definidos los tres bloques: ya puedes capturar calificaciones.';
        }

        return (count($faltantes) === 1 ? 'Falta definir el bloque ' : 'Faltan por definir los bloques ')
            . implode(' y ', $faltantes) . ' para poder capturar calificaciones.';
    }

    // Bloques sin criterios con suma 10, a partir del estado de los tres bloques
    private function faltantes(array $estado): array
    {
        return array_keys(array_filter($estado, fn ($datos) => ! $datos['definido']));
    }

    // Materias que el docente imparte en el periodo (de grupo o de oferta de CA/FL), con sus grupos y el estado de sus criterios.
    // Una fila por materia: [id, clave, materia, es_opcion, grupos, faltantes, habilitada, bloques => [1..3 => estado]].
    private function materiasDelDocente(Docente $docente, PeriodoEscolar $periodo): array
    {
        $clases = DB::table('vw_horario_docente')
            ->where('id_docente', $docente->id_docente)
            ->where('id_periodo', $periodo->id)
            ->select('id_materia', 'materia_clave', 'materia_nombre', 'grupo_nombre', 'id_oferta')
            ->distinct()
            ->orderBy('materia_clave')
            ->orderBy('grupo_nombre')
            ->get()
            ->groupBy('id_materia');

        $tipos = Materia::whereIn('id', $clases->keys())->pluck('tipo', 'id');

        return $clases->map(function ($filas, $idMateria) use ($docente, $periodo, $tipos) {
            $estado = $this->criterios->estado($docente->id_docente, (int) $idMateria, $periodo->id);
            $faltantes = $this->faltantes($estado);

            return [
                'id' => (int) $idMateria,
                'clave' => $filas->first()->materia_clave,
                'materia' => $filas->first()->materia_nombre,
                'tipo' => (int) ($tipos[$idMateria] ?? 0),
                'es_opcion' => Materia::esTipoDeOpcion((int) ($tipos[$idMateria] ?? 0)),
                'grupos' => $filas->pluck('grupo_nombre')->filter()->unique()->values()->all(),
                'faltantes' => $faltantes,
                'habilitada' => $faltantes === [],
                'bloques' => $estado,
            ];
        })->values()->all();
    }

    // Nombres de los grupos a los que aplican los criterios de la materia (vacío en CA/FL: se aplican a su oferta)
    private function gruposDeLaMateria(Docente $docente, Materia $materia, PeriodoEscolar $periodo): array
    {
        return DB::table('vw_horario_docente')
            ->where('id_docente', $docente->id_docente)
            ->where('id_periodo', $periodo->id)
            ->where('id_materia', $materia->id)
            ->whereNotNull('id_grupo')
            ->distinct()
            ->orderBy('grupo_nombre')
            ->pluck('grupo_nombre')
            ->all();
    }

    // Perfil de docente de quien inició sesión (sale de la sesión, nunca del formulario)
    private function docente(): Docente
    {
        return auth()->user()->docente ?? abort(403, 'Tu cuenta no tiene un perfil de docente.');
    }

    private function periodoVigente(): PeriodoEscolar
    {
        return PeriodoEscolar::vigente() ?? abort(404, 'No hay un periodo escolar registrado.');
    }
}
