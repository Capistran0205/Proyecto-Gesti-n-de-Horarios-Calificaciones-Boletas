<?php

namespace App\Http\Controllers\SuperUsuario;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePeriodoRequest;
use App\Http\Requests\UpdatePeriodoRequest;
use App\Models\PeriodoEscolar;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

// Este archivo controla lo que el SuperUsuario hace con los periodos escolares: ver la lista, registrar uno nuevo y modificarlo.
/**
 * Gestión de periodos escolares semestrales. Solo el SuperUsuario (rol 0).
 * Los periodos no se eliminan ni se dan de baja: únicamente se registran y se editan.
 * Modificar un periodo sí se permite, pero la pantalla de edición siempre muestra una advertencia con lo que depende de él
 * (grupos, clases de horario y calificaciones) y pide confirmar los cambios, porque cambiar su nombre o sus fechas los afecta.
 *
 * Mensajes de la vista: los errores de cada campo llegan en $errors y se muestran dentro de la pantalla; la ventana emergente genérica
 * se usa para session('error') (falla general al guardar) y para session('exito') al modificar un periodo.
 * Al registrar uno nuevo, la pantalla de alta muestra su propia ventana de "Periodo registrado" con session('periodo_registrado').
 */
class PeriodoEscolarController extends Controller
{
    // Mensaje general que se muestra cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'Ocurrió un problema al guardar. Revisa los datos e inténtalo de nuevo.';

    // Lista de periodos, del más reciente al más antiguo, con 15 por página. Cada periodo trae también cuántos grupos tiene (grupos_count).
    public function index()
    {
        $periodos = PeriodoEscolar::withCount('grupos')->orderByDesc('fecha_inicio')->paginate(15);

        return view('superusuario.periodos.index', ['periodos' => $periodos]);
    }

    // Muestra el formulario para registrar un periodo nuevo. Se envía la fecha de hoy y si hay un periodo en curso,
    // para que la pantalla diga cómo quedaría el periodo con las fechas que se vayan escribiendo.
    public function create()
    {
        return view('superusuario.periodos.create', [
            'hoy' => now()->toDateString(),
            'hayVigente' => PeriodoEscolar::enCurso() !== null,
        ]);
    }

    // Guarda un periodo nuevo. Los datos ya vienen revisados por StorePeriodoRequest (formato del nombre, fechas y que no se empalme con otro periodo).
    // Si todo sale bien, se regresa a la misma pantalla de alta (con lo escrito) para mostrar la ventana "Periodo registrado", que lleva al listado.
    public function store(StorePeriodoRequest $request): RedirectResponse
    {
        try {
            $periodo = PeriodoEscolar::create($request->validated());
        } catch (QueryException $error) {
            // Si la base de datos rechaza el guardado, se avisa con un mensaje general y se conserva lo que la persona había escrito.
            return $this->falloDeBaseDeDatos('registrar periodo escolar', $error)->withInput();
        }

        return redirect()
            ->route('superusuario.periodos.create')
            ->withInput()
            ->with('periodo_registrado', [
                'nombre' => $periodo->nombre,
                'rango' => $periodo->rango_texto,
                'estado' => $periodo->estado_texto,
            ]);
    }

    // Muestra el formulario para modificar un periodo que ya está registrado. Junto con el periodo se envían los datos de la advertencia
    // que la pantalla debe mostrar siempre (cuántos grupos, clases de horario y calificaciones dependen de él) y la fecha de hoy,
    // que la pantalla usa para decir cómo quedaría el periodo al confirmar los cambios.
    public function edit(PeriodoEscolar $periodo)
    {
        return view('superusuario.periodos.edit', [
            'periodo' => $periodo,
            'dependencias' => $periodo->dependencias(), // ['grupos' => n, 'clases' => n, 'calificaciones' => n]
            'hoy' => now()->toDateString(),
        ]);
    }

    // Guarda los cambios de un periodo. Los datos ya vienen revisados por UpdatePeriodoRequest.
    public function update(UpdatePeriodoRequest $request, PeriodoEscolar $periodo): RedirectResponse
    {
        try {
            $periodo->update($request->validated());
        } catch (QueryException $error) {
            // Si la base de datos rechaza el guardado, se avisa con un mensaje general y se conserva lo que la persona había escrito.
            return $this->falloDeBaseDeDatos('actualizar periodo escolar', $error)->withInput();
        }

        return redirect()
            ->route('superusuario.periodos.index')
            ->with('exito', "El periodo {$periodo->nombre} se actualizó correctamente.");
    }

    // Guarda el detalle del error en el registro del sistema y le muestra a la persona un mensaje general.
    private function falloDeBaseDeDatos(string $accion, QueryException $error): RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        return back()->with('error', self::MENSAJE_ERROR);
    }
}
