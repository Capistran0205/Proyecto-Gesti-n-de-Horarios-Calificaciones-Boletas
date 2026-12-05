<?php

namespace App\Services;

use App\Models\DetalleHorarioGrupo;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\HorarioGrupo;
use App\Models\Materia;
use App\Models\Salon;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

// Arma automáticamente el horario de un grupo de 1.º a 4.º semestre (los de especialidad se arman a mano).
// Acomoda las horas que le faltan a cada materia respetando las mismas reglas que la captura manual:
// celda libre, materia del grupo, docente con la materia, disponibilidad, sin choques de docente ni de aula,
// límite de tiempo completo y un solo docente por materia en el grupo. Además, nunca rebasa las horas de la materia
// ni las horas de la plaza del docente. Lo que no se pueda acomodar se reporta para completarlo a mano.
/**
 * Generación automática del horario de un grupo (Plan 07). Lo usa HorarioGrupoController::generar.
 * Modos: 'completar' (respeta las clases que ya tiene el grupo) y 'rehacer' (las borra y genera todo de nuevo).
 * Método: acomodo voraz con varios intentos en distinto orden (con semilla fija, así el resultado es siempre el mismo);
 * se guarda el intento que más horas acomodó. Cada clase se revisa otra vez con ValidadorHorario antes de guardarse.
 */
class GeneradorHorario
{
    // Solo se generan automáticamente los horarios de 1.º a 4.º semestre
    public const SEMESTRE_MAXIMO_AUTOMATICO = 4;

    // Cuántas veces se intenta acomodar las materias en distinto orden
    public const MAX_INTENTOS = 30;

    public const MODOS = ['completar', 'rehacer'];

    public function __construct(private ValidadorHorario $validador)
    {
    }

    // ¿A este grupo se le puede generar el horario? Solo a los de 1.º a 4.º semestre (sin especialidad).
    public static function aplicaA(Grupo $grupo): bool
    {
        return $grupo->semestre <= self::SEMESTRE_MAXIMO_AUTOMATICO && ! $grupo->id_especialidad;
    }

    /**
     * Genera el horario del grupo y lo guarda. Devuelve ['creadas' => n, 'pendientes' => [{id_materia, clave, nombre, faltan, motivo}]].
     * Todo ocurre en una sola transacción con los mismos bloqueos (y en el mismo orden) que la captura manual:
     * horario del grupo, luego docentes y luego aulas; así no choca con alguien que esté capturando al mismo tiempo.
     * Aula: si el grupo tiene aula fija, todas las clases van en ella (solo choca con clases de grupos anteriores, que llevan aula por clase);
     * si no la tiene, se busca aula libre celda por celda (se prefiere la que el grupo ya usa más).
     */
    public function generar(Grupo $grupo, string $modo): array
    {
        return DB::transaction(function () use ($grupo, $modo) {
            // 1) Horario del grupo: se crea si no existe y se bloquea. En modo "rehacer" se quitan todas sus clases.
            DB::table('horario_grupo')->insertOrIgnore(['id_grupo' => $grupo->id]);
            $horario = HorarioGrupo::where('id_grupo', $grupo->id)->lockForUpdate()->firstOrFail();

            if ($modo === 'rehacer') {
                DetalleHorarioGrupo::where('id_horario_grupo', $horario->id)->delete();
            }

            // 2) Materias del grupo y docentes que pueden darlas (se bloquean los docentes y las aulas normales).
            $materias = Materia::activas()->paraGrupo($grupo->semestre, $grupo->id_especialidad)->orderBy('clave')->get()->keyBy('id');
            $candidatos = $this->candidatosPorMateria($grupo, $materias);
            $idsDocentes = collect($candidatos)->flatten()->unique()->sort()->values()->all();

            $docentes = Docente::with('usuario')->whereIn('id_docente', $idsDocentes)->orderBy('id_docente')->lockForUpdate()->get()->keyBy('id_docente');
            // Si el grupo tiene aula fija, todas sus clases van en ella: es la única aula que se bloquea y se considera.
            // Los grupos anteriores a ese cambio (sin aula fija) siguen buscando aula libre celda por celda entre las normales.
            $aulas = Salon::when(
                $grupo->tieneAulaFija(),
                fn ($consulta) => $consulta->whereKey($grupo->id_salon),
                fn ($consulta) => $consulta->where('tipo', Salon::TIPO_NORMAL)
            )->orderBy('id')->lockForUpdate()->get()
                ->sortBy(fn ($aula) => $aula->edificio . ' ' . $aula->descripcion)
                ->values();

            // 3) Situación actual del periodo: qué celdas, docentes y aulas ya están ocupados.
            $estado = $this->estadoInicial($grupo, $horario);
            // Nombre del aula fija (si la hay), para explicar en los pendientes que es el aula del grupo la que no está libre.
            $estado['aulaFija'] = $grupo->tieneAulaFija() ? $aulas->first()?->etiqueta : null;

            // Horas que le faltan a cada materia (sin rebasar nunca sus horas a la semana).
            $faltan = [];
            foreach ($materias as $materia) {
                $pendiente = $materia->horas_semana - ($estado['clasesPorMateria'][$materia->id] ?? 0);
                if ($pendiente > 0) {
                    $faltan[$materia->id] = $pendiente;
                }
            }

            if ($faltan === []) {
                return ['creadas' => 0, 'pendientes' => []];
            }

            // 4) Se acomoda varias veces en distinto orden y se queda el intento que más horas logró.
            $mejor = $this->mejorAcomodo($estado, $faltan, $materias, $candidatos, $docentes, $aulas);

            // 5) Se guardan las clases, revisando cada una otra vez con las reglas del horario.
            return $this->guardar($grupo, $horario, $mejor, $faltan, $materias);
        });
    }

    // Docentes que pueden dar cada materia en este grupo: si la materia ya tiene docente en el grupo, solo ese (regla 10);
    // si no, todos los docentes activos que la tienen elegida y vigente (docente_materia.estado = 1). Devuelve [id_materia => [id_docente, ...]].
    private function candidatosPorMateria(Grupo $grupo, Collection $materias): array
    {
        $registrados = DB::table('docente_materia as dm')
            ->join('usuario as u', 'u.id', '=', 'dm.id_docente')
            ->where('dm.estado', 1)
            ->whereIn('dm.id_materia', $materias->keys()->all())
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->orderBy('dm.id_docente')
            ->get(['dm.id_materia', 'dm.id_docente'])
            ->groupBy('id_materia');

        $candidatos = [];
        foreach ($materias as $materia) {
            $asignados = $this->validador->docentesDeLaMateriaEnGrupo($grupo->id, $materia->id);
            $activos = ($registrados->get($materia->id) ?? collect())->pluck('id_docente')->map(fn ($id) => (int) $id);

            // Si ya hay docente en el grupo, solo él puede seguir (y solo si sigue activo; si no, la lista queda vacía).
            $candidatos[$materia->id] = $asignados->isNotEmpty()
                ? $asignados->intersect($activos)->values()->all()
                : $activos->values()->all();
        }

        return $candidatos;
    }

