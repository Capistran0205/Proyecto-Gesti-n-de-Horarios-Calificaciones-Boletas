<?php

namespace App\Services;

use App\Models\DetalleHorarioGrupo;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\OfertaMateria;
use App\Models\Salon;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reglas del horario de una oferta de CA/FL (Plan 13). Lo usa la captura de clases de la oferta.
 * El docente y la materia salen de la oferta; la clase solo elige celda y aula.
 * Errores (no se guarda): celda de la oferta libre, bloque reservado del semestre (RN-CAFL-17), horas de la materia,
 * docente activo con la materia, disponibilidad, choque de docente y de aula, tiempo completo y, en semestres sin bloque
 * reservado, que ningún grupo del semestre se quede sin opción (RN-CAFL-16). Aviso: horas de la plaza del docente.
 * Las reglas compartidas con el horario de grupo (4, 5, 6, 7 y aviso 9) se reutilizan de ValidadorHorario.
 */
class HorarioOpcionValidator
{
    public function __construct(private ValidadorHorario $validador)
    {
    }

    /**
     * $datos: id_oferta, id_salon, dia_semana, bloque. $idDetalleIgnorar: la clase que se está editando (no choca consigo misma).
     * Devuelve ['errores' => [...], 'avisos' => [...]].
     */
    public function validarClase(array $datos, ?int $idDetalleIgnorar = null): array
    {
        $oferta = OfertaMateria::with(['periodo', 'materia.opcion', 'docente.usuario'])->find($datos['id_oferta'] ?? null);

        if (! $oferta) {
            return ['errores' => ['La oferta no existe.'], 'avisos' => []];
        }

        if (! $oferta->permiteEditarHorario()) {
            return ['errores' => ["El periodo {$oferta->periodo->nombre} ya terminó: el horario de la oferta no se puede modificar."], 'avisos' => []];
        }

        $actual = $idDetalleIgnorar ? DetalleHorarioGrupo::find($idDetalleIgnorar) : null;
        $materia = $oferta->materia;
        $docente = $oferta->docente;
        $salon = Salon::find($datos['id_salon'] ?? null);
        $dia = (int) ($datos['dia_semana'] ?? 0);
        $bloque = (int) ($datos['bloque'] ?? 0);
        $idPeriodo = $oferta->id_periodo;

        $errores = [
            $this->celdaLibre($oferta, $dia, $bloque, $idDetalleIgnorar),
            $this->dentroDelBloqueReservado($oferta, $dia, $bloque),
            $this->horasDeLaMateria($oferta, $idDetalleIgnorar),
            $this->materiaYDocenteVigentes($oferta, $actual),
            $this->validador->docenteDisponible($docente, $dia, $bloque),
            $this->validador->choqueDeDocente($docente, $idPeriodo, $dia, $bloque, $idDetalleIgnorar),
            $this->validador->limiteTiempoCompleto($docente, $materia, $idPeriodo, $idDetalleIgnorar),
            $salon
                ? $this->validador->choqueDeAula($salon, $idPeriodo, $dia, $bloque, $idDetalleIgnorar)
                : 'El aula seleccionada no existe.',
            $this->ningunGrupoSinOpcion($oferta, $dia, $bloque, $idDetalleIgnorar),
        ];

        return [
            'errores' => array_values(array_filter($errores)),
            'avisos' => array_values(array_filter([$this->validador->avisoHorasPlaza($docente, $idPeriodo, $idDetalleIgnorar)])),
        ];
    }

