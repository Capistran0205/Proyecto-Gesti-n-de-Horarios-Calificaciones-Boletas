<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReactivarAlumnoRequest;
use App\Http\Requests\StoreAlumnoRequest;
use App\Http\Requests\UpdateAlumnoRequest;
use App\Models\Alumno;
use App\Models\Especialidad;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Este archivo controla todo lo que el administrador hace con los alumnos: ver la lista, registrar, consultar, modificar, dar de baja y reactivar.
/**
 * Gestión de alumnos (HU-04). Solo el Administrador (rol 1).
 * La matrícula va en usuario.usuario y no se edita. La baja es lógica (se conserva el histórico) y saca al
 * alumno de su grupo del periodo vigente; al reactivar, el administrador captura el semestre
 * (y la especialidad si queda en 5.º o 6.º) y el alumno queda sin grupo.
 * Con grupo en el periodo vigente, el semestre y la especialidad no se pueden cambiar.
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación llegan en $errors.
 */
class AlumnoController extends Controller
{
    // Mensaje general que se le muestra a la persona cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Lista de alumnos: aplica la búsqueda y los filtros, y muestra 15 por página.
    public function index(Request $request)
    {
        // Lo que la persona escribió en el buscador y eligió en los filtros ("todos" significa sin filtrar).
        $buscar = trim((string) $request->query('buscar'));
        $semestre = (string) $request->query('semestre', 'todos'); // '1'..'6' o 'todos'
        $grupo = (string) $request->query('grupo', 'todos');       // id de un grupo del periodo vigente o 'todos'
        $estado = (string) $request->query('estado', 'todos');     // '1' activos, '0' bajas o 'todos'

        // Se arma la consulta paso a paso: cada filtro solo se aplica si la persona lo eligió.
        $alumnos = User::alumnos()
            ->with('alumno.especialidad')
            ->when($buscar !== '', function ($consulta) use ($buscar) {
                // Busca por matrícula o por el nombre completo ("Ana López" también funciona)
                $consulta->where(fn ($q) => $q
                    ->where('usuario', 'ilike', "%{$buscar}%")
                    ->orWhereRaw("concat_ws(' ', nombre, apellido_pat, apellido_mat) ilike ?", ["%{$buscar}%"]));
            })
            // Filtro por semestre.
            ->when(in_array($semestre, ['1', '2', '3', '4', '5', '6'], true), fn ($consulta) => $consulta->whereHas('alumno', fn ($q) => $q->where('semestre', (int) $semestre)))
            // Filtro por grupo (de los grupos del periodo en curso).
            ->when(ctype_digit($grupo), fn ($consulta) => $consulta->whereIn('id', fn ($q) => $q->select('id_alumno')->from('detalle_grupo')->where('id_grupo', (int) $grupo)))
            // Filtro por estado: activos o dados de baja.
            ->when(in_array($estado, ['0', '1'], true), fn ($consulta) => $consulta->where('estado', (int) $estado))
            // Orden alfabético: primero por apellido y luego por nombre.
            ->orderBy('apellido_pat')
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        // Se envía a la pantalla la lista de alumnos y todo lo necesario para mostrarla.
        return view('admin.alumnos.index', [
            'alumnos' => $alumnos,
            'buscar' => $buscar,
            'semestre' => $semestre,
            'grupo' => $grupo,
            'estado' => $estado,
            // Grupos del periodo en curso, para el filtro de grupo.
            'grupos' => Alumno::gruposDelPeriodoVigente(),
            // Grupo de cada alumno de esta página (quien no aparece, no tiene grupo).
            'gruposDeAlumnos' => Alumno::gruposVigentesDe($alumnos->pluck('id')->all()),
            'especialidades' => Especialidad::orderBy('descripcion')->get(), // para la ventana de reactivación
            // Si se acaba de registrar un alumno, aquí viene su contraseña temporal para mostrarla una sola vez.
            'contrasenaEntregada' => $this->leerContrasenaEntregada(),
        ]);
    }

    // Muestra el formulario para registrar un alumno nuevo, con una contraseña temporal ya propuesta.
    public function create()
    {
        return view('admin.alumnos.create', [
            'contrasenaTemporal' => User::generarContrasenaTemporal(),
        ] + $this->catalogosParaFormulario());
    }

    // Botón "Generar otra": devuelve una contraseña temporal nueva sin recargar la pantalla.
    public function contrasena(): JsonResponse
    {
        return response()->json(['contrasena' => User::generarContrasenaTemporal()]);
    }

