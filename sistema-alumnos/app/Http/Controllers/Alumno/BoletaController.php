<?php

namespace App\Http\Controllers\Alumno;

use App\Http\Controllers\Controller;
use App\Models\PeriodoEscolar;
use App\Services\CalificacionesDelAlumno;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Boleta final de semestre en PDF (HU-14). Solo el Alumno (rol 3) y solo la suya: su id sale de la sesión, nunca de la URL.
 * Es la boleta del grupo del periodo vigente. Se genera únicamente cuando todas las materias del grupo tienen
 * los tres bloques capturados; si falta alguna, se informa cuáles y no se genera el PDF.
 *
 * Mensajes para la ventana emergente genérica de la vista: session('error').
 */
class BoletaController extends Controller
{
    private const MENSAJE_ERROR = 'No se pudo generar tu boleta. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    public function __construct(private CalificacionesDelAlumno $calificaciones)
    {
    }

    // Vista previa en HTML con el botón "Descargar PDF", o el aviso de materias incompletas
    public function index()
    {
        $contexto = $this->cargar();

        return view('alumno.boleta.index', [
            'alumno' => $contexto['usuario'],
            'periodo' => $contexto['periodo'],
            'grupo' => $contexto['grupo'],
            // null si no hay periodo o grupo; si no, ver CalificacionesDelAlumno::boleta()
            'datos' => $contexto['datos'],
        ]);
    }

    public function descargar(): Response|RedirectResponse
    {
        $contexto = $this->cargar();
        $datos = $contexto['datos'];

        if ($datos === null) {
            return redirect()->route('alumno.boleta.index')
                ->with('error', $contexto['periodo'] ? 'Aún no tienes grupo asignado.' : 'No hay un periodo escolar registrado.');
        }

        if (! $datos['disponible']) {
            return redirect()->route('alumno.boleta.index')
                ->with('error', 'Tu boleta todavía no se puede generar. Faltan calificaciones en algunas materias.');
        }

        try {
            $archivo = 'boleta_' . Str::slug($datos['matricula']) . '_' . Str::slug($contexto['periodo']->nombre) . '.pdf';

            return Pdf::loadView('alumno.boleta.pdf', ['datos' => $datos])
                ->setPaper('a4')
                ->download($archivo);
        } catch (Throwable $error) {
            Log::error('Error al generar la boleta en PDF', [
                'alumno' => $contexto['perfil']->id_alumno,
                'periodo' => $contexto['periodo']->id,
                'detalle' => $error->getMessage(),
            ]);

            return redirect()->route('alumno.boleta.index')->with('error', self::MENSAJE_ERROR);
        }
    }

    // Alumno de la sesión, periodo y grupo vigentes, y los datos de la boleta (null si no hay periodo o grupo)
    private function cargar(): array
    {
        $usuario = auth()->user();
        $perfil = $usuario->alumno;

        if (! $perfil) {
            abort(403, 'Tu cuenta no tiene un perfil de alumno.');
        }

        $periodo = PeriodoEscolar::vigente();
        $grupo = $periodo ? $perfil->grupoVigenteConDatos() : null;

        return [
            'usuario' => $usuario,
            'perfil' => $perfil,
            'periodo' => $periodo,
            'grupo' => $grupo,
            'datos' => $grupo ? $this->calificaciones->boleta($perfil, $grupo, $periodo) : null,
        ];
    }
}
