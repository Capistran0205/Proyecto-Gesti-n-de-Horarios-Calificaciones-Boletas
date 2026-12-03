<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSalonRequest;
use App\Http\Requests\UpdateSalonRequest;
use App\Models\Salon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

// Este archivo controla lo que el administrador hace con las aulas: ver la lista, registrar una nueva y modificarla.
/**
 * Gestión de aulas (incluidas las especiales). Solo el Administrador (rol 1).
 * Las aulas no se dan de baja: únicamente se registran y se editan.
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación llegan en $errors.
 */
class SalonController extends Controller
{
    // Mensaje general que se muestra cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Lista de aulas con buscador y filtro por tipo, con 15 por página.
    public function index(Request $request)
    {
        // Lo que la persona escribió en el buscador y el tipo que eligió ("todos" significa sin filtrar).
        $buscar = trim((string) $request->query('buscar'));
        $tipo = (string) $request->query('tipo', 'todos'); // '1' normal, '2' especial, 'todos'

        // Se arma la consulta paso a paso: cada filtro solo se aplica si la persona lo eligió.
        $aulas = Salon::query()
            // Búsqueda por nombre del aula o por edificio.
            ->when($buscar !== '', fn ($consulta) => $consulta->buscar($buscar))
            // Filtro por tipo de aula (normal o especial).
            ->when(in_array($tipo, ['1', '2'], true), fn ($consulta) => $consulta->where('tipo', (int) $tipo))
            // Orden alfabético: primero por edificio y luego por nombre del aula.
            ->orderBy('edificio')
            ->orderBy('descripcion')
            ->paginate(15)
            ->withQueryString();

        // Se envía a la pantalla la lista de aulas y lo necesario para mostrarla.
        return view('admin.aulas.index', [
            'aulas' => $aulas,
            'buscar' => $buscar,
            'tipo' => $tipo,
            'tipos' => Salon::TIPOS,
        ]);
    }

    // Muestra el formulario para registrar un aula nueva, con los tipos de aula para elegir.
    public function create()
    {
        return view('admin.aulas.create', ['tipos' => Salon::TIPOS]);
    }

    // Guarda un aula nueva. Los datos ya vienen revisados por StoreSalonRequest.
    public function store(StoreSalonRequest $request): RedirectResponse
    {
        try {
            $aula = Salon::create($request->validated());
        } catch (QueryException $error) {
            // Si la base de datos rechaza el guardado, se avisa con un mensaje general y se conserva lo que la persona había escrito.
            return $this->falloDeBaseDeDatos('registrar aula', $error)->withInput();
        }

        return redirect()
            ->route('admin.aulas.index')
            ->with('exito', "El aula {$aula->descripcion} del edificio {$aula->edificio} se registró correctamente.");
    }

    // Muestra el formulario para modificar un aula que ya está registrada.
    public function edit(Salon $salon)
    {
        return view('admin.aulas.edit', ['salon' => $salon, 'tipos' => Salon::TIPOS]);
    }

    // Guarda los cambios de un aula. Los datos ya vienen revisados por UpdateSalonRequest.
    public function update(UpdateSalonRequest $request, Salon $salon): RedirectResponse
    {
        try {
            $salon->update($request->validated());
        } catch (QueryException $error) {
            // Si la base de datos rechaza el guardado, se avisa con un mensaje general y se conserva lo que la persona había escrito.
            return $this->falloDeBaseDeDatos('actualizar aula', $error)->withInput();
        }

        return redirect()
            ->route('admin.aulas.index')
            ->with('exito', "El aula {$salon->descripcion} del edificio {$salon->edificio} se actualizó correctamente.");
    }

    // Guarda el detalle del error en el registro del sistema y le muestra a la persona un mensaje general.
    private function falloDeBaseDeDatos(string $accion, QueryException $error): RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        return back()->with('error', self::MENSAJE_ERROR);
    }
}
