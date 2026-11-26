<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClaseRequest;
use App\Http\Requests\UpdateClaseRequest;
use App\Models\DetalleHorarioGrupo;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\HorarioGrupo;
use App\Models\Salon;
use App\Services\ValidadorHorario;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Captura de las clases del horario de un grupo (HU-07 y HU-08). Solo el Administrador (rol 1).
 * Cada clase vale 1 hora. Las reglas 1 a 7 son errores (no se guarda); las 8 y 9 son avisos de horas
 * (se guarda y se avisa). Ver App\Services\ValidadorHorario.
 *
 * Respuestas: JSON cuando la petición lo espera (la cuadrícula usa fetch) y redirección con mensajes en los demás casos.
 *   JSON éxito: { message, clase, avisos, resumen, docentes }   JSON error de reglas: 422 { message, errores, avisos }
 * Concurrencia: al guardar se bloquea (en este orden) el horario del grupo, el docente y el aula, y la validación
 * se hace con los bloqueos tomados; así dos capturas simultáneas no pueden provocar un choque de docente o de aula.
 */
class ClaseHorarioController extends Controller
{
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    public function __construct(private ValidadorHorario $validador)
    {
    }

    public function store(StoreClaseRequest $request, Grupo $grupo): JsonResponse|RedirectResponse
    {
        $grupo->load('periodo');

        if (! $grupo->permiteEditarHorario()) {
            return $this->periodoCerrado($request, $grupo);
        }

        try {
            $resultado = $this->guardar($grupo, $request->validated(), null);
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos($request, 'guardar clase del horario', $error);
        }

        return $this->responder($request, $grupo, $resultado, 'La clase se guardó en el horario.', 201);
    }

    // Cambia docente, materia o aula; el día y el bloque de la clase no se mueven
    public function update(UpdateClaseRequest $request, Grupo $grupo, DetalleHorarioGrupo $clase): JsonResponse|RedirectResponse
    {
        $this->validarClaseDelGrupo($grupo, $clase);
        $grupo->load('periodo');

        if (! $grupo->permiteEditarHorario()) {
            return $this->periodoCerrado($request, $grupo);
        }

        $docenteAnterior = $clase->id_docente;

        try {
            $resultado = $this->guardar($grupo, $request->validated(), $clase);
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos($request, 'actualizar clase del horario', $error);
        }

        $resultado['docentes_afectados'] = [$docenteAnterior, $request->validated()['id_docente']];

        return $this->responder($request, $grupo, $resultado, 'La clase se actualizó.');
    }

    // Vacía la celda
    public function destroy(Request $request, Grupo $grupo, DetalleHorarioGrupo $clase): JsonResponse|RedirectResponse
    {
        $this->validarClaseDelGrupo($grupo, $clase);
        $grupo->load('periodo');

        if (! $grupo->permiteEditarHorario()) {
            return $this->periodoCerrado($request, $grupo);
        }

        $idDocente = $clase->id_docente;

        try {
            $clase->delete();
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos($request, 'vaciar celda del horario', $error);
        }

        return $this->responder($request, $grupo, ['errores' => [], 'avisos' => [], 'clase' => null, 'docentes_afectados' => [$idDocente]], 'La celda quedó vacía.');
    }

