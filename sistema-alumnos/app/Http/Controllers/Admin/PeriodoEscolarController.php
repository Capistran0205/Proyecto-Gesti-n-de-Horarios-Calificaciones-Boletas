<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePeriodoRequest;
use App\Http\Requests\UpdatePeriodoRequest;
use App\Models\PeriodoEscolar;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

// Este archivo controla lo que el administrador hace con los periodos escolares: ver la lista, registrar uno nuevo y modificarlo.
/**
 * Gestión de periodos escolares semestrales. Solo el Administrador (rol 1).
 * Los periodos no se eliminan: únicamente se registran y se editan.
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación llegan en $errors.
 */
class PeriodoEscolarController extends Controller
{
    // Mensaje general que se muestra cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Lista de periodos, del más reciente al más antiguo, con 15 por página.
    public function index()
    {
        $periodos = PeriodoEscolar::orderByDesc('fecha_inicio')->paginate(15);

        return view('admin.periodos.index', [
            'periodos' => $periodos,
            'periodoVigente' => PeriodoEscolar::vigente(), // la vista lo marca en el listado
        ]);
    }

    // Muestra el formulario para registrar un periodo nuevo.
    public function create()
    {
        return view('admin.periodos.create');
    }

    // Guarda un periodo nuevo. Los datos ya vienen revisados por StorePeriodoRequest (formato del nombre, fechas y que no se empalme con otro periodo).
    public function store(StorePeriodoRequest $request): RedirectResponse
    {
        try {
            $periodo = PeriodoEscolar::create($request->validated());
        } catch (QueryException $error) {
            // Si la base de datos rechaza el guardado, se avisa con un mensaje general y se conserva lo que la persona había escrito.
            return $this->falloDeBaseDeDatos('registrar periodo escolar', $error)->withInput();
        }

        return redirect()
            ->route('admin.periodos.index')
            ->with('exito', "El periodo {$periodo->nombre} se registró correctamente.");
    }

    // Muestra el formulario para modificar un periodo que ya está registrado.
    public function edit(PeriodoEscolar $periodo)
    {
        return view('admin.periodos.edit', ['periodo' => $periodo]);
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
            ->route('admin.periodos.index')
            ->with('exito', "El periodo {$periodo->nombre} se actualizó correctamente.");
    }

    // Guarda el detalle del error en el registro del sistema y le muestra a la persona un mensaje general.
    private function falloDeBaseDeDatos(string $accion, QueryException $error): RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        return back()->with('error', self::MENSAJE_ERROR);
    }
}
