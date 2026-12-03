<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarCalificacionesRequest;
use App\Models\CalificacionAlumno;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\PeriodoEscolar;
use App\Models\User;
use App\Support\Calificacion;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Captura y edición de calificaciones por parcial (HU-11). Solo para el Docente (rol 2).
 * El docente solo puede capturar en el grupo y la materia que da en el periodo en curso; su número sale de la sesión.
 * Si captura de nuevo, se actualiza la calificación que ya existía (no se duplica). Un campo vacío no cambia nada: nunca se borran calificaciones.
 *
 * Los avisos de éxito y de error llegan a la ventana emergente de la vista como session('exito') y session('error').
 * Los errores de cada calificación llegan en $errors, con la llave "calificaciones.{número del alumno}", para marcarlos en su fila.
 */
class CalificacionController extends Controller
{
    // Mensaje general que se muestra si falla el guardado en la base de datos (sin detalles técnicos).
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Pantalla "Mis grupos y materias": una fila por cada grupo y materia que el docente da en el periodo en curso,
    // con cuántas calificaciones lleva capturadas en cada parcial. Si no hay periodo en curso, la lista queda vacía.
    public function index()
    {
        // Perfil de docente de quien inició sesión.
        $docente = $this->docente();
        // Periodo escolar en curso (puede que no haya ninguno).
        $periodo = PeriodoEscolar::vigente();

        // Se envían a la pantalla: la cuenta del docente (para mostrar su nombre), el periodo y las filas de avance.
        return view('docente.calificaciones.index', [
            'docente' => $docente->usuario,
            'periodo' => $periodo,
            'filas' => $periodo ? $this->avancePorGrupoYMateria($docente, $periodo) : [],
        ]);
    }

    // Pantalla de captura de un parcial de un grupo y una materia: lista a los alumnos inscritos con la calificación que ya tengan en ese parcial.
    // Ojo: aquí "bloque" es el parcial (1, 2 o 3), no la hora del horario.
    public function edit(Grupo $grupo, Materia $materia, int $bloque)
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();

        // Permiso: si el docente no da esa materia en ese grupo, el sistema responde "prohibido" (error 403).
        abort_unless($docente->imparte($grupo->id, $materia->id, $periodo->id), 403, 'No impartes esta materia en este grupo.');

        // Alumnos inscritos en el grupo (ordenados por apellido y nombre) y sus números de identificación.
        $inscritos = $grupo->usuariosInscritos()->get();
        $idsAlumnos = $inscritos->pluck('id')->all();

        // Calificaciones que ya existen de este parcial: una lista donde la llave es el número del alumno y el valor es su calificación.
        $actuales = CalificacionAlumno::where('id_materia', $materia->id)
            ->where('id_periodo', $periodo->id)
            ->where('bloque', $bloque)
            ->whereIn('id_alumno', $idsAlumnos)
            ->pluck('calificacion', 'id_alumno');

        // Lista que usa la pantalla: número de lista, matrícula, nombre y calificación actual de cada alumno.
        $alumnos = $inscritos->values()->map(fn ($usuario, $posicion) => [
            'numero' => $posicion + 1,
            'id' => $usuario->id,
            'matricula' => $usuario->usuario,
            'nombre' => $usuario->nombre_completo,
            // La calificación se muestra con un decimal (por ejemplo 8.1); queda vacía si el alumno todavía no tiene una.
            'valor' => isset($actuales[$usuario->id]) ? Calificacion::formato((float) $actuales[$usuario->id]) : '',
        ])->all();

        // Cuántas calificaciones hay capturadas en cada parcial (para mostrar el avance en las pestañas Bloque 1, 2 y 3).
        $capturadasPorBloque = CalificacionAlumno::where('id_materia', $materia->id)
            ->where('id_periodo', $periodo->id)
            ->whereIn('id_alumno', $idsAlumnos)
            ->groupBy('bloque')
            ->selectRaw('bloque, count(*) as total')
            ->pluck('total', 'bloque');

        // Avance de los tres parciales: calificaciones capturadas y total de alumnos (si un parcial no tiene ninguna, cuenta 0).
        $bloques = [];
        foreach (Calificacion::BLOQUES as $numero) {
            $bloques[$numero] = ['capturadas' => (int) ($capturadasPorBloque[$numero] ?? 0), 'total' => count($alumnos)];
        }

        return view('docente.calificaciones.edit', [
            'grupo' => $grupo,
            'materia' => $materia,
            'periodo' => $periodo,
            'bloque' => $bloque,
            'alumnos' => $alumnos,
            'bloques' => $bloques,
        ]);
    }

    // Guarda las calificaciones capturadas de un parcial. Antes de llegar aquí, GuardarCalificacionesRequest ya revisó el permiso y los datos;
    // aquí solo se arma lo que se guarda.
    public function update(GuardarCalificacionesRequest $request, Grupo $grupo, Materia $materia, int $bloque): RedirectResponse
    {
        $docente = $this->docente();
        $periodo = $this->periodoVigente();

        // Se arma una fila por cada calificación capturada. Los campos vacíos (alumnos sin calificación todavía) se saltan,
        // así que nunca se borra una calificación ya guardada. El valor se guarda tal como lo escribió el docente, con un decimal.
        $filas = [];
        foreach ($request->validated()['calificaciones'] as $idAlumno => $valor) {
            if ($valor === null || $valor === '') {
                continue;
            }

            $filas[] = [
                'id_docente' => $docente->id_docente,
                'id_alumno' => (int) $idAlumno,
                'id_grupo' => $grupo->id,
                'id_materia' => $materia->id,
                'id_periodo' => $periodo->id,
                'bloque' => $bloque,
                'calificacion' => number_format((float) $valor, 1, '.', ''),
            ];
        }

        // Si todo estaba vacío, no hay nada que guardar y se avisa.
        if ($filas === []) {
            return back()->with('error', 'No hay calificaciones por guardar. Captura al menos una.');
        }

        try {
            // Se guardan todas juntas: si una falla, no se guarda ninguna.
            DB::transaction(function () use ($filas) {
                // "Upsert" significa insertar o actualizar: si el alumno ya tiene calificación en esa materia, periodo y parcial, se cambia;
                // si no, se crea. Así nunca se duplican.
                CalificacionAlumno::upsert(
                    $filas,
                    ['id_alumno', 'id_materia', 'id_periodo', 'bloque'], // Datos que identifican una calificación (si ya existe, se actualiza)
                    ['id_docente', 'id_grupo', 'calificacion'] // Datos que se actualizan en la calificación que ya existía
                );
            });
        } catch (QueryException $error) {
            // Si la base de datos falla, el detalle técnico se guarda en el registro del sistema (log) y a la persona solo se le muestra un mensaje general.
            // Se regresa al formulario conservando lo que escribió.
            Log::error('Error al guardar calificaciones', [
                'grupo' => $grupo->id,
                'materia' => $materia->id,
                'bloque' => $bloque,
                'detalle' => $error->errorInfo[2] ?? $error->getCode(),
            ]);

            return back()->withInput()->with('error', self::MENSAJE_ERROR);
        }

        $total = count($filas);

        // Todo salió bien: se vuelve a la misma pantalla de captura con un aviso que dice cuántas calificaciones se guardaron,
        // de qué parcial, de qué materia y de qué grupo.
        return redirect()
            ->route('docente.calificaciones.edit', [$grupo, $materia, $bloque])
            ->with('exito', ($total === 1 ? 'Se guardó 1 calificación' : "Se guardaron {$total} calificaciones")
                . " del bloque {$bloque} de {$materia->clave} en el grupo {$grupo->nombre_grupo}.");
    }

    // Perfil de docente de quien inició sesión. Sale de la sesión y nunca del formulario, para que nadie pueda capturar a nombre de otro.
    // Si la cuenta no es de docente, se niega el acceso (error 403).
    private function docente(): Docente
    {
        $docente = auth()->user()->docente;

        if (! $docente) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        return $docente;
    }

    // Periodo escolar en curso; si no hay ninguno registrado, responde "no encontrado" (error 404).
    private function periodoVigente(): PeriodoEscolar
    {
        return PeriodoEscolar::vigente() ?? abort(404, 'No hay un periodo escolar registrado.');
    }

    /**
     * Arma la lista de "Mis grupos y materias": una fila por cada grupo y materia que el docente da en el periodo,
     * con las calificaciones capturadas de cada parcial sobre los alumnos activos del grupo.
     * Cada fila trae: grupo, materia, número de alumnos y, por parcial, cuántas lleva (capturadas), el total y su estado.
     * Estado: "completo" (todos tienen calificación), "incompleto" (faltan alumnos) o "sin_captura" (ninguna todavía).
     */
    private function avancePorGrupoYMateria(Docente $docente, PeriodoEscolar $periodo): array
    {
        // Clases del docente en el periodo, tomadas de la vista de horario del docente. Se quitan las repetidas
        // (una materia puede darse varios días) para dejar un renglón por grupo y materia.
        $clases = DB::table('vw_horario_docente')
            ->where('id_docente', $docente->id_docente)
            ->where('id_periodo', $periodo->id)
            ->select('id_grupo', 'grupo_nombre', 'id_materia', 'materia_clave', 'materia_nombre')
            ->distinct()
            ->orderBy('grupo_nombre')
            ->orderBy('materia_clave')
            ->get();

        // Sin clases no hay nada que mostrar.
        if ($clases->isEmpty()) {
            return [];
        }

        // Números de los grupos y de las materias que da el docente, para buscar todo en una sola consulta.
        $idsGrupos = $clases->pluck('id_grupo')->unique()->all();
        $idsMaterias = $clases->pluck('id_materia')->unique()->all();

        // Cuántos alumnos activos tiene cada grupo (los dados de baja no cuentan).
        $alumnosPorGrupo = DB::table('detalle_grupo as d')
            ->join('usuario as u', 'u.id', '=', 'd.id_alumno')
            ->whereIn('d.id_grupo', $idsGrupos)
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->groupBy('d.id_grupo')
            ->selectRaw('d.id_grupo, count(*) as total')
            ->pluck('total', 'id_grupo');

        // Cuántas calificaciones hay capturadas por grupo, materia y parcial. Solo cuentan las de alumnos activos que siguen en ese grupo.
        $capturadas = DB::table('calificacion_alumno as c')
            ->join('detalle_grupo as d', fn ($union) => $union->on('d.id_alumno', '=', 'c.id_alumno')->on('d.id_grupo', '=', 'c.id_grupo'))
            ->join('usuario as u', 'u.id', '=', 'c.id_alumno')
            ->where('c.id_periodo', $periodo->id)
            ->whereIn('c.id_grupo', $idsGrupos)
            ->whereIn('c.id_materia', $idsMaterias)
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->groupBy('c.id_grupo', 'c.id_materia', 'c.bloque')
            ->selectRaw('c.id_grupo, c.id_materia, c.bloque, count(*) as total')
            ->get()
            ->mapWithKeys(fn ($fila) => ["{$fila->id_grupo}-{$fila->id_materia}-{$fila->bloque}" => (int) $fila->total]);

        // Se arma una fila por grupo y materia, con el estado de cada uno de los tres parciales.
        return $clases->map(function ($clase) use ($alumnosPorGrupo, $capturadas) {
            // Total de alumnos activos del grupo.
            $total = (int) ($alumnosPorGrupo[$clase->id_grupo] ?? 0);
            // Avance de cada parcial de esta fila.
            $bloques = [];

            foreach (Calificacion::BLOQUES as $bloque) {
                // Calificaciones ya capturadas de este parcial (0 si no hay ninguna).
                $hechas = $capturadas["{$clase->id_grupo}-{$clase->id_materia}-{$bloque}"] ?? 0;

                $bloques[$bloque] = [
                    'capturadas' => $hechas,
                    'total' => $total,
                    // Estado del parcial: sin captura (ninguna), completo (todos los alumnos) o incompleto (faltan algunos).
                    'estado' => match (true) {
                        $hechas === 0 => 'sin_captura',
                        $hechas >= $total => 'completo',
                        default => 'incompleto',
                    },
                ];
            }

            return [
                'id_grupo' => (int) $clase->id_grupo,
                'grupo' => $clase->grupo_nombre,
                'id_materia' => (int) $clase->id_materia,
                'clave' => $clase->materia_clave,
                'materia' => $clase->materia_nombre,
                'alumnos' => $total,
                'bloques' => $bloques,
            ];
        })->all();
    }
}