    // Guarda un alumno nuevo con los datos del formulario.
    public function store(StoreAlumnoRequest $request): RedirectResponse
    {
        // Datos ya revisados por StoreAlumnoRequest (si algo estaba mal, el proceso ni llega hasta aquí).
        $datos = $request->validated();

        try {
            // Todo o nada: la cuenta de acceso y los datos del alumno se crean juntos. Si uno falla, no se guarda ninguno.
            $usuario = DB::transaction(function () use ($datos) {
                // 1) Cuenta de acceso: lleva la matrícula y la contraseña temporal. El alumno deberá cambiarla al entrar por primera vez.
                $usuario = User::create([
                    'nombre' => $datos['nombre'],
                    'apellido_pat' => $datos['apellido_pat'],
                    'apellido_mat' => $datos['apellido_mat'] ?? null,
                    'rol' => User::ROL_ALUMNO,
                    'usuario' => $datos['usuario'],
                    'correo_electronico' => $datos['correo_electronico'],
                    'contrasena' => $datos['contrasena'], // el cast 'hashed' la guarda cifrada
                    'estado' => User::ESTADO_ACTIVO,
                    'cambio_contrasena_ini' => true,
                ]);

                // 2) Datos propios del alumno. Usa el mismo número de identificación que su cuenta.
                Alumno::create([
                    'id_alumno' => $usuario->id,
                    'id_especialidad' => $datos['id_especialidad'] ?? null,
                    'curp' => $datos['curp'],
                    'nss' => $datos['nss'] ?? null,
                    'anio_ingreso' => $datos['anio_ingreso'],
                    'semestre' => $datos['semestre'],
                ]);

                return $usuario;
            });
        } catch (QueryException $error) {
            // Si la base de datos rechaza el guardado, se avisa con un mensaje general y se conserva lo escrito (menos la contraseña).
            return $this->falloDeBaseDeDatos('registrar alumno', $error)->withInput($request->except('contrasena'));
        }

        // La contraseña temporal pasa, cifrada, a la siguiente pantalla solo para mostrarla una vez en el mensaje de éxito y poder entregarla al alumno.
        return redirect()
            ->route('admin.alumnos.index')
            ->with('exito', "Alumno {$usuario->nombre_completo} registrado con la matrícula {$usuario->usuario}.")
            ->with('contrasena_entregada', Crypt::encryptString($datos['contrasena']));
    }

    // Consulta de un alumno: muestra sus datos sin poder cambiarlos.
    public function show(User $alumno)
    {
        // Comprueba que la persona buscada sí sea un alumno (si no lo es, se muestra "página no encontrada").
        $this->validarAlumno($alumno);

        // Carga sus datos propios y su especialidad.
        $alumno->load('alumno.especialidad');

        return view('admin.alumnos.show', [
            'alumno' => $alumno,
            // Grupo del periodo en curso (o "Sin grupo").
            'grupoVigente' => $alumno->alumno->grupoVigente(),
        ]);
    }

    // Muestra el formulario para modificar a un alumno que ya está registrado.
    public function edit(User $alumno)
    {
        $this->validarAlumno($alumno);

        // Un alumno dado de baja no se modifica: primero hay que reactivarlo.
        if ($alumno->estado === User::ESTADO_BAJA) {
            return $this->alumnoDeBaja();
        }

        $alumno->load('alumno');

        return view('admin.alumnos.edit', [
            'alumno' => $alumno,
            // Con grupo en el periodo vigente, el semestre y la especialidad no se pueden cambiar
            'grupoVigente' => $alumno->alumno->grupoVigente(),
        ] + $this->catalogosParaFormulario());
    }

    // Guarda los cambios de un alumno. No cambia su matrícula ni su contraseña.
    public function update(UpdateAlumnoRequest $request, User $alumno): RedirectResponse
    {
        $this->validarAlumno($alumno);

        // Un alumno dado de baja no se modifica: primero hay que reactivarlo.
        if ($alumno->estado === User::ESTADO_BAJA) {
            return $this->alumnoDeBaja();
        }

        // Datos ya revisados por UpdateAlumnoRequest.
        $datos = $request->validated();

        try {
            // Se actualizan juntos la cuenta (nombre y correo) y los datos del alumno. Si algo falla, no se guarda nada.
            DB::transaction(function () use ($alumno, $datos) {
                $alumno->update([
                    'nombre' => $datos['nombre'],
                    'apellido_pat' => $datos['apellido_pat'],
                    'apellido_mat' => $datos['apellido_mat'] ?? null,
                    'correo_electronico' => $datos['correo_electronico'],
                ]);

                $alumno->alumno->update([
                    'id_especialidad' => $datos['id_especialidad'] ?? null,
                    'curp' => $datos['curp'],
                    'nss' => $datos['nss'] ?? null,
                    'anio_ingreso' => $datos['anio_ingreso'],
                    'semestre' => $datos['semestre'],
                ]);
            });
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos('actualizar alumno', $error)->withInput();
        }

        return redirect()
            ->route('admin.alumnos.index')
            ->with('exito', "Los datos de {$alumno->nombre_completo} se actualizaron correctamente.");
    }

