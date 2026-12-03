<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreGrupoRequest;
use App\Http\Requests\UpdateGrupoRequest;
use App\Models\Alumno;
use App\Models\Especialidad;
use App\Models\Grupo;
use App\Models\PeriodoEscolar;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

// Este archivo controla lo que el administrador hace con los grupos: ver la lista, registrar uno nuevo, consultar su detalle y modificarlo.
// La asignación de alumnos a un grupo está en GrupoAlumnoController.
/**
 * Gestión de grupos (HU-06). Solo el Administrador (rol 1).
 * Un grupo es periodo + semestre + letra. El administrador siempre lo crea con capacidad 40 y no puede
 * cambiarla (solo el SuperUsuario, en CapacidadGrupoController). Los grupos no se eliminan.
 * Con alumnos inscritos solo se edita la letra; el periodo nunca cambia.
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación llegan en $errors.
 */
class GrupoController extends Controller
{
    // Mensaje general que se muestra cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Lista de grupos de un periodo (por defecto el vigente), con filtro por semestre y 15 grupos por página.
    public function index(Request $request)
    {
        $periodoVigente = PeriodoEscolar::vigente();
        $periodos = PeriodoEscolar::orderByDesc('fecha_inicio')->get();

        // Periodo que se va a mostrar: el que se eligió en pantalla o, si no se eligió ninguno, el vigente.
        $idPeriodo = ctype_digit((string) $request->query('periodo')) ? (int) $request->query('periodo') : $periodoVigente?->id;
        $semestre = (string) $request->query('semestre', 'todos'); // '1'..'6' o 'todos'

        // Grupos del periodo, con cuántos alumnos tiene cada uno, ordenados por semestre y letra. Si no hay ningún periodo, la lista queda vacía.
        $grupos = Grupo::with('especialidad')
            ->withCount('alumnos')
            ->when($idPeriodo !== null, fn ($consulta) => $consulta->delPeriodo($idPeriodo), fn ($consulta) => $consulta->whereRaw('false'))
            ->when(in_array($semestre, ['1', '2', '3', '4', '5', '6'], true), fn ($consulta) => $consulta->where('semestre', (int) $semestre))
            ->ordenados()
            ->paginate(15)
            ->withQueryString();

        return view('admin.grupos.index', [
            'grupos' => $grupos,
            'periodos' => $periodos,
            'periodoVigente' => $periodoVigente,
            'idPeriodo' => $idPeriodo,
            'semestre' => $semestre,
        ]);
    }

    // Formulario para registrar un grupo nuevo. El periodo viene preseleccionado (el que se estaba viendo o el vigente) y la capacidad se muestra fija en 40.
    public function create(Request $request)
    {
        $periodoVigente = PeriodoEscolar::vigente();

        return view('admin.grupos.create', [
            'periodos' => PeriodoEscolar::orderByDesc('fecha_inicio')->get(),
            'periodoVigente' => $periodoVigente,
            'idPeriodoSugerido' => ctype_digit((string) $request->query('periodo')) ? (int) $request->query('periodo') : $periodoVigente?->id,
            'capacidad' => Grupo::CAPACIDAD_INICIAL,
        ] + $this->catalogosParaFormulario());
    }

    // Guarda un grupo nuevo. Los datos ya vienen revisados por StoreGrupoRequest (letra, semestre, especialidad y que el grupo no exista ya en ese periodo).
    public function store(StoreGrupoRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        try {
            // Se crea el grupo. La capacidad siempre es la inicial (40): el administrador no puede elegirla.
            $grupo = Grupo::create([
                'id_periodo' => $datos['id_periodo'],
                'semestre' => $datos['semestre'],
                'letra' => $datos['letra'],
                'id_especialidad' => $datos['id_especialidad'] ?? null,
                'capacidad_max' => Grupo::CAPACIDAD_INICIAL, // el administrador no puede subirla
            ]);
        } catch (QueryException $error) {
            // Si dos personas registran el mismo grupo al mismo tiempo, la base de datos detiene la segunda (código 23505, que significa "dato repetido")
            // y se le avisa que el grupo ya existe en ese periodo.
            if ($error->getCode() === '23505') {
                $periodo = PeriodoEscolar::find($datos['id_periodo']);
                $nombre = Alumno::nombreGrupo((int) $datos['semestre'], $datos['letra']);

                return back()->withInput()->withErrors(['letra' => "El grupo {$nombre} ya está registrado en el periodo {$periodo?->nombre}."]);
            }

            return $this->falloDeBaseDeDatos('registrar grupo', $error)->withInput();
        }

        return redirect()
            ->route('admin.grupos.index', ['periodo' => $grupo->id_periodo])
            ->with('exito', "El grupo {$grupo->nombre_grupo} se registró correctamente.");
    }

    // Detalle de un grupo: sus datos, cuántos alumnos tiene y la lista de inscritos.
    public function show(Grupo $grupo)
    {
        $grupo->load(['periodo', 'especialidad'])->loadCount('alumnos');

        return view('admin.grupos.show', [
            'grupo' => $grupo,
            'alumnos' => $grupo->usuariosInscritos()->get(), // ordenados por apellido; el grupo tiene a lo más su capacidad
            // Indica si todavía se pueden asignar o quitar alumnos (solo si el periodo no ha terminado).
            'permiteAsignar' => $grupo->permiteAsignarAlumnos(),
        ]);
    }

    // Formulario para modificar un grupo ya registrado.
    public function edit(Grupo $grupo)
    {
        $grupo->load(['periodo', 'especialidad'])->loadCount('alumnos');

        return view('admin.grupos.edit', [
            'grupo' => $grupo,
            // Si el grupo tiene alumnos inscritos o clases en su horario, el semestre y la especialidad ya no se pueden cambiar
            // (la pantalla los bloquea y explica por qué).
            'tieneAlumnos' => $grupo->alumnos_count > 0,
            'tieneClases' => $grupo->tieneClases(),
        ] + $this->catalogosParaFormulario());
    }

    // Guarda los cambios de un grupo: la letra y, solo si no tiene alumnos ni clases, el semestre y la especialidad. El periodo nunca cambia.
    // Los datos ya vienen revisados por UpdateGrupoRequest.
    public function update(UpdateGrupoRequest $request, Grupo $grupo): RedirectResponse
    {
        $datos = $request->validated();

        try {
            // La capacidad no se incluye aquí: solo el SuperUsuario puede modificarla (en CapacidadGrupoController).
            $grupo->update([
                'semestre' => $datos['semestre'],
                'letra' => $datos['letra'],
                'id_especialidad' => $datos['id_especialidad'] ?? null,
            ]);
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos('actualizar grupo', $error)->withInput();
        }

        return redirect()
            ->route('admin.grupos.index', ['periodo' => $grupo->id_periodo])
            ->with('exito', "El grupo {$grupo->nombre_grupo} se actualizó correctamente.");
    }

    // Datos para el formulario: las especialidades y las letras (de la A a la Z) entre las que se puede elegir.
    private function catalogosParaFormulario(): array
    {
        return [
            'especialidades' => Especialidad::orderBy('descripcion')->get(),
            'letras' => Grupo::letras(),
        ];
    }

    // Guarda el detalle del error en el registro del sistema (sin datos sensibles) y le muestra a la persona un mensaje general.
    private function falloDeBaseDeDatos(string $accion, QueryException $error): RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        return back()->with('error', self::MENSAJE_ERROR);
    }
}