<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AsignarAlumnosRequest;
use App\Models\Grupo;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

// Este archivo controla cómo el administrador asigna alumnos a un grupo y los quita: muestra los alumnos que se pueden asignar,
// guarda la asignación y quita a un alumno del grupo.
/**
 * Asignación de alumnos a un grupo (HU-06). Solo el Administrador (rol 1).
 * Solo se asignan alumnos activos, del mismo semestre (y especialidad en 5.º y 6.º) y sin grupo en el periodo.
 * Un alumno solo está en un grupo por periodo y nunca se rebasa capacidad_max. Quitar a un alumno borra
 * solo su asignación (fila de detalle_grupo), no al usuario. Solo en el periodo vigente o en uno futuro.
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación (incluidos cupo y elegibilidad,
 *   bajo la clave 'alumnos') llegan en $errors.
 */
class GrupoAlumnoController extends Controller
{
    // Mensaje general que se muestra cuando algo falla al guardar. El detalle del error se guarda aparte, en el registro del sistema.
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Pantalla para asignar alumnos: lista a los alumnos que sí se pueden asignar a este grupo, con un buscador por matrícula o nombre.
    public function create(Request $request, Grupo $grupo)
    {
        $grupo->load(['periodo', 'especialidad'])->loadCount('alumnos');

        // Si el periodo del grupo ya terminó, no se pueden asignar alumnos.
        if (! $grupo->permiteAsignarAlumnos()) {
            return $this->periodoCerrado($grupo);
        }

        $buscar = trim((string) $request->query('buscar'));

        // Solo aparecen alumnos activos, del mismo semestre (y de la misma especialidad en 5.º y 6.º) y que todavía no tengan grupo en este periodo.
        $alumnos = $grupo->alumnosElegibles()
            ->when($buscar !== '', function ($consulta) use ($buscar) {
                // El buscador compara con la matrícula o con el nombre completo (sin importar mayúsculas).
                $consulta->where(fn ($q) => $q
                    ->where('usuario', 'ilike', "%{$buscar}%")
                    ->orWhereRaw("concat_ws(' ', nombre, apellido_pat, apellido_mat) ilike ?", ["%{$buscar}%"]));
            })
            ->get();

        return view('admin.grupos.alumnos.create', [
            'grupo' => $grupo,
            'alumnos' => $alumnos,
            'buscar' => $buscar,
        ]);
    }

