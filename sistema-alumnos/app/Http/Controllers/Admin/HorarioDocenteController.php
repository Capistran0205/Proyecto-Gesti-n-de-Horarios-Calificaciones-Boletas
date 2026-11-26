<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DetalleHorarioGrupo;
use App\Models\Docente;
use App\Models\PeriodoEscolar;
use App\Models\User;
use App\Services\ValidadorHorario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Horario de un docente visto por el Administrador (HU-07) y apoyo para la captura. Solo rol 1.
 * No se guarda aparte: son las clases del docente en los grupos del periodo vigente (solo se consulta ese periodo).
 */
class HorarioDocenteController extends Controller
{
    public function __construct(private ValidadorHorario $validador)
    {
    }

    // Entrada del menú: el selector de docente sin ningún horario todavía
    public function index()
    {
        return view('admin.horarios.docente', [
            'docente' => null,
            'periodo' => PeriodoEscolar::vigente(),
            'docentes' => $this->listaDeDocentes(),
        ]);
    }

    public function show(User $docente)
    {
        if ((int) $docente->rol !== User::ROL_DOCENTE || ! $docente->docente) {
            abort(404);
        }

        $perfil = $docente->docente;
        $periodo = PeriodoEscolar::vigente();

        $clases = $periodo
            ? $perfil->clases()->delPeriodo($periodo->id)->with(['materia', 'salon', 'horario.grupo'])->get()
            : collect();

        // cuadricula[dia][bloque] = clase; noDisponible[dia][bloque] = true fuera de la disponibilidad del docente
        $cuadricula = [];
        foreach ($clases as $clase) {
            $cuadricula[$clase->dia_semana][$clase->bloque] = [
                'id' => $clase->id,
                'id_materia' => $clase->id_materia,
                'materia_clave' => $clase->materia->clave,
                'materia_nombre' => $clase->materia->nombre,
                'grupo' => $clase->horario->grupo->nombre_grupo,
                'salon_edificio' => $clase->salon->edificio,
                'salon_descripcion' => $clase->salon->descripcion,
            ];
        }

        $noDisponible = [];
        foreach (array_keys(config('horario.dias')) as $dia) {
            foreach (array_keys(config('horario.bloques')) as $bloque) {
                $noDisponible[$dia][$bloque] = ! $perfil->estaDisponible($dia, $bloque);
            }
        }

        // Materias que imparte: grupos y horas totales de cada una
        $materias = $clases->groupBy('id_materia')->map(fn ($filas) => [
            'clave' => $filas->first()->materia->clave,
            'nombre' => $filas->first()->materia->nombre,
            'grupos' => $filas->map(fn ($clase) => $clase->horario->grupo->nombre_grupo)->unique()->sort()->values()->all(),
            'horas' => $filas->count(),
        ])->sortBy('clave')->values()->all();

        return view('admin.horarios.docente', [
            'docente' => $docente,
            'perfil' => $perfil,
            'periodo' => $periodo,
            'cuadricula' => $cuadricula,
            'noDisponible' => $noDisponible,
            'materias' => $materias,
            'horasAsignadas' => $clases->count(),
            'horasPlaza' => $perfil->horas_plaza,
            // Selector de docente
            'docentes' => $this->listaDeDocentes(),
        ]);
    }

    private function listaDeDocentes()
    {
        return User::docentes()->orderBy('apellido_pat')->orderBy('apellido_mat')->orderBy('nombre')->get(['id', 'nombre', 'apellido_pat', 'apellido_mat', 'usuario', 'estado']);
    }

    /**
     * Apoyo de la captura: docentes activos que pueden dar la materia, cada uno con su estado en ese día y bloque:
     * 'disponible', 'ocupado' (ya tiene clase en otro grupo; viene en 'grupo_ocupado') o 'no_disponible'
     * (fuera de su disponibilidad). Los disponibles van primero. Se listan todos para que quien captura vea por qué
     * no conviene alguien; el guardado vuelve a validar. GET ?materia=&dia=&bloque=&periodo=[&ignorar=id_clase]
     * ("ignorar" es la clase que se está editando, para que no choque consigo misma).
     */
    public function disponibles(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'materia' => ['required', 'integer', 'exists:materia,id'],
            'dia' => ['required', 'integer', 'between:1,5'],
            'bloque' => ['required', 'integer', 'between:1,7'],
            'periodo' => ['required', 'integer', 'exists:periodo_escolar,id'],
            'ignorar' => ['nullable', 'integer'],
        ]);

        // Quién ya tiene clase en ese día y bloque del periodo, y en qué grupo
        $ocupados = DetalleHorarioGrupo::delPeriodo($datos['periodo'])
            ->enDiaBloque($datos['dia'], $datos['bloque'])
            ->when($datos['ignorar'] ?? null, fn ($consulta, $id) => $consulta->where('id', '!=', $id))
            ->with('horario.grupo')
            ->get()
            ->keyBy('id_docente');

        $docentes = Docente::with('usuario')
            ->whereHas('materias', fn ($q) => $q->where('materia.id', $datos['materia']))
            ->whereHas('usuario', fn ($q) => $q->activos())
            ->get();

        $horas = DetalleHorarioGrupo::delPeriodo($datos['periodo'])
            ->whereIn('id_docente', $docentes->pluck('id_docente'))
            ->groupBy('id_docente')
            ->selectRaw('id_docente, count(*) as total')
            ->pluck('total', 'id_docente');

        $orden = ['disponible' => 0, 'ocupado' => 1, 'no_disponible' => 2];

        return response()->json([
            'docentes' => $docentes
                ->map(function (Docente $docente) use ($ocupados, $horas, $datos) {
                    $choque = $ocupados->get($docente->id_docente);

                    return [
                        'id' => $docente->id_docente,
                        'nombre' => $docente->usuario->nombre_completo,
                        'estado' => $choque ? 'ocupado' : ($docente->estaDisponible($datos['dia'], $datos['bloque']) ? 'disponible' : 'no_disponible'),
                        'grupo_ocupado' => $choque?->horario->grupo->nombre_grupo,
                        'horas_asignadas' => (int) ($horas[$docente->id_docente] ?? 0),
                        'horas_plaza' => $docente->horas_plaza,
                    ];
                })
                ->sortBy([fn ($a, $b) => $orden[$a['estado']] <=> $orden[$b['estado']], fn ($a, $b) => strcmp($a['nombre'], $b['nombre'])])
                ->values()
                ->all(),
        ]);
    }
}