    // Ocupación actual del periodo, en arreglos sencillos que se copian en cada intento.
    // Las celdas se identifican con el texto "día-bloque" (por ejemplo "3-5").
    private function estadoInicial(Grupo $grupo, HorarioGrupo $horario): array
    {
        $estado = [
            'grupoOcupado' => [],        // celdas del grupo que ya tienen clase
            'docenteOcupado' => [],      // [id_docente => [celda => true]]
            'aulaOcupada' => [],         // [id_salon => [celda => true]]
            'horasDocente' => [],        // horas que ya tiene cada docente en el periodo
            'materiasDocente' => [],     // [id_docente => [id_materia => true]] materias distintas en el periodo
            'clasesPorMateria' => [],    // horas que ya tiene cada materia en el grupo
            'materiaPorDia' => [],       // [id_materia => [día => horas]] en el grupo (para repartir por días)
            'clasesPorDia' => [],        // [día => horas] del grupo
            'usoAula' => [],             // [id_salon => horas] del grupo (para preferir siempre la misma aula)
            'nuevas' => [],              // clases que este intento propone crear
            'aulaFija' => null,          // nombre del aula fija del grupo (null si el grupo no la tiene)
        ];

        $clases = DetalleHorarioGrupo::delPeriodo($grupo->id_periodo)
            ->get(['id', 'id_horario_grupo', 'id_docente', 'id_materia', 'id_salon', 'dia_semana', 'bloque']);

        foreach ($clases as $clase) {
            $celda = "{$clase->dia_semana}-{$clase->bloque}";
            $estado['docenteOcupado'][$clase->id_docente][$celda] = true;
            $estado['aulaOcupada'][$clase->id_salon][$celda] = true;
            $estado['horasDocente'][$clase->id_docente] = ($estado['horasDocente'][$clase->id_docente] ?? 0) + 1;
            $estado['materiasDocente'][$clase->id_docente][$clase->id_materia] = true;

            if ((int) $clase->id_horario_grupo === (int) $horario->id) {
                $estado['grupoOcupado'][$celda] = true;
                $estado['clasesPorMateria'][$clase->id_materia] = ($estado['clasesPorMateria'][$clase->id_materia] ?? 0) + 1;
                $estado['materiaPorDia'][$clase->id_materia][$clase->dia_semana] = ($estado['materiaPorDia'][$clase->id_materia][$clase->dia_semana] ?? 0) + 1;
                $estado['clasesPorDia'][$clase->dia_semana] = ($estado['clasesPorDia'][$clase->dia_semana] ?? 0) + 1;
                $estado['usoAula'][$clase->id_salon] = ($estado['usoAula'][$clase->id_salon] ?? 0) + 1;
            }
        }

        // El bloque reservado para CA/FL del semestre cuenta como ocupado: el horario del grupo no lo usa (Plan 13, RN-CAFL-17)
        foreach ($grupo->celdasReservadas() as [$dia, $bloque]) {
            $estado['grupoOcupado']["{$dia}-{$bloque}"] = true;
        }

        return $estado;
    }

    // Prueba varios órdenes de materias y devuelve el intento que más horas acomodó: ['estado', 'colocadas', 'motivos'].
    private function mejorAcomodo(array $estado, array $faltan, Collection $materias, array $candidatos, Collection $docentes, Collection $aulas): array
    {
        $totalFaltan = array_sum($faltan);

        // Primer orden: las materias más difíciles primero (menos docentes posibles y más horas por acomodar).
        $ordenBase = array_keys($faltan);
        usort($ordenBase, fn ($a, $b) => [count($candidatos[$a]), -$faltan[$a], $a] <=> [count($candidatos[$b]), -$faltan[$b], $b]);

        $mejor = null;

        for ($intento = 0; $intento < self::MAX_INTENTOS; $intento++) {
            // Los demás intentos revuelven el orden con una semilla fija (el número de intento): el resultado se puede repetir.
            $orden = $intento === 0 ? $ordenBase : (new Randomizer(new Mt19937($intento)))->shuffleArray($ordenBase);

            $prueba = $estado;
            $colocadas = 0;
            $motivos = [];

            foreach ($orden as $idMateria) {
                [$prueba, $horas, $motivo] = $this->acomodarMateria($prueba, $materias[$idMateria], $faltan[$idMateria], $candidatos[$idMateria], $docentes, $aulas);
                $colocadas += $horas;

                if ($motivo !== null) {
                    $motivos[$idMateria] = $motivo;
                }
            }

            if ($mejor === null || $colocadas > $mejor['colocadas']) {
                $mejor = ['estado' => $prueba, 'colocadas' => $colocadas, 'motivos' => $motivos];
            }

            // Si ya se acomodó todo, no hace falta seguir intentando.
            if ($colocadas === $totalFaltan) {
                break;
            }
        }

        return $mejor;
    }

