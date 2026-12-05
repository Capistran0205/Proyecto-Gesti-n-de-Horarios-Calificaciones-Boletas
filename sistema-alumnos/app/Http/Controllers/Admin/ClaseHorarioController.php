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

// Este archivo guarda los cambios de la cuadrícula del horario: agregar una clase a una celda, cambiarla o dejar la celda vacía.
// Cada cambio se revisa con las reglas de ValidadorHorario antes de guardarse.
/**
 * Captura de las clases del horario de un grupo (HU-07 y HU-08). Solo el Administrador (rol 1).
 * Cada clase vale 1 hora. Las reglas 1 a 7 y la 10 (una materia la da un solo docente por grupo) son errores (no se guarda);
 * las 8 y 9 son avisos de horas (se guarda y se avisa). Ver App\Services\ValidadorHorario.
 *
 * Respuestas: JSON cuando la petición lo espera (la cuadrícula usa fetch) y redirección con mensajes en los demás casos.
 *   JSON éxito: { message, clase, avisos, resumen, docentes }   JSON error de reglas: 422 { message, errores, avisos }
 * Concurrencia: al guardar se bloquea (en este orden) el horario del grupo, el docente y el aula, y la validación
 * se hace con los bloqueos tomados; así dos capturas simultáneas no pueden provocar un choque de docente o de aula.
 */
class ClaseHorarioController extends Controller
{
    // Mensaje general que se muestra cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Se recibe el servicio ValidadorHorario, que revisa las reglas de cada clase
    public function __construct(private ValidadorHorario $validador)
    {
    }

    // Agrega una clase a una celda vacía (día y bloque). El formato de los datos ya viene revisado por StoreClaseRequest.
    public function store(StoreClaseRequest $request, Grupo $grupo): JsonResponse|RedirectResponse
    {
        // Se carga el periodo del grupo para saber si su horario todavía se puede modificar (si el periodo ya terminó, no se guarda nada).
        $grupo->load('periodo');

        if (! $grupo->permiteEditarHorario()) {
            return $this->periodoCerrado($request, $grupo);
        }

        try {
            // Revisa las reglas y guarda la clase (null significa que es una clase nueva).
            $resultado = $this->guardar($grupo, $request->validated(), null);
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos($request, 'guardar clase del horario', $error);
        }

        // Responde con la clase guardada y, si hubo avisos de horas, también los avisos (la clase se guarda de todos modos).
        return $this->responder($request, $grupo, $resultado, 'La clase se guardó en el horario.', 201);
    }

    // Cambia el docente, la materia o el aula de una clase que ya existe. El día y el bloque no se mueven:
    // para eso se vacía la celda y se captura de nuevo.
    public function update(UpdateClaseRequest $request, Grupo $grupo, DetalleHorarioGrupo $clase): JsonResponse|RedirectResponse
    {
        // Comprueba que la clase pertenezca al horario del grupo de la dirección (si no, muestra "no encontrado").
        $this->validarClaseDelGrupo($grupo, $clase);
        $grupo->load('periodo');

        if (! $grupo->permiteEditarHorario()) {
            return $this->periodoCerrado($request, $grupo);
        }

        // Se recuerda al docente anterior: al cambiarlo, las horas de los dos docentes deben actualizarse en pantalla.
        $docenteAnterior = $clase->id_docente;

        try {
            $resultado = $this->guardar($grupo, $request->validated(), $clase);
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos($request, 'actualizar clase del horario', $error);
        }

        // Docentes cuyas horas cambiaron: el anterior y el nuevo.
        $resultado['docentes_afectados'] = [$docenteAnterior, $request->validated()['id_docente']];

        return $this->responder($request, $grupo, $resultado, 'La clase se actualizó.');
    }

    // Vacía una celda: quita la clase del horario del grupo. Aquí no se revisan reglas del horario, solo que el periodo permita cambios.
    public function destroy(Request $request, Grupo $grupo, DetalleHorarioGrupo $clase): JsonResponse|RedirectResponse
    {
        $this->validarClaseDelGrupo($grupo, $clase);
        $grupo->load('periodo');

        if (! $grupo->permiteEditarHorario()) {
            return $this->periodoCerrado($request, $grupo);
        }

        // Se guarda el docente para avisar a la pantalla que sus horas bajaron.
        $idDocente = $clase->id_docente;

        try {
            // Se borra solo la clase del horario. La materia, el docente y el aula no se tocan.
            $clase->delete();
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos($request, 'vaciar celda del horario', $error);
        }

        return $this->responder($request, $grupo, ['errores' => [], 'avisos' => [], 'clase' => null, 'docentes_afectados' => [$idDocente]], 'La celda quedó vacía.');
    }

    // Revisa las reglas y guarda la clase en una sola operación "todo o nada". Antes de revisar, "bloquea" el horario, el docente y el aula
    // para que nadie más los cambie al mismo tiempo: así dos personas que capturan a la vez no provocan choques.
    // Devuelve los errores, los avisos y la clase guardada (vacía si hubo errores).
    private function guardar(Grupo $grupo, array $datos, ?DetalleHorarioGrupo $clase): array
    {
        // Si el grupo tiene aula fija, todas sus clases van en ella (el panel ya no pide aula; si llegara otra, se ignora)
        if ($grupo->tieneAulaFija()) {
            $datos['id_salon'] = $grupo->id_salon;
        }

        return DB::transaction(function () use ($grupo, $datos, $clase) {
            // Primero se crea el horario del grupo si todavía no existe y se bloquea. Los bloqueos siempre se toman en el mismo orden para que no se atoren entre sí.
            DB::table('horario_grupo')->insertOrIgnore(['id_grupo' => $grupo->id]);
            $horario = HorarioGrupo::where('id_grupo', $grupo->id)->lockForUpdate()->firstOrFail();

            // Después se bloquean el docente y el aula (en ese orden), para que nadie más les asigne una clase a la misma hora mientras se revisa.
            Docente::whereKey($datos['id_docente'])->lockForUpdate()->first();
            Salon::whereKey($datos['id_salon'])->lockForUpdate()->first();

            if ($clase) {
                // Si se está editando una clase, se vuelve a leer ya bloqueada. Si otra persona la quitó mientras tanto, ya no se puede cambiar.
                $clase = DetalleHorarioGrupo::whereKey($clase->id)->lockForUpdate()->first();

                if (! $clase) {
                    return ['errores' => ['La clase ya no existe: alguien más la quitó del horario. Recarga la cuadrícula.'], 'avisos' => [], 'clase' => null];
                }

                // Al editar, el día y el bloque son los de la clase (no cambian).
                $datos['dia_semana'] = $clase->dia_semana;
                $datos['bloque'] = $clase->bloque;
            }

            // Se revisan las reglas del horario: los errores (reglas 1 a 7 y 10) impiden guardar y los avisos (8 y 9) no.
            $resultado = $this->validador->validarClase($datos + ['id_grupo' => $grupo->id], $clase?->id);

            // Si hay errores, no se guarda nada y se regresan los errores.
            if (count($resultado['errores']) > 0) {
                return $resultado + ['clase' => null];
            }

            // Datos de la clase que se guardan: docente, materia y aula.
            $campos = [
                'id_docente' => $datos['id_docente'],
                'id_materia' => $datos['id_materia'],
                'id_salon' => $datos['id_salon'],
            ];

            // Si la clase ya existía se actualiza; si es nueva, se crea en su día y su bloque.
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

    // Arma la respuesta. Si la petición viene de la cuadrícula (con fetch), responde en JSON: si hay errores, código 422 con los errores;
    // si todo sale bien, la clase, los avisos, el resumen de horas y las horas de los docentes afectados.
    // Si viene de un formulario normal, regresa a la pantalla con mensajes.
    private function responder(Request $request, Grupo $grupo, array $resultado, string $mensaje, int $codigoExito = 200): JsonResponse|RedirectResponse
    {
        $errores = $resultado['errores'];
        $avisos = $resultado['avisos'];

        if ($request->expectsJson()) {
            if (count($errores) > 0) {
                return response()->json(['message' => 'La clase no se guardó.', 'errores' => $errores, 'avisos' => $avisos], 422);
            }

            $idPeriodo = $grupo->id_periodo;
            // Docentes cuyas horas hay que actualizar en pantalla (sin repetidos ni vacíos).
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

        // Sin JavaScript: si hubo errores, regresa al formulario con ellos.
        if (count($errores) > 0) {
            return back()->withInput()->withErrors(['clase' => $errores]);
        }

        // Los avisos de horas no bloquean: se muestran junto al mensaje de éxito
        return redirect()
            ->route('admin.horarios.edit', $grupo)
            ->with('exito', trim($mensaje . ' ' . implode(' ', array_map(fn ($aviso) => "Aviso: {$aviso}", $avisos))));
    }

    // Comprueba que la clase pertenezca al horario del grupo de la dirección, para no modificar por error la clase de otro grupo.
    // Si no coincide, muestra "no encontrado".
    private function validarClaseDelGrupo(Grupo $grupo, DetalleHorarioGrupo $clase): void
    {
        $pertenece = HorarioGrupo::where('id', $clase->id_horario_grupo)->where('id_grupo', $grupo->id)->exists();

        if (! $pertenece) {
            abort(404);
        }
    }

    // Respuesta cuando el periodo ya terminó: su horario solo se puede consultar.
    private function periodoCerrado(Request $request, Grupo $grupo): JsonResponse|RedirectResponse
    {
        $mensaje = "El periodo {$grupo->periodo->nombre} ya terminó: su horario no se puede modificar.";

        if ($request->expectsJson()) {
            return response()->json(['message' => 'La clase no se guardó.', 'errores' => [$mensaje], 'avisos' => []], 422);
        }

        return redirect()->route('admin.horarios.edit', $grupo)->with('error', $mensaje);
    }

    // Guarda el detalle del error en el registro del sistema (sin datos sensibles) y le muestra a la persona un mensaje general.
    private function falloDeBaseDeDatos(Request $request, string $accion, QueryException $error): JsonResponse|RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MENSAJE_ERROR, 'errores' => [self::MENSAJE_ERROR], 'avisos' => []], 500);
        }

        return back()->with('error', self::MENSAJE_ERROR);
    }
}
