<?php

namespace App\Http\Controllers\SuperUsuario;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSalonRequest;
use App\Http\Requests\UpdateSalonRequest;
use App\Models\Salon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

// Este archivo controla lo que el SuperUsuario hace con las aulas: ver la lista, registrar una nueva y modificarla.
/**
 * Gestión de aulas (incluidas las especiales). Solo el SuperUsuario (rol 0).
 * Las aulas no se dan de baja ni se eliminan: únicamente se registran y se editan.
 *
 * Mensajes para las ventanas de la vista:
 *   session('aula_registrada') (ventana "Aula registrada" al dar de alta), session('exito') (al modificar) y session('error');
 *   los errores de validación llegan en $errors y se muestran debajo de cada campo.
 */
class SalonController extends Controller
{
    // Mensaje general que se muestra cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'Ocurrió un problema al guardar. Revisa los datos e inténtalo de nuevo.';

    // Lista de aulas con buscador y filtro por tipo, con 15 por página.
    public function index(Request $request)
    {
        // Lo que la persona escribió en el buscador y el tipo que eligió ("todos" significa sin filtrar).
        $buscar = trim((string) $request->query('buscar'));
        $tipo = (string) $request->query('tipo', 'todos'); // '1' normal, '2' especial, 'todos'

        // Se arma la consulta paso a paso: cada filtro solo se aplica si la persona lo eligió.
        $aulas = Salon::query()
            // Cuántas clases de horario usan cada aula (columna "Uso en horarios").
            ->withCount('clases')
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
        return view('superusuario.aulas.index', [
            'aulas' => $aulas,
            'buscar' => $buscar,
            'tipo' => $tipo,
            'tipos' => Salon::TIPOS_CORTOS,
        ]);
    }

    // Muestra el formulario para registrar un aula nueva, con los edificios y los tipos de aula para elegir.
    public function create()
    {
        return view('superusuario.aulas.create', ['edificios' => Salon::edificios(), 'tipos' => Salon::TIPOS_CORTOS]);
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

        // Se regresa al formulario (ya vacío) con los datos del aula para mostrar la ventana "Aula registrada", que lleva al listado.
        return redirect()
            ->route('superusuario.aulas.create')
            ->with('aula_registrada', [
                'descripcion' => $aula->descripcion,
                'edificio' => $aula->edificio,
                'tipo' => mb_strtolower($aula->tipo_corto),
            ]);
    }

    // Muestra el formulario para modificar un aula ya registrada. Se envía también cuántas clases de horario la usan, para la advertencia y la confirmación.
    public function edit(Salon $salon)
    {
        return view('superusuario.aulas.edit', [
            'salon' => $salon,
            'clases' => $salon->clases()->count(),
            'edificios' => Salon::edificios(),
            'tipos' => Salon::TIPOS_CORTOS,
        ]);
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
            ->route('superusuario.aulas.index')
            ->with('exito', "El aula {$salon->descripcion} del edificio {$salon->edificio} se actualizó correctamente.");
    }

    // Guarda el detalle del error en el registro del sistema y le muestra a la persona un mensaje general.
    private function falloDeBaseDeDatos(string $accion, QueryException $error): RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        return back()->with('error', self::MENSAJE_ERROR);
    }
}