    // Acomoda las horas de una materia con UN solo docente (regla 10): prueba a cada docente posible y se queda con el que más horas coloca.
    // Devuelve [estado actualizado, horas colocadas, motivo si no se completó (o null)].
    private function acomodarMateria(array $estado, Materia $materia, int $faltan, array $idsCandidatos, Collection $docentes, Collection $aulas): array
    {
        if ($idsCandidatos === []) {
            return [$estado, 0, $this->motivoSinCandidatos()];
        }

        // Máximo de horas de la materia por día: 1 (o 2 si la materia tiene más de 5 horas a la semana).
        $maxPorDia = $materia->horas_semana > 5 ? 2 : 1;
        $mejor = null;
        $motivos = [];

        // Se prueba primero al docente con más horas libres en su plaza.
        $ordenados = collect($idsCandidatos)
            ->map(fn ($id) => $docentes[$id])
            ->sortBy(fn (Docente $docente) => [-($docente->horas_plaza - ($estado['horasDocente'][$docente->id_docente] ?? 0)), $docente->id_docente])
            ->values();

        foreach ($ordenados as $docente) {
            $id = $docente->id_docente;
            $nombre = $docente->usuario->nombre_completo;

            // Regla 7: un docente de tiempo completo no puede pasar de 3 materias distintas en el periodo.
            $materiasDelDocente = $estado['materiasDocente'][$id] ?? [];
            if ($docente->esTiempoCompleto() && ! isset($materiasDelDocente[$materia->id])
                && count($materiasDelDocente) >= ValidadorHorario::MAX_MATERIAS_TIEMPO_COMPLETO) {
                $motivos[] = "{$nombre} es de tiempo completo y ya imparte " . ValidadorHorario::MAX_MATERIAS_TIEMPO_COMPLETO . ' materias distintas.';
                continue;
            }

            $prueba = $estado;
            $colocadas = 0;
            $sinPlaza = false;

            while ($colocadas < $faltan) {
                // No se rebasan las horas de la plaza del docente.
                if (($prueba['horasDocente'][$id] ?? 0) >= $docente->horas_plaza) {
                    $sinPlaza = true;
                    break;
                }

                $celda = $this->siguienteCelda($prueba, $docente, $materia, $maxPorDia, $aulas);
                if ($celda === null) {
                    break;
                }

                $prueba = $this->ponerClase($prueba, $materia, $docente, ...$celda);
                $colocadas++;
            }

            if ($colocadas < $faltan) {
                // Con aula fija, lo que debe estar libre es el aula del grupo; sin ella, cualquier aula normal.
                $aula = $estado['aulaFija'] ? "el aula del grupo ({$estado['aulaFija']}) libre" : 'un aula libre';
                $motivos[] = $sinPlaza
                    ? "{$nombre} ya completó las horas de su plaza."
                    : "No hay más horas en que coincidan la disponibilidad de {$nombre}, una celda libre del grupo y {$aula}"
                        . ($maxPorDia === 1 ? ' (se reparte como máximo 1 hora por día).' : " (se reparte como máximo {$maxPorDia} horas por día).");
            }

            if ($mejor === null || $colocadas > $mejor[1]) {
                $mejor = [$prueba, $colocadas];
            }

            if ($colocadas === $faltan) {
                return [$prueba, $colocadas, null];
            }
        }

        // No se completó: se usa al docente que más horas colocó (si colocó alguna) y se explica por qué faltan.
        $motivo = implode(' ', array_unique($motivos));

        return ($mejor && $mejor[1] > 0) ? [$mejor[0], $mejor[1], $motivo] : [$estado, 0, $motivo];
    }

    // Busca la siguiente celda para una clase: primero los días con menos horas de esa materia y menos clases del grupo,
    // y dentro del día el primer bloque posible. Devuelve [día, bloque, id_salon] o null si ya no hay.
    private function siguienteCelda(array $estado, Docente $docente, Materia $materia, int $maxPorDia, Collection $aulas): ?array
    {
        $dias = array_keys(config('horario.dias'));
        usort($dias, fn ($a, $b) => [$estado['materiaPorDia'][$materia->id][$a] ?? 0, $estado['clasesPorDia'][$a] ?? 0, $a]
            <=> [$estado['materiaPorDia'][$materia->id][$b] ?? 0, $estado['clasesPorDia'][$b] ?? 0, $b]);

        foreach ($dias as $dia) {
            if (($estado['materiaPorDia'][$materia->id][$dia] ?? 0) >= $maxPorDia) {
                continue;
            }

            foreach (array_keys(config('horario.bloques')) as $bloque) {
                $celda = "{$dia}-{$bloque}";

                // Celda libre en el grupo, docente disponible (regla 4) y sin otra clase a esa hora (regla 5).
                if (isset($estado['grupoOcupado'][$celda])
                    || ! $docente->estaDisponible($dia, $bloque)
                    || isset($estado['docenteOcupado'][$docente->id_docente][$celda])) {
                    continue;
                }

                // Aula libre a esa hora (regla 6).
                $idSalon = $this->elegirAula($estado, $celda, $aulas);
                if ($idSalon !== null) {
                    return [$dia, $bloque, $idSalon];
                }
            }
        }

        return null;
    }

