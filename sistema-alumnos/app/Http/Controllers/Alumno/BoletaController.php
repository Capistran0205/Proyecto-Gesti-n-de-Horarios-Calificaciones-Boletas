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
 * Boleta final de semestre en PDF (HU-14). Solo para el Alumno (rol 3) y solo la suya: su número sale de la sesión, nunca de la dirección de la página.
 * Es la boleta del grupo del periodo en curso. El PDF solo se genera cuando todas las materias del grupo tienen los tres parciales capturados;
 * si falta alguno, se avisa cuáles faltan y no se genera.
 *
 * Los avisos llegan a la ventana emergente de la vista como session('error').
 */
class BoletaController extends Controller
{
    // Mensaje general que se muestra si falla la creación del PDF (sin detalles técnicos).
    private const MENSAJE_ERROR = 'No se pudo generar tu boleta. Inténtalo de nuevo; si el problema continúa, avisa al responsable del sistema.';

    // Es el mismo servicio que usa "Mis calificaciones", para que las dos pantallas muestren lo mismo.
    public function __construct(private CalificacionesDelAlumno $calificaciones)
    {
    }

    // Vista previa de la boleta en pantalla, con el botón "Descargar PDF"; o, si todavía falta alguna calificación,
    // el aviso con las materias pendientes.
    public function index()
    {
        // Alumno, periodo, grupo y datos de la boleta (los arma el método cargar, más abajo).
        $contexto = $this->cargar();

        return view('alumno.boleta.index', [
            'alumno' => $contexto['usuario'],
            'periodo' => $contexto['periodo'],
            'grupo' => $contexto['grupo'],
            // Datos de la boleta (vacíos si no hay periodo o grupo; si no, ver CalificacionesDelAlumno::boleta()).
            'datos' => $contexto['datos'],
        ]);
    }

    // Descarga la boleta en PDF. Antes revisa que exista y que esté completa; si no, regresa a la vista previa con un aviso.
    public function descargar(): Response|RedirectResponse
    {
        $contexto = $this->cargar();
        $datos = $contexto['datos'];

        // Sin periodo o sin grupo no hay boleta.
        if ($datos === null) {
            return redirect()->route('alumno.boleta.index')
                ->with('error', $contexto['periodo'] ? 'Aún no tienes grupo asignado.' : 'No hay un periodo escolar registrado.');
        }

        // Si no tiene registrada su CA o su FL (RN-CAFL-12), no se genera y el aviso dice qué falta.
        if ($datos['mensaje_requisitos'] !== null) {
            return redirect()->route('alumno.boleta.index')->with('error', $datos['mensaje_requisitos']);
        }

        // Si falta alguna calificación, no se genera.
        if (! $datos['disponible']) {
            return redirect()->route('alumno.boleta.index')
                ->with('error', 'Tu boleta todavía no se puede generar. Faltan calificaciones en algunas materias.');
        }

        // Se genera el PDF; si algo falla, se guarda el detalle y se avisa con un mensaje general.
        try {
            // Nombre del archivo: boleta_matrícula_periodo.pdf.
            $archivo = 'boleta_' . Str::slug($datos['matricula']) . '_' . Str::slug($contexto['periodo']->nombre) . '.pdf';

            // El PDF se arma con la plantilla alumno/boleta/pdf (tamaño A4) y se descarga.
            return Pdf::loadView('alumno.boleta.pdf', ['datos' => $datos])
                ->setPaper('a4')
                ->download($archivo);
        } catch (Throwable $error) {
            // El detalle técnico se guarda en el registro del sistema (log); el alumno solo ve el mensaje general.
            Log::error('Error al generar la boleta en PDF', [
                'alumno' => $contexto['perfil']->id_alumno,
                'periodo' => $contexto['periodo']->id,
                'detalle' => $error->getMessage(),
            ]);

            return redirect()->route('alumno.boleta.index')->with('error', self::MENSAJE_ERROR);
        }
    }

    // Reúne lo que necesitan las dos pantallas: el alumno de la sesión, el periodo y el grupo en curso,
    // y los datos de la boleta (vacíos si no hay periodo o grupo).
    private function cargar(): array
    {
        $usuario = auth()->user();
        $perfil = $usuario->alumno;

        // Si la cuenta no es de un alumno, se niega el acceso (error 403).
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
