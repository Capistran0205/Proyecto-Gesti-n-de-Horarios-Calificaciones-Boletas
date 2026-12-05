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

// Este archivo muestra al administrador el horario de un docente (solo consulta) y ayuda a la captura,
// diciéndole qué docentes pueden dar una materia a cierta hora.
/**
 * Horario de un docente visto por el Administrador (HU-07) y apoyo para la captura. Solo rol 1.
 * No se guarda aparte: son las clases del docente en los grupos del periodo vigente (solo se consulta ese periodo).
 */
class HorarioDocenteController extends Controller
{
    // Se recibe el servicio ValidadorHorario: lo usa la lista de docentes de la captura para saber quién ya da una materia en un grupo.
    public function __construct(private ValidadorHorario $validador)
    {
    }

    // Pantalla inicial: solo el selector de docente, sin ningún horario todavía.
    public function index()
    {
        return view('admin.horarios.docente', [
            'docente' => null,
            'periodo' => PeriodoEscolar::vigente(),
            'docentes' => $this->listaDeDocentes(),
        ]);
    }

    // Muestra el horario de un docente en el periodo vigente: sus clases por día y hora, las horas fuera de su disponibilidad,
    // sus materias y cuántas horas lleva de las que tiene en su plaza.
    public function show(User $docente)
    {
        // Comprueba que la persona sea realmente un docente (si no, muestra "no encontrado").
        if ((int) $docente->rol !== User::ROL_DOCENTE || ! $docente->docente) {
            abort(404);
        }

        $perfil = $docente->docente;
        $periodo = PeriodoEscolar::vigente();

        // Las clases del docente se leen de una vista de la base de datos (vw_horario_docente) que ya trae la materia, el grupo y el aula.
        $clases = $periodo ? $perfil->clasesDelPeriodo($periodo->id) : collect();
        $cuadricula = DetalleHorarioGrupo::cuadriculaDe($clases);

        // Para cada día y bloque, marca si el docente NO está disponible (esas celdas se pintan rayadas).
        $noDisponible = [];
        foreach (array_keys(config('horario.dias')) as $dia) {
            foreach (array_keys(config('horario.bloques')) as $bloque) {
                $noDisponible[$dia][$bloque] = ! $perfil->estaDisponible($dia, $bloque);
            }
        }

        // Materias que imparte: clave, nombre, grupos y horas.
        $materias = $periodo ? $perfil->horasPorMateria($periodo->id) : [];

        return view('admin.horarios.docente', [
            'docente' => $docente,
            'perfil' => $perfil,
            'periodo' => $periodo,
            'cuadricula' => $cuadricula,
            'noDisponible' => $noDisponible,
            'materias' => $materias,
            // Cada clase vale 1 hora, así que las horas asignadas son el número de clases.
            'horasAsignadas' => $clases->count(),
            'horasPlaza' => $perfil->horas_plaza,
            // Lista de docentes para el selector de la pantalla.
            'docentes' => $this->listaDeDocentes(),
        ]);
    }

    // Todos los docentes (también los dados de baja), ordenados por apellido, para el selector.
    private function listaDeDocentes()
    {
        return User::docentes()->orderBy('apellido_pat')->orderBy('apellido_mat')->orderBy('nombre')->get(['id', 'nombre', 'apellido_pat', 'apellido_mat', 'usuario', 'estado']);
    }