    // Elige el aula: la que el grupo ya usa más (para que tenga siempre el mismo salón) si está libre; si no, la primera aula normal libre.
    private function elegirAula(array $estado, string $celda, Collection $aulas): ?int
    {
        $usos = $estado['usoAula'];
        arsort($usos);

        foreach (array_keys($usos) as $idSalon) {
            if ($aulas->contains('id', $idSalon) && ! isset($estado['aulaOcupada'][$idSalon][$celda])) {
                return (int) $idSalon;
            }
        }

        foreach ($aulas as $aula) {
            if (! isset($estado['aulaOcupada'][$aula->id][$celda])) {
                return (int) $aula->id;
            }
        }

        return null;
    }

    // Anota en el estado una clase nueva (todavía no se guarda en la base).
    private function ponerClase(array $estado, Materia $materia, Docente $docente, int $dia, int $bloque, int $idSalon): array
    {
        $celda = "{$dia}-{$bloque}";
        $id = $docente->id_docente;

        $estado['grupoOcupado'][$celda] = true;
        $estado['docenteOcupado'][$id][$celda] = true;
        $estado['aulaOcupada'][$idSalon][$celda] = true;
        $estado['horasDocente'][$id] = ($estado['horasDocente'][$id] ?? 0) + 1;
        $estado['materiasDocente'][$id][$materia->id] = true;
        $estado['clasesPorMateria'][$materia->id] = ($estado['clasesPorMateria'][$materia->id] ?? 0) + 1;
        $estado['materiaPorDia'][$materia->id][$dia] = ($estado['materiaPorDia'][$materia->id][$dia] ?? 0) + 1;
        $estado['clasesPorDia'][$dia] = ($estado['clasesPorDia'][$dia] ?? 0) + 1;
        $estado['usoAula'][$idSalon] = ($estado['usoAula'][$idSalon] ?? 0) + 1;
        $estado['nuevas'][] = ['id_materia' => $materia->id, 'id_docente' => $id, 'id_salon' => $idSalon, 'dia_semana' => $dia, 'bloque' => $bloque];

        return $estado;
    }

    // Guarda las clases del mejor intento. Cada una se revisa otra vez con ValidadorHorario; si alguna no pasa, no se guarda
    // y queda como pendiente con el mensaje de la regla. Devuelve ['creadas', 'pendientes'].
    private function guardar(Grupo $grupo, HorarioGrupo $horario, array $mejor, array $faltan, Collection $materias): array
    {
        $creadas = 0;
        $motivos = $mejor['motivos'];

        foreach ($mejor['estado']['nuevas'] as $clase) {
            $resultado = $this->validador->validarClase($clase + ['id_grupo' => $grupo->id]);

            if (count($resultado['errores']) > 0) {
                $motivos[$clase['id_materia']] = $resultado['errores'][0];
                continue;
            }

            DetalleHorarioGrupo::create($clase + ['id_horario_grupo' => $horario->id]);
            $faltan[$clase['id_materia']]--;
            $creadas++;
        }

        // Materias que se quedaron con horas sin acomodar, con el motivo.
        $pendientes = [];
        foreach ($faltan as $idMateria => $horas) {
            if ($horas > 0) {
                $materia = $materias[$idMateria];
                $pendientes[] = [
                    'id_materia' => $materia->id,
                    'clave' => $materia->clave,
                    'nombre' => $materia->nombre,
                    'faltan' => $horas,
                    'motivo' => $motivos[$idMateria] ?? 'No se encontró un lugar que cumpla todas las reglas del horario.',
                ];
            }
        }

        return ['creadas' => $creadas, 'pendientes' => $pendientes];
    }

    // Motivo cuando ningún docente puede dar la materia en el grupo.
    private function motivoSinCandidatos(): string
    {
        return 'Ningún docente activo puede darla en este grupo: nadie la tiene registrada, o el docente que ya la da en el grupo está dado de baja '
            . '(en ese caso, vacía sus clases para asignar a otro).';
    }
}