    // Valida y guarda dentro de una transacción con los bloqueos tomados. Devuelve ['errores', 'avisos', 'clase'].
    private function guardar(Grupo $grupo, array $datos, ?DetalleHorarioGrupo $clase): array
    {
        return DB::transaction(function () use ($grupo, $datos, $clase) {
            // Crea el horario del grupo si aún no existe y lo bloquea (primer bloqueo, siempre el mismo orden)
            DB::table('horario_grupo')->insertOrIgnore(['id_grupo' => $grupo->id]);
            $horario = HorarioGrupo::where('id_grupo', $grupo->id)->lockForUpdate()->firstOrFail();

            // Segundo y tercer bloqueo: docente y aula (en ese orden)
            Docente::whereKey($datos['id_docente'])->lockForUpdate()->first();
            Salon::whereKey($datos['id_salon'])->lockForUpdate()->first();

            if ($clase) {
                // Si otra persona la vació mientras tanto, ya no se puede editar
                $clase = DetalleHorarioGrupo::whereKey($clase->id)->lockForUpdate()->first();

                if (! $clase) {
                    return ['errores' => ['La clase ya no existe: alguien más la quitó del horario. Recarga la cuadrícula.'], 'avisos' => [], 'clase' => null];
                }

                $datos['dia_semana'] = $clase->dia_semana;
                $datos['bloque'] = $clase->bloque;
            }

            $resultado = $this->validador->validarClase($datos + ['id_grupo' => $grupo->id], $clase?->id);

            if (count($resultado['errores']) > 0) {
                return $resultado + ['clase' => null];
            }

            $campos = [
                'id_docente' => $datos['id_docente'],
                'id_materia' => $datos['id_materia'],
                'id_salon' => $datos['id_salon'],
            ];

            if ($clase) {
                $clase->update($campos);
            } else {
                $clase = DetalleHorarioGrupo::create($campos + [
                    'id_horario_grupo' => $horario->id,
                    'dia_semana' => $datos['dia_semana'],
                    'bloque' => $datos['bloque'],
                ]);
            }

            return $resultado + ['clase' => $clase];
        });
    }

    private function responder(Request $request, Grupo $grupo, array $resultado, string $mensaje, int $codigoExito = 200): JsonResponse|RedirectResponse
    {
        $errores = $resultado['errores'];
        $avisos = $resultado['avisos'];

        if ($request->expectsJson()) {
            if (count($errores) > 0) {
                return response()->json(['message' => 'La clase no se guardó.', 'errores' => $errores, 'avisos' => $avisos], 422);
            }

            $idPeriodo = $grupo->id_periodo;
            $idsDocentes = array_values(array_unique(array_filter(
                $resultado['docentes_afectados'] ?? [$resultado['clase']?->id_docente]
            )));

            return response()->json([
                'message' => $mensaje,
                'clase' => $resultado['clase']?->comoCelda(),
                'avisos' => $avisos,
                'resumen' => $this->validador->resumenHorasGrupoPlano($grupo),
                'docentes' => array_map(fn ($idDocente) => [
                    'id' => $idDocente,
                    'horas_asignadas' => $this->validador->horasAsignadasDocente($idDocente, $idPeriodo),
                    'horas_plaza' => Docente::find($idDocente)?->horas_plaza,
                ], $idsDocentes),
            ], $codigoExito);
        }

        if (count($errores) > 0) {
            return back()->withInput()->withErrors(['clase' => $errores]);
        }

        // Los avisos de horas no bloquean: se muestran junto al mensaje de éxito
        return redirect()
            ->route('admin.horarios.edit', $grupo)
            ->with('exito', trim($mensaje . ' ' . implode(' ', array_map(fn ($aviso) => "Aviso: {$aviso}", $avisos))));
    }

    // La clase de la URL debe ser del horario del grupo de la URL
    private function validarClaseDelGrupo(Grupo $grupo, DetalleHorarioGrupo $clase): void
    {
        $pertenece = HorarioGrupo::where('id', $clase->id_horario_grupo)->where('id_grupo', $grupo->id)->exists();

        if (! $pertenece) {
            abort(404);
        }
    }

    private function periodoCerrado(Request $request, Grupo $grupo): JsonResponse|RedirectResponse
    {
        $mensaje = "El periodo {$grupo->periodo->nombre} ya terminó: su horario no se puede modificar.";

        if ($request->expectsJson()) {
            return response()->json(['message' => 'La clase no se guardó.', 'errores' => [$mensaje], 'avisos' => []], 422);
        }

        return redirect()->route('admin.horarios.edit', $grupo)->with('error', $mensaje);
    }

    // Registra el detalle técnico (sin datos sensibles) y devuelve un mensaje genérico
    private function falloDeBaseDeDatos(Request $request, string $accion, QueryException $error): JsonResponse|RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MENSAJE_ERROR, 'errores' => [self::MENSAJE_ERROR], 'avisos' => []], 500);
        }

        return back()->with('error', self::MENSAJE_ERROR);
    }
}
