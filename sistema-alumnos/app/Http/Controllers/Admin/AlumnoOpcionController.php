<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateAlumnoOpcionRequest;
use App\Models\Materia;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\PeriodoEscolar;
use App\Models\User;
use App\Services\CorreccionOpcionAlumnoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Registro y corrección de la CA y la FL de un alumno (Plan 13, RN-CAFL-10). Solo el Administrador (rol 1).
 * Se puede registrar, cambiar o quitar la opción mientras el alumno no tenga calificaciones en ella.
 * La CA se puede registrar desde 1.º y la FL desde 3.º. Si se guardan las dos a la vez, o se guardan las dos o ninguna.
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación llegan en $errors.
 */
class AlumnoOpcionController extends Controller
{
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Campo del formulario de cada tipo de opción
    private const CAMPOS = [
        OpcionCaFl::TIPO_CA => 'id_opcion_ca',
        OpcionCaFl::TIPO_FL => 'id_opcion_fl',
    ];

    public function __construct(private CorreccionOpcionAlumnoService $servicio)
    {
    }

    // Pantalla con la CA y la FL del alumno: cada una editable o, si ya tiene calificaciones en ella, bloqueada
    public function edit(User $alumno)
    {
        $this->validarAlumno($alumno);

        if ($alumno->estado === User::ESTADO_BAJA) {
            return $this->alumnoDeBaja();
        }

        $alumno->load('alumno');
        $perfil = $alumno->alumno;
        $periodo = PeriodoEscolar::vigente();
        $secciones = [];

        foreach (self::CAMPOS as $tipo => $campo) {
            $actual = $perfil->opcionDeTipo($tipo);
            // Materia de la opción actual en el semestre del alumno y su oferta en el periodo vigente (pueden no existir)
            $materia = $actual ? Materia::where('id_opcion', $actual->id)->where('semestre', $perfil->semestre)->first() : null;
            $oferta = ($materia && $periodo)
                ? OfertaMateria::delPeriodo($periodo->id)->where('id_materia', $materia->id)->with('docente.usuario')->first()
                : null;

            $secciones[$tipo] = [
                'tipo' => $tipo,
                'campo' => $campo,
                'siglas' => OpcionCaFl::SIGLAS[$tipo],
                'titulo' => OpcionCaFl::TIPOS[$tipo],
                'aplica' => $perfil->puedeTenerOpcion($tipo),
                'desde' => OpcionCaFl::SEMESTRES[$tipo][0],
                'actual' => $actual,
                'bloqueada' => $actual !== null && $perfil->tieneCalificacionesEnOpcion($tipo),
                'materia' => $materia,
                'oferta' => $oferta,
                'opciones' => OpcionCaFl::delTipo($tipo)->get(),
            ];
        }

        return view('admin.alumnos.opcion', [
            'alumno' => $alumno,
            'perfil' => $perfil,
            'grupoVigente' => $perfil->grupoVigente(),
            'periodo' => $periodo,
            'secciones' => $secciones,
        ]);
    }

    // Guarda la CA y/o la FL que llegaron en el formulario. Un campo que no llega (bloqueado) no se toca; uno vacío quita la opción.
    public function update(UpdateAlumnoOpcionRequest $request, User $alumno): RedirectResponse
    {
        $this->validarAlumno($alumno);

        if ($alumno->estado === User::ESTADO_BAJA) {
            return $this->alumnoDeBaja();
        }

        $datos = $request->validated();
        $perfil = $alumno->alumno;
        $mensajes = [];
        $avisos = [];

        DB::beginTransaction();

        try {
            foreach (self::CAMPOS as $tipo => $campo) {
                if (! $request->has($campo)) {
                    continue;
                }

                $idOpcion = $datos[$campo] ?? null;
                $resultado = $this->servicio->cambiar($perfil, $tipo, $idOpcion !== null ? (int) $idOpcion : null);

                if ($resultado['codigo'] === CorreccionOpcionAlumnoService::CODIGO_SIN_CAMBIO) {
                    continue;
                }

                if (! $resultado['ok']) {
                    // Si una de las dos falla, no se guarda ninguna
                    DB::rollBack();

                    return back()->withInput()->with('error', 'No se guardó nada. ' . OpcionCaFl::SIGLAS[$tipo] . ': ' . $resultado['mensaje']);
                }

                $mensajes[] = $resultado['mensaje'];
                $avisos = array_merge($avisos, $resultado['avisos']);
            }

            DB::commit();
        } catch (QueryException $error) {
            DB::rollBack();
            Log::error('Error al corregir la opción de CA/FL del alumno', ['detalle' => $error->errorInfo[2] ?? $error->getCode()]);

            return back()->withInput()->with('error', self::MENSAJE_ERROR);
        }

        $texto = $mensajes === []
            ? "No hubo cambios en la opción de {$alumno->nombre_completo}."
            : trim(implode(' ', $mensajes) . ' ' . implode(' ', array_map(fn ($aviso) => "Aviso: {$aviso}", $avisos)));

        return redirect()->route('admin.alumnos.index')->with('exito', $texto);
    }

    // Comprueba que la persona buscada sea realmente un alumno; si no lo es, se muestra "página no encontrada".
    private function validarAlumno(User $usuario): void
    {
        if ((int) $usuario->rol !== User::ROL_ALUMNO || ! $usuario->alumno) {
            abort(404);
        }
    }

    // Respuesta que se da cuando alguien intenta modificar a un alumno que está dado de baja.
    private function alumnoDeBaja(): RedirectResponse
    {
        return redirect()
            ->route('admin.alumnos.index')
            ->with('error', 'El alumno está de baja. Reactívalo para poder modificar su opción.');
    }
}