    // La oferta no puede tener dos clases en la misma celda (la base de datos también lo exige)
    private function celdaLibre(OfertaMateria $oferta, int $dia, int $bloque, ?int $idIgnorar): ?string
    {
        $ocupada = DetalleHorarioGrupo::deLaOferta($oferta->id)
            ->enDiaBloque($dia, $bloque)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar))
            ->exists();

        return $ocupada ? 'Esa celda de la oferta ya tiene una clase asignada.' : null;
    }

    // RN-CAFL-17: si el semestre tiene bloque reservado, las clases de la oferta solo van ahí
    private function dentroDelBloqueReservado(OfertaMateria $oferta, int $dia, int $bloque): ?string
    {
        $permitidas = $oferta->celdasPermitidas();

        if ($permitidas === null || in_array([$dia, $bloque], $permitidas, true)) {
            return null;
        }

        $celdas = implode('; ', array_map(fn ($celda) => $this->validador->textoDiaBloque(...$celda), $permitidas));

        return "Las opciones de {$oferta->materia->semestre}.º semestre solo se programan en su bloque reservado: {$celdas}.";
    }

    // Las clases de la oferta no rebasan las horas a la semana de la materia (2 en CA, 7 en FL)
    private function horasDeLaMateria(OfertaMateria $oferta, ?int $idIgnorar): ?string
    {
        $tiene = DetalleHorarioGrupo::deLaOferta($oferta->id)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar))
            ->count();

        if ($tiene < $oferta->materia->horas_semana) {
            return null;
        }

        return "La materia {$oferta->materia->nombre} ya tiene sus {$oferta->materia->horas_semana} horas a la semana en la oferta.";
    }

    // La materia sigue activa y el docente sigue activo y con la materia elegida. Al editar una clase ya existente no se vuelve a exigir
    // (igual que en el horario de grupo): así se puede mover una clase aunque después se haya dado de baja algo.
    private function materiaYDocenteVigentes(OfertaMateria $oferta, ?DetalleHorarioGrupo $actual): ?string
    {
        if ($actual) {
            return null;
        }

        if ($oferta->materia->estado !== Materia::ESTADO_ACTIVA) {
            return "La materia {$oferta->materia->nombre} está dada de baja y ya no se le pueden agregar clases.";
        }

        $nombre = $oferta->docente->usuario->nombre_completo;

        if ($oferta->docente->usuario->estado !== User::ESTADO_ACTIVO) {
            return "El docente {$nombre} está dado de baja: cambia el docente de la oferta antes de agregar clases.";
        }

        if (! $oferta->docente->materias()->where('materia.id', $oferta->id_materia)->exists()) {
            return "El docente {$nombre} ya no tiene registrada la materia {$oferta->materia->nombre}: cambia el docente de la oferta.";
        }

        return null;
    }

    /**
     * RN-CAFL-16 (solo en semestres sin bloque reservado): cada grupo del semestre debe conservar al menos una opción del mismo tipo
     * abierta (con clases), con lugares y sin choque con el horario del grupo. Se rechaza la clase si con ella esta oferta choca con el
     * horario de un grupo que no tiene ninguna otra oferta disponible (los grupos con los que no choca no se ven afectados por esta clase).
     */
    private function ningunGrupoSinOpcion(OfertaMateria $oferta, int $dia, int $bloque, ?int $idIgnorar): ?string
    {
        $materia = $oferta->materia;

        if ($oferta->celdasPermitidas() !== null) {
            return null;
        }

        $grupos = Grupo::delPeriodo($oferta->id_periodo)->where('semestre', $materia->semestre)->ordenados()->get();
        if ($grupos->isEmpty()) {
            return null;
        }

        // Ofertas del mismo tipo y semestre en el periodo, con sus inscritos
        $ofertas = OfertaMateria::delPeriodo($oferta->id_periodo)
            ->whereHas('materia', fn (Builder $q) => $q->where('tipo', $materia->tipo)->where('semestre', $materia->semestre))
            ->conInscritos()
            ->get();

        // Celdas de cada oferta ("día-bloque") sin la clase que se está editando, y celdas de cada grupo
        $celdasOferta = DetalleHorarioGrupo::whereIn('id_oferta', $ofertas->pluck('id'))
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar))
            ->get(['id_oferta', 'dia_semana', 'bloque'])
            ->groupBy('id_oferta')
            ->map(fn ($clases) => $clases->map(fn ($c) => "{$c->dia_semana}-{$c->bloque}")->all())
            ->all();

        $celdasGrupo = DetalleHorarioGrupo::query()
            ->join('horario_grupo as h', 'h.id', '=', 'detalle_horario_grupo.id_horario_grupo')
            ->whereIn('h.id_grupo', $grupos->pluck('id'))
            ->get(['h.id_grupo', 'detalle_horario_grupo.dia_semana', 'detalle_horario_grupo.bloque'])
            ->groupBy('id_grupo')
            ->map(fn ($clases) => $clases->map(fn ($c) => "{$c->dia_semana}-{$c->bloque}")->all())
            ->all();

        // Celdas de esta oferta con la clase nueva, y las demás ofertas (las que podrían ser la opción del grupo)
        $celdasEsta = array_merge($celdasOferta[$oferta->id] ?? [], ["{$dia}-{$bloque}"]);
        $otras = $ofertas->reject(fn (OfertaMateria $o) => $o->id === $oferta->id);

        $nuevos = [];
        foreach ($grupos as $grupo) {
            $ocupadas = $celdasGrupo[$grupo->id] ?? [];

            if (array_intersect($celdasEsta, $ocupadas) !== [] && ! $this->tieneOtraOpcion($otras, $celdasOferta, $ocupadas)) {
                $nuevos[] = $grupo->nombre_grupo;
            }
        }

        if ($nuevos === []) {
            return null;
        }

        $siglas = $materia->opcion?->siglas ?? 'CA/FL';

        return 'Con esta clase, ' . (count($nuevos) === 1 ? 'el grupo ' : 'los grupos ') . implode(', ', $nuevos)
            . " se quedaría sin ninguna opción de {$siglas} disponible (todas chocarían con su horario o no tendrían lugares).";
    }

    // ¿Alguna de esas ofertas está abierta (tiene clases), con lugares y sin choque con las celdas ocupadas del grupo?
    private function tieneOtraOpcion(Collection $ofertas, array $celdasOferta, array $ocupadas): bool
    {
        return $ofertas->contains(fn (OfertaMateria $o) => ($celdasOferta[$o->id] ?? []) !== []
            && $o->lugaresDisponibles() > 0
            && array_intersect($celdasOferta[$o->id], $ocupadas) === []);
    }
}
