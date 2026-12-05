<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardaMateriasDocenteRequest;
use App\Models\Materia;
use App\Models\PeriodoEscolar;
use App\Models\User;
use App\Services\MateriasDelDocente;
use Illuminate\Http\RedirectResponse;

/**
 * Materias de un docente, elegidas por el Administrador (rol 1) cuando haga falta; el docente también las elige en su perfil.
 * Es la misma pantalla y la misma regla que "Mi perfil académico": no requiere aprobación del docente, pero tampoco puede
 * quitarse una materia con clases en el horario del periodo vigente (no hay forma de forzarlo).
 * A un docente de baja no se le modifica: primero se reactiva.
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación llegan en $errors.
 * Bloqueo al quitar: session('error_bloqueo') = ['titulo', 'detalle' => [['materia', 'grupos']]] (ventana "No se pudo quitar la materia").
 */
class MateriaDocenteController extends Controller
{
    // Mensaje genérico para la ventana emergente
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo.';

    public function __construct(private MateriasDelDocente $materias)
    {
    }

    // Pantalla de selección de las materias del docente
    public function edit(User $docente)
    {
        $this->validarDocente($docente);

        if ($respuesta = $this->docenteDeBaja($docente)) {
            return $respuesta;
        }

        $docente->load('docente.areaDisciplinar');

        return view('admin.docentes.materias', [
            'docente' => $docente,
            'perfil' => $docente->docente,
            'tipos' => Materia::TIPOS,
            // Periodo vigente: la ventana de bloqueo dice en cuál tiene clases la materia
            'periodo' => PeriodoEscolar::vigente(),
        ] + $this->materias->datos($docente->docente));
    }

    // Guarda los cambios: agregar / reactivar y quitar (baja lógica). Si algo no se puede quitar, no se guarda nada.
    public function update(GuardaMateriasDocenteRequest $request, User $docente): RedirectResponse
    {
        $this->validarDocente($docente);

        if ($respuesta = $this->docenteDeBaja($docente)) {
            return $respuesta;
        }

        $respuesta = $this->materias->guardar($docente->docente, $request->agregar(), $request->quitar());
        $volver = redirect()->route('admin.docentes.materias.edit', $docente);

        return match ($respuesta['resultado']) {
            // withInput(): la pantalla vuelve con los cambios pendientes tal como estaban, para corregirlos sin empezar de nuevo
            MateriasDelDocente::BLOQUEADO => back()->withInput()->with('error_bloqueo', [
                'titulo' => 'No se pudo quitar la materia',
                'detalle' => $this->materias->textoDeBloqueo($respuesta['bloqueo']),
            ]),
            MateriasDelDocente::ERROR => back()->withInput()->with('error', self::MENSAJE_ERROR),
            MateriasDelDocente::SIN_CAMBIOS => $volver->with('exito', 'No había cambios que guardar.'),
            default => $volver->with('exito', $this->mensajeDeExito($docente)),
        };
    }

    // Texto de la ventana "Materias actualizadas": cuántas materias elegidas tiene ahora el docente
    private function mensajeDeExito(User $docente): string
    {
        $total = $this->materias->totalElegidas($docente->docente);

        if ($total === 0) {
            return "{$docente->nombre_completo} ya no tiene materias elegidas. No aparecerá al asignar clases hasta que elija alguna.";
        }

        return "{$docente->nombre_completo} ahora tiene {$total} " . ($total === 1 ? 'materia elegida' : 'materias elegidas') . '. Ya puede asignársele al armar los horarios.';
    }

    // El {docente} de la ruta debe ser un usuario docente con su registro en la tabla hija (si no, 404)
    private function validarDocente(User $usuario): void
    {
        if ((int) $usuario->rol !== User::ROL_DOCENTE || ! $usuario->docente) {
            abort(404);
        }
    }

    // Un docente de baja no se modifica; devuelve la redirección con el motivo, o null si sí se puede
    private function docenteDeBaja(User $docente): ?RedirectResponse
    {
        if ($docente->estado === User::ESTADO_BAJA) {
            return redirect()->route('admin.docentes.index')
                ->with('error', 'El docente está de baja. Reactívalo para poder modificarlo.');
        }

        return null;
    }
}