    // Baja lógica: nunca se borra el registro. Sale del grupo del periodo vigente (libera el cupo);
    // sus periodos anteriores y sus calificaciones se conservan.
    public function baja(User $alumno): RedirectResponse
    {
        $this->validarAlumno($alumno);

        try {
            // En un solo paso: se marca como baja, se cierran sus sesiones abiertas y se le saca de su grupo actual.
            $salioDeGrupo = DB::transaction(function () use ($alumno) {
                $alumno->update(['estado' => User::ESTADO_BAJA]);
                // Cierra las sesiones abiertas para que no siga usando el sistema
                DB::table('sessions')->where('user_id', $alumno->id)->delete();

                // Devuelve verdadero si el alumno estaba en un grupo (sirve para armar el mensaje final).
                return $alumno->alumno->salirDelGrupoVigente() > 0;
            });
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos('dar de baja alumno', $error);
        }

        return redirect()
            ->route('admin.alumnos.index')
            ->with('exito', "El alumno {$alumno->nombre_completo} fue dado de baja" . ($salioDeGrupo ? ' y salió de su grupo.' : '.'));
    }

    // El semestre no se actualiza solo: el administrador lo captura al reactivar
    public function reactivar(ReactivarAlumnoRequest $request, User $alumno): RedirectResponse
    {
        $this->validarAlumno($alumno);

        // Solo se reactivan alumnos que están dados de baja.
        if ($alumno->estado === User::ESTADO_ACTIVO) {
            return redirect()
                ->route('admin.alumnos.index')
                ->with('error', 'El alumno ya está activo. Para cambiar su semestre, modifícalo desde la edición.');
        }

        // Semestre y especialidad ya revisados por ReactivarAlumnoRequest.
        $datos = $request->validated();

        try {
            // Se actualizan juntos el semestre, la especialidad y el estado. Si algo falla, no se guarda nada.
            DB::transaction(function () use ($alumno, $datos) {
                $alumno->alumno->update([
                    'semestre' => $datos['semestre'],
                    'id_especialidad' => $datos['id_especialidad'] ?? null,
                ]);
                $alumno->update(['estado' => User::ESTADO_ACTIVO]);
            });
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos('reactivar alumno', $error);
        }

        return redirect()
            ->route('admin.alumnos.index')
            ->with('exito', "El alumno {$alumno->nombre_completo} fue reactivado en {$alumno->alumno->semestre_texto}.");
    }

    // Comprueba que la persona buscada sea realmente un alumno; si no lo es, se muestra "página no encontrada".
    private function validarAlumno(User $usuario): void
    {
        if ((int) $usuario->rol !== User::ROL_ALUMNO || ! $usuario->alumno) {
            abort(404);
        }
    }

    // Lista para el selector de especialidad del formulario
    private function catalogosParaFormulario(): array
    {
        return ['especialidades' => Especialidad::orderBy('descripcion')->get()];
    }

    // Respuesta que se da cuando alguien intenta modificar a un alumno que está dado de baja.
    private function alumnoDeBaja(): RedirectResponse
    {
        return redirect()
            ->route('admin.alumnos.index')
            ->with('error', 'El alumno está de baja. Reactívalo para poder modificarlo.');
    }

    // Guarda el detalle del error en el registro del sistema (sin datos sensibles) y le muestra a la persona un mensaje general.
    private function falloDeBaseDeDatos(string $accion, QueryException $error): RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        return back()->with('error', self::MENSAJE_ERROR);
    }

    // Recupera la contraseña temporal que se guardó (cifrada) para mostrarla una vez. Si no hay o no se puede leer, devuelve vacío.
    private function leerContrasenaEntregada(): ?string
    {
        $cifrada = session('contrasena_entregada');

        if (! $cifrada) {
            return null;
        }

        try {
            return Crypt::decryptString($cifrada);
        } catch (\Throwable) {
            return null;
        }
    }
}
