<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateDisponibilidadRequest;
use App\Models\PeriodoEscolar;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * "Mi disponibilidad": el docente registra o modifica su propia disponibilidad semanal. Solo rol 2.
 * Su id sale de la sesión, nunca de la URL. Usa las mismas reglas y el mismo formato que la captura del administrador
 * (UpdateDisponibilidadRequest): un rango "Desde-Hasta" por día que se guarda como bloques de clase (1-7) en docente.disponibilidad.
 * Igual que al administrador, no se puede modificar mientras tenga clases en el horario del periodo vigente.
 *
 * Mensajes para la ventana emergente genérica de la vista: session('exito') y session('error'); los errores de validación llegan en $errors.
 */
class DisponibilidadController extends Controller
{
    // Mensaje genérico para la ventana emergente
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo.';

    private const MENSAJE_BLOQUEO = 'No puedes modificar tu disponibilidad mientras tengas clases en el horario del periodo vigente. Pide el cambio al administrador.';

    // Pantalla: la disponibilidad actual (o vacía si aún no la ha definido) y si está bloqueada por tener clases
    public function edit()
    {
        $usuario = auth()->user();
        $perfil = $usuario->docente;

        // Si la cuenta no es de un docente (no tiene datos de docente), no se permite entrar.
        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        return view('docente.disponibilidad.edit', [
            'docente' => $usuario,
            'perfil' => $perfil,
            'rangos' => $perfil->rangosPorDia(), // [día => ['activo', 'desde', 'hasta']]
            'bloqueado' => $this->tieneClases($perfil),
            'periodo' => PeriodoEscolar::vigente(),
        ]);
    }

    // Guarda la disponibilidad: reemplaza todo el JSON. El Request ya revisó las horas y convierte los rangos a bloques
    public function update(UpdateDisponibilidadRequest $request): RedirectResponse
    {
        $perfil = auth()->user()->docente;

        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        if ($this->tieneClases($perfil)) {
            return back()->with('error', self::MENSAJE_BLOQUEO);
        }

        try {
            $perfil->update(['disponibilidad' => $request->disponibilidadNormalizada()]);
        } catch (QueryException $error) {
            Log::error('Error al guardar la disponibilidad del docente (autoservicio)', ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

            return back()->withInput()->with('error', self::MENSAJE_ERROR);
        }

        return redirect()
            ->route('docente.disponibilidad.edit')
            ->with('exito', 'Tu disponibilidad se guardó correctamente: ' . $perfil->resumenDisponibilidad() . '.');
    }

    // ¿Tiene clases en el horario del periodo vigente? Sin periodo vigente no hay clases que revisar
    private function tieneClases($perfil): bool
    {
        return $perfil->tieneClasesEnPeriodo(PeriodoEscolar::vigente()?->id);
    }
}