    // Guarda la asignación de los alumnos marcados. Es "todo o nada": si algo falla, no se asigna a ningún alumno.
    // Antes de guardar se vuelve a revisar que cada alumno siga siendo elegible y que quepan en el grupo,
    // porque otra persona pudo haber asignado alumnos mientras se capturaba.
    public function store(AsignarAlumnosRequest $request, Grupo $grupo): RedirectResponse
    {
        // Números de identificación de los alumnos marcados en pantalla.
        $idsSolicitados = array_map('intval', $request->validated()['alumnos']);
        sort($idsSolicitados); // se ordenan siempre igual para que dos capturas simultáneas bloqueen en el mismo orden y no se atoren

        // Se carga el periodo para saber si todavía se pueden asignar alumnos.
        $grupo->load('periodo');

        if (! $grupo->permiteAsignarAlumnos()) {
            return $this->periodoCerrado($grupo);
        }

        try {
            // Todo lo siguiente se hace dentro de una transacción: una sola operación "todo o nada".
            DB::transaction(function () use ($grupo, $idsSolicitados) {
                // Se "bloquea" el grupo mientras se revisa: si dos personas asignan alumnos al mismo tiempo, se turnan y la segunda ya ve el cupo ocupado por la primera.
                $bloqueado = Grupo::whereKey($grupo->id)->lockForUpdate()->firstOrFail();

                // También se bloquean los alumnos elegidos, para que el mismo alumno no pueda entrar a dos grupos del periodo al mismo tiempo.
                DB::table('alumno')->whereIn('id_alumno', $idsSolicitados)->orderBy('id_alumno')->lockForUpdate()->get();

                // Se revisa otra vez quiénes de los alumnos marcados siguen siendo elegibles (pudieron darse de baja, cambiar de semestre o entrar a otro grupo).
                $elegibles = $bloqueado->alumnosElegibles()->whereIn('id', $idsSolicitados)->pluck('id')->all();
                $noElegibles = array_values(array_diff($idsSolicitados, $elegibles));

                // Si alguno ya no es elegible, no se asigna a nadie y se avisa con las matrículas afectadas.
                if (count($noElegibles) > 0) {
                    $matriculas = User::whereIn('id', $noElegibles)->orderBy('usuario')->pluck('usuario');

                    throw ValidationException::withMessages([
                        'alumnos' => $matriculas->map(fn ($matricula) => "La matrícula {$matricula} ya no es elegible para este grupo (está de baja, es de otro semestre o especialidad, o ya tiene grupo en el periodo).")->all()
                            ?: ['Alguno de los alumnos seleccionados ya no es elegible para este grupo.'],
                    ]);
                }

                // Se cuentan los alumnos que ya tiene el grupo (con el grupo bloqueado, el número es confiable) y cuántos lugares quedan.
                $inscritos = DB::table('detalle_grupo')->where('id_grupo', $bloqueado->id)->count();
                $lugares = max(0, $bloqueado->capacidad_max - $inscritos);

                // Si hay más alumnos marcados que lugares libres, no se asigna a nadie.
                if (count($idsSolicitados) > $lugares) {
                    throw ValidationException::withMessages([
                        'alumnos' => ["Lugares disponibles ahora: {$lugares}", 'Alumnos seleccionados: ' . count($idsSolicitados)],
                    ]);
                }

                // Si todo está bien, se guarda la asignación de todos los alumnos marcados.
                DB::table('detalle_grupo')->insert(array_map(
                    fn ($idAlumno) => ['id_grupo' => $bloqueado->id, 'id_alumno' => $idAlumno],
                    $idsSolicitados
                ));
            });
        } catch (QueryException $error) {
            // Si la base de datos rechaza el guardado, se avisa con un mensaje general y se conserva la selección.
            return $this->falloDeBaseDeDatos('asignar alumnos a grupo', $error)->withInput();
        }

        // Mensaje de éxito: en singular o plural, según cuántos alumnos se asignaron.
        $total = count($idsSolicitados);

        return redirect()
            ->route('admin.grupos.show', $grupo)
            ->with('exito', $total === 1
                ? "Se asignó 1 alumno al grupo {$grupo->nombre_grupo}."
                : "Se asignaron {$total} alumnos al grupo {$grupo->nombre_grupo}.");
    }

    // Quita a un alumno del grupo. Solo se borra su asignación al grupo: su cuenta y sus datos no se tocan.
    // El número que viene en la dirección es el mismo número de identificación del alumno.
    public function destroy(Grupo $grupo, int $alumno): RedirectResponse
    {
        $grupo->load('periodo');

        if (! $grupo->permiteAsignarAlumnos()) {
            return $this->periodoCerrado($grupo);
        }

        // Se busca al alumno (si el número no es de un alumno, aparece "no encontrado").
        $usuario = User::alumnos()->find($alumno);

        if (! $usuario) {
            abort(404);
        }

        try {
            // Se borra solo la fila que une a este alumno con este grupo; el resultado es cuántas filas se borraron.
            $quitados = DB::table('detalle_grupo')
                ->where('id_grupo', $grupo->id)
                ->where('id_alumno', $usuario->id)
                ->delete();
        } catch (QueryException $error) {
            return $this->falloDeBaseDeDatos('quitar alumno de grupo', $error);
        }

        // Si no se borró nada, es que el alumno ya no estaba en el grupo (por ejemplo, otra persona lo quitó antes).
        if ($quitados === 0) {
            return redirect()
                ->route('admin.grupos.show', $grupo)
                ->with('error', "El alumno {$usuario->nombre_completo} ya no pertenece al grupo {$grupo->nombre_grupo}.");
        }

        return redirect()
            ->route('admin.grupos.show', $grupo)
            ->with('exito', "El alumno {$usuario->nombre_completo} fue quitado del grupo {$grupo->nombre_grupo}. Su cuenta no se modificó.");
    }

    // Respuesta cuando el periodo del grupo ya terminó: ya no se pueden asignar ni quitar alumnos.
    private function periodoCerrado(Grupo $grupo): RedirectResponse
    {
        return redirect()
            ->route('admin.grupos.show', $grupo)
            ->with('error', "El periodo {$grupo->periodo->nombre} ya terminó: no se pueden asignar ni quitar alumnos de este grupo.");
    }

    // Guarda el detalle del error en el registro del sistema (sin datos sensibles) y le muestra a la persona un mensaje general.
    private function falloDeBaseDeDatos(string $accion, QueryException $error): RedirectResponse
    {
        Log::error("Error al {$accion}", ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

        return back()->with('error', self::MENSAJE_ERROR);
    }
}