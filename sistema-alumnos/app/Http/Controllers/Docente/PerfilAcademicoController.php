<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardaMateriasDocenteRequest;
use App\Models\Materia;
use App\Models\PeriodoEscolar;
use App\Services\MateriasDelDocente;
use Illuminate\Http\RedirectResponse;

/**
 * "Mi perfil académico": el docente elige las materias que puede impartir, de cualquier área y sin aprobación. Solo rol 2.
 * Su id sale de la sesión, nunca de la URL. Quitar una materia es una baja lógica y se bloquea si tiene clases de ella
 * en el horario del periodo vigente (la misma regla que aplica al administrador).
 *
 * Mensajes para la ventana emergente genérica de la vista:
 *   session('exito') y session('error'); los errores de validación llegan en $errors.
 * Bloqueo al quitar: session('error_bloqueo') = ['titulo', 'detalle' => [['materia', 'grupos']]] (ventana "No se pudo quitar la materia").
 */
class PerfilAcademicoController extends Controller
{
    // Mensaje genérico para la ventana emergente
    private const MENSAJE_ERROR = 'No se pudo completar la operación. Inténtalo de nuevo.';

    public function __construct(private MateriasDelDocente $materias)
    {
    }

    // Pantalla de selección: catálogo de materias activas, las que ya eligió y las que no puede quitar
    public function index()
    {
        $usuario = auth()->user();
        $perfil = $usuario->docente;

        // Si la cuenta no es de un docente (no tiene datos de docente), no se permite entrar.
        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        $perfil->load('areaDisciplinar');

        return view('docente.perfil.index', [
            'docente' => $usuario,
            'perfil' => $perfil,
            'tipos' => Materia::TIPOS,
            // Periodo vigente: la ventana de bloqueo dice en cuál tiene clases la materia
            'periodo' => PeriodoEscolar::vigente(),
        ] + $this->materias->datos($perfil));
    }

    // Guarda los cambios: agregar / reactivar y quitar (baja lógica). Si algo no se puede quitar, no se guarda nada.
    public function update(GuardaMateriasDocenteRequest $request): RedirectResponse
    {
        $usuario = auth()->user();
        $perfil = $usuario->docente;

        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de docente.');
        }

        $respuesta = $this->materias->guardar($perfil, $request->agregar(), $request->quitar());

        return match ($respuesta['resultado']) {
            // withInput(): la pantalla vuelve con los cambios pendientes tal como estaban, para corregirlos sin empezar de nuevo
            MateriasDelDocente::BLOQUEADO => back()->withInput()->with('error_bloqueo', [
                'titulo' => 'No se pudo quitar la materia',
                'detalle' => $this->materias->textoDeBloqueo($respuesta['bloqueo']),
            ]),
            MateriasDelDocente::ERROR => back()->withInput()->with('error', self::MENSAJE_ERROR),
            MateriasDelDocente::SIN_CAMBIOS => redirect()->route('docente.perfil.index')->with('exito', 'No había cambios que guardar.'),
            default => redirect()->route('docente.perfil.index')->with('exito', $this->mensajeDeExito($perfil)),
        };
    }

    // Texto de la ventana "Materias actualizadas": cuántas materias elegidas tiene ahora
    private function mensajeDeExito($perfil): string
    {
        $total = $this->materias->totalElegidas($perfil);

        if ($total === 0) {
            return 'Ahora no tienes materias elegidas. El administrador no podrá asignarte clases mientras no elijas.';
        }

        return 'Ahora tienes ' . $total . ($total === 1 ? ' materia elegida' : ' materias elegidas') . '. El administrador ya puede asignártelas al armar los horarios.';
    }
}