    // Ayuda para la captura (la pantalla la consulta sin recargar): al elegir una materia, un día y un bloque, devuelve los docentes
    // que pueden darla y su situación: disponible, ocupado en otro grupo o fuera de su disponibilidad. Los disponibles salen primero.
    // Si se indica el grupo y la materia ya la da un docente en él, solo se devuelve a ese docente: en un grupo, cada materia la da una sola persona.
    /**
     * Apoyo de la captura: docentes activos que pueden dar la materia, cada uno con su estado en ese día y bloque:
     * 'disponible', 'ocupado' (ya tiene clase en otro grupo; viene en 'grupo_ocupado') o 'no_disponible'
     * (fuera de su disponibilidad). Los disponibles van primero. Se listan todos para que quien captura vea por qué
     * no conviene alguien; el guardado vuelve a validar. GET ?materia=&dia=&bloque=&periodo=[&grupo=][&ignorar=id_clase]
     * ("ignorar" es la clase que se está editando, para que no choque consigo misma).
     * Con "grupo": si la materia ya tiene docente en ese grupo (regla 10 de ValidadorHorario), la lista trae solo a ese docente
     * y 'docente_asignado' = {id, nombre}; si no, 'docente_asignado' es null.
     */
    public function disponibles(Request $request): JsonResponse
    {
        // Revisa lo que manda la pantalla: materia, día (1 a 5), bloque (1 a 7), periodo, el grupo que se está armando
        // y, al editar, la clase que se está cambiando.
        $datos = $request->validate([
            'materia' => ['required', 'integer', 'exists:materia,id'],
            'dia' => ['required', 'integer', 'between:1,5'],
            'bloque' => ['required', 'integer', 'between:1,7'],
            'periodo' => ['required', 'integer', 'exists:periodo_escolar,id'],
            'grupo' => ['nullable', 'integer', 'exists:grupo,id'],
            'ignorar' => ['nullable', 'integer'],
        ]);

        // Docentes que ya tienen clase a esa hora en el periodo (y en qué grupo). Si se está editando una clase, esa no cuenta, para que no choque consigo misma.
        $ocupados = DetalleHorarioGrupo::delPeriodo($datos['periodo'])
            ->enDiaBloque($datos['dia'], $datos['bloque'])
            ->when($datos['ignorar'] ?? null, fn ($consulta, $id) => $consulta->where('id', '!=', $id))
            ->with(DetalleHorarioGrupo::CON_UBICACION)
            ->get()
            ->keyBy('id_docente');

        // Docentes activos que tienen registrada esta materia entre las que pueden impartir.
        $docentes = Docente::with('usuario')
            ->whereHas('materias', fn ($q) => $q->where('materia.id', $datos['materia']))
            ->whereHas('usuario', fn ($q) => $q->activos())
            ->get();

        // Si se indicó el grupo, se busca quién ya da esta materia en él (sin contar la clase que se está editando).
        // Si ya la da alguien, solo esa persona puede seguir dándola, así que se quitan los demás de la lista.
        $asignados = isset($datos['grupo'])
            ? $this->validador->docentesDeLaMateriaEnGrupo($datos['grupo'], $datos['materia'], $datos['ignorar'] ?? null)
            : collect();

        if ($asignados->isNotEmpty()) {
            $docentes = $docentes->filter(fn (Docente $docente) => $asignados->contains((int) $docente->id_docente))->values();
        }

        // Docente que ya da la materia en el grupo (para que la pantalla explique por qué solo aparece él); null si nadie la da todavía.
        $docenteAsignado = $asignados->isNotEmpty()
            ? ['id' => $asignados->first(), 'nombre' => Docente::with('usuario')->find($asignados->first())?->usuario->nombre_completo]
            : null;

        // Cuántas horas lleva cada uno en el periodo (para mostrar "N de M horas de plaza").
        $horas = DetalleHorarioGrupo::delPeriodo($datos['periodo'])
            ->whereIn('id_docente', $docentes->pluck('id_docente'))
            ->groupBy('id_docente')
            ->selectRaw('id_docente, count(*) as total')
            ->pluck('total', 'id_docente');

        // Orden de la lista: primero los disponibles, luego los ocupados y al final los no disponibles.
        $orden = ['disponible' => 0, 'ocupado' => 1, 'no_disponible' => 2];

        return response()->json([
            'docente_asignado' => $docenteAsignado,
            'docentes' => $docentes
                ->map(function (Docente $docente) use ($ocupados, $horas, $datos) {
                    $choque = $ocupados->get($docente->id_docente);

                    return [
                        'id' => $docente->id_docente,
                        'nombre' => $docente->usuario->nombre_completo,
                        // Estado: ocupado si ya tiene clase a esa hora; si no, disponible o no disponible según su disponibilidad semanal.
                        'estado' => $choque ? 'ocupado' : ($docente->estaDisponible($datos['dia'], $datos['bloque']) ? 'disponible' : 'no_disponible'),
                        // Grupo ("1°A") u oferta de CA/FL ("CA Música") donde ya tiene clase
                        'grupo_ocupado' => $choque?->lugar_corto,
                        'horas_asignadas' => (int) ($horas[$docente->id_docente] ?? 0),
                        'horas_plaza' => $docente->horas_plaza,
                    ];
                })
                // Se ordena por estado y, dentro de cada estado, por nombre.
                ->sortBy([fn ($a, $b) => $orden[$a['estado']] <=> $orden[$b['estado']], fn ($a, $b) => strcmp($a['nombre'], $b['nombre'])])
                ->values()
                ->all(),
        ]);
    }
}
