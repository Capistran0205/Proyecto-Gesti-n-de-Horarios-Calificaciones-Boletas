<?php

namespace App\Services;

use App\Models\DetalleHorarioGrupo;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Salon;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reglas del horario (Plan 07). Lo usan la captura y la edición de clases.
 * Las reglas 1 a 7 son errores (no se guarda); las 8 y 9 son avisos (se guarda y se avisa).
 * Una clase que se está editando se excluye de los conteos y choques con $idDetalleIgnorar.
 */
class ValidadorHorario
{
    // Un docente de tiempo completo imparte como máximo 3 materias distintas en el periodo (RN-HOR-01)
    public const MAX_MATERIAS_TIEMPO_COMPLETO = 3;

    /**
     * $datos: id_grupo, id_materia, id_docente, id_salon, dia_semana, bloque.
     * Devuelve ['errores' => [...], 'avisos' => [...]] con mensajes en español, en el orden de las reglas.
     */
    public function validarClase(array $datos, ?int $idDetalleIgnorar = null): array
    {
        $grupo = Grupo::with('periodo')->find($datos['id_grupo'] ?? null);

        if (! $grupo) {
            return ['errores' => ['El grupo no existe.'], 'avisos' => []];
        }

        // Al editar, lo que no cambia (materia o docente ya dados de baja) no se vuelve a exigir activo
        $actual = $idDetalleIgnorar ? DetalleHorarioGrupo::find($idDetalleIgnorar) : null;
        $materia = Materia::find($datos['id_materia'] ?? null);
        $docente = Docente::with('usuario')->find($datos['id_docente'] ?? null);
        $salon = Salon::find($datos['id_salon'] ?? null);
        $dia = (int) ($datos['dia_semana'] ?? 0);
        $bloque = (int) ($datos['bloque'] ?? 0);

        $errores = [];

        // Previa: periodos que ya terminaron son de solo lectura
        if (! $grupo->permiteEditarHorario()) {
            return ['errores' => ["El periodo {$grupo->periodo->nombre} ya terminó: su horario no se puede modificar."], 'avisos' => []];
        }

        $errores[] = $this->celdaLibre($grupo, $dia, $bloque, $idDetalleIgnorar);
        $errores[] = $this->materiaValidaParaGrupo($grupo, $materia, $actual);
        $errores[] = $this->docenteConLaMateria($docente, $materia, $actual);

        if (! $salon) {
            $errores[] = 'El aula seleccionada no existe.';
        }

        if ($docente) {
            $errores[] = $this->docenteDisponible($docente, $dia, $bloque);
            $errores[] = $this->choqueDeDocente($docente, $grupo, $dia, $bloque, $idDetalleIgnorar);
            $errores[] = $materia ? $this->limiteTiempoCompleto($docente, $materia, $grupo, $idDetalleIgnorar) : null;
        }

        if ($salon) {
            $errores[] = $this->choqueDeAula($salon, $grupo, $dia, $bloque, $idDetalleIgnorar);
        }

        $avisos = [];
        if ($materia) {
            $avisos[] = $this->avisoHorasMateria($grupo, $materia, $idDetalleIgnorar);
        }
        if ($docente) {
            $avisos[] = $this->avisoHorasPlaza($docente, $grupo, $idDetalleIgnorar);
        }

        return [
            'errores' => array_values(array_filter($errores)),
            'avisos' => array_values(array_filter($avisos)),
        ];
    }

    // Total de clases del docente en el periodo (todos sus grupos); cada clase vale 1 hora
    public function horasAsignadasDocente(int $idDocente, int $idPeriodo): int
    {
        return DetalleHorarioGrupo::delPeriodo($idPeriodo)->where('id_docente', $idDocente)->count();
    }

    // Resumen de horas de un grupo: ver resumenHorasGrupos()
    public function resumenHorasGrupo(Grupo $grupo): array
    {
        return $this->resumenHorasGrupos(collect([$grupo]))[$grupo->id];
    }

    // Igual que resumenHorasGrupo() pero con las materias como arreglos simples (para JSON y vistas)
    public function resumenHorasGrupoPlano(Grupo $grupo): array
    {
        $resumen = $this->resumenHorasGrupo($grupo);

        $resumen['materias'] = array_map(fn ($fila) => [
            'id' => $fila['materia']->id,
            'clave' => $fila['materia']->clave,
            'nombre' => $fila['materia']->nombre,
            'requeridas' => $fila['requeridas'],
            'asignadas' => $fila['asignadas'],
            'diferencia' => $fila['diferencia'],
            'estado' => $fila['estado'],
        ], $resumen['materias']);

        return $resumen;
    }

    /**
     * Horas asignadas contra requeridas de varios grupos con consultas agrupadas (sin consultar grupo por grupo).
     * Devuelve [id_grupo => ['materias' => [...], 'clases' => n, 'requeridas' => n (horas semanales de todas sus materias), 'faltan' => n, 'sobran' => n, 'completo' => bool]].
     * Cada materia: ['materia', 'requeridas', 'asignadas', 'diferencia', 'estado' => 'completa'|'faltan'|'sobran'].
     * Un grupo está completo solo si tiene materias y todas tienen exactamente sus horas_semana.
     */
    public function resumenHorasGrupos(Collection $grupos): array
    {
        if ($grupos->isEmpty()) {
            return [];
        }

        // Clases por grupo y materia, en una sola consulta
        $conteos = DB::table('detalle_horario_grupo as d')
            ->join('horario_grupo as h', 'h.id', '=', 'd.id_horario_grupo')
            ->whereIn('h.id_grupo', $grupos->pluck('id')->all())
            ->groupBy('h.id_grupo', 'd.id_materia')
            ->get(['h.id_grupo', 'd.id_materia', DB::raw('count(*) as total')])
            ->groupBy('id_grupo');

        // Materias ya usadas en horarios (aunque hoy estén de baja) y materias activas que le corresponden a cada tipo de grupo
        $usadas = Materia::whereIn('id', $conteos->flatten()->pluck('id_materia')->unique()->all())->get()->keyBy('id');
        $porTipoDeGrupo = [];
        $resumenes = [];

        foreach ($grupos as $grupo) {
            $clave = $grupo->semestre . '-' . ($grupo->id_especialidad ?? 0);
            $porTipoDeGrupo[$clave] ??= Materia::activas()
                ->paraGrupo($grupo->semestre, $grupo->id_especialidad)
                ->get()
                ->keyBy('id');

            $conteoDelGrupo = ($conteos->get($grupo->id) ?? collect())->pluck('total', 'id_materia');
            // filter() conserva las claves (id): only() las reindexa y union() repetiría las materias que ya corresponden al grupo
            $usadasDelGrupo = $usadas->filter(fn ($materia) => $conteoDelGrupo->has($materia->id));
            $materias = $porTipoDeGrupo[$clave]->union($usadasDelGrupo)->sortBy('clave');

            $filas = [];
            $faltan = 0;
            $sobran = 0;
            $requeridas = 0;

            foreach ($materias as $materia) {
                $asignadas = (int) ($conteoDelGrupo[$materia->id] ?? 0);
                $diferencia = $asignadas - $materia->horas_semana;

                $requeridas += $materia->horas_semana;
                $faltan += max(0, -$diferencia);
                $sobran += max(0, $diferencia);

                $filas[] = [
                    'materia' => $materia,
                    'requeridas' => $materia->horas_semana,
                    'asignadas' => $asignadas,
                    'diferencia' => $diferencia,
                    'estado' => $diferencia === 0 ? 'completa' : ($diferencia < 0 ? 'faltan' : 'sobran'),
                ];
            }

            $resumenes[$grupo->id] = [
                'materias' => $filas,
                'clases' => (int) $conteoDelGrupo->sum(),
                'requeridas' => $requeridas,
                'faltan' => $faltan,
                'sobran' => $sobran,
                'completo' => count($filas) > 0 && $faltan === 0 && $sobran === 0,
            ];
        }

        return $resumenes;
    }

    // --- Regla 1: la celda del grupo está libre (también lo exige el UNIQUE de la BD) ---
    private function celdaLibre(Grupo $grupo, int $dia, int $bloque, ?int $idIgnorar): ?string
    {
        $ocupada = DetalleHorarioGrupo::delGrupo($grupo->id)
            ->enDiaBloque($dia, $bloque)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar))
            ->exists();

        return $ocupada ? 'Esa celda del grupo ya tiene una clase asignada.' : null;
    }

    // --- Regla 2: materia activa y que corresponde al grupo (tronco común del semestre o su especialidad) ---
    private function materiaValidaParaGrupo(Grupo $grupo, ?Materia $materia, ?DetalleHorarioGrupo $actual): ?string
    {
        if (! $materia) {
            return 'La materia seleccionada no existe.';
        }

        $correspondeAlGrupo = Materia::paraGrupo($grupo->semestre, $grupo->id_especialidad)
            ->where('id', $materia->id)
            ->exists();

        if (! $correspondeAlGrupo) {
            return "La materia {$materia->nombre} no corresponde al grupo {$grupo->nombre_grupo}: debe ser de tronco común del mismo semestre o de la especialidad del grupo.";
        }

        $sinCambio = $actual && $actual->id_materia === $materia->id;
        if ($materia->estado !== Materia::ESTADO_ACTIVA && ! $sinCambio) {
            return "La materia {$materia->nombre} está dada de baja y ya no se puede asignar.";
        }

        return null;
    }

    // --- Regla 3: docente activo y con la materia en docente_materia (también lo exige la FK compuesta) ---
    private function docenteConLaMateria(?Docente $docente, ?Materia $materia, ?DetalleHorarioGrupo $actual): ?string
    {
        if (! $docente) {
            return 'El docente seleccionado no existe.';
        }

        $nombre = $docente->usuario->nombre_completo;
        $sinCambio = $actual && $actual->id_docente === $docente->id_docente;

        if ($docente->usuario->estado !== User::ESTADO_ACTIVO && ! $sinCambio) {
            return "El docente {$nombre} está dado de baja y ya no se le puede asignar clases.";
        }

        if ($materia && ! $docente->materias()->where('materia.id', $materia->id)->exists()) {
            return "El docente {$nombre} no tiene registrada la materia {$materia->nombre} entre las que puede impartir.";
        }

        return null;
    }

    // --- Regla 4: el docente está disponible en ese día y bloque ---
    private function docenteDisponible(Docente $docente, int $dia, int $bloque): ?string
    {
        if ($docente->estaDisponible($dia, $bloque)) {
            return null;
        }

        return "El docente {$docente->usuario->nombre_completo} no está disponible el " . $this->textoDiaBloque($dia, $bloque) . '.';
    }

    // --- Regla 5: el docente no tiene otra clase en el mismo día y bloque, en otro grupo del mismo periodo ---
    private function choqueDeDocente(Docente $docente, Grupo $grupo, int $dia, int $bloque, ?int $idIgnorar): ?string
    {
        $choque = $this->clasesDelPeriodo($grupo->id_periodo, $idIgnorar)
            ->where('id_docente', $docente->id_docente)
            ->enDiaBloque($dia, $bloque)
            ->with('horario.grupo')
            ->first();

        if (! $choque) {
            return null;
        }

        return "El docente {$docente->usuario->nombre_completo} ya tiene clase el " . $this->textoDiaBloque($dia, $bloque)
            . " en el grupo {$choque->horario->grupo->nombre_grupo}.";
    }

    // --- Regla 6: el aula no está ocupada en el mismo día y bloque del mismo periodo ---
    private function choqueDeAula(Salon $salon, Grupo $grupo, int $dia, int $bloque, ?int $idIgnorar): ?string
    {
        $choque = $this->clasesDelPeriodo($grupo->id_periodo, $idIgnorar)
            ->where('id_salon', $salon->id)
            ->enDiaBloque($dia, $bloque)
            ->with('horario.grupo')
            ->first();

        if (! $choque) {
            return null;
        }

        return "El aula {$salon->edificio} · {$salon->descripcion} ya está ocupada el " . $this->textoDiaBloque($dia, $bloque)
            . " por el grupo {$choque->horario->grupo->nombre_grupo}.";
    }

    // --- Regla 7: tiempo completo (40 h) = máximo 3 materias distintas en el periodo; la misma materia en varios grupos cuenta una vez ---
    private function limiteTiempoCompleto(Docente $docente, Materia $materia, Grupo $grupo, ?int $idIgnorar): ?string
    {
        if (! $docente->esTiempoCompleto()) {
            return null;
        }

        $materiasDelDocente = $this->clasesDelPeriodo($grupo->id_periodo, $idIgnorar)
            ->where('id_docente', $docente->id_docente)
            ->distinct()
            ->pluck('id_materia');

        if ($materiasDelDocente->contains($materia->id) || $materiasDelDocente->count() < self::MAX_MATERIAS_TIEMPO_COMPLETO) {
            return null;
        }

        return "El docente {$docente->usuario->nombre_completo} es de tiempo completo y ya imparte "
            . self::MAX_MATERIAS_TIEMPO_COMPLETO . ' materias distintas en este periodo.';
    }

    // --- Aviso 8: las clases de la materia en el grupo deben ser igual a horas_semana (aquí, si se rebasan) ---
    private function avisoHorasMateria(Grupo $grupo, Materia $materia, ?int $idIgnorar): ?string
    {
        $quedarian = DetalleHorarioGrupo::delGrupo($grupo->id)
            ->where('id_materia', $materia->id)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar))
            ->count() + 1;

        if ($quedarian <= $materia->horas_semana) {
            return null;
        }

        return "La materia {$materia->nombre} tendría {$quedarian} horas en este grupo y su requerimiento es de {$materia->horas_semana}.";
    }

    // --- Aviso 9: el total de clases del docente en el periodo debe ser igual a su plaza (aquí, si se rebasa) ---
    private function avisoHorasPlaza(Docente $docente, Grupo $grupo, ?int $idIgnorar): ?string
    {
        $quedarian = $this->clasesDelPeriodo($grupo->id_periodo, $idIgnorar)
            ->where('id_docente', $docente->id_docente)
            ->count() + 1;

        if ($quedarian <= $docente->horas_plaza) {
            return null;
        }

        return "El docente {$docente->usuario->nombre_completo} tendría {$quedarian} horas y su plaza es de {$docente->horas_plaza}.";
    }

    // Clases de todos los grupos del periodo, sin la clase que se está editando
    private function clasesDelPeriodo(int $idPeriodo, ?int $idIgnorar): Builder
    {
        return DetalleHorarioGrupo::delPeriodo($idPeriodo)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar));
    }

    // "lunes de 15:00 a 15:50"
    private function textoDiaBloque(int $dia, int $bloque): string
    {
        $bloqueConfig = config("horario.bloques.{$bloque}");
        $nombreDia = mb_strtolower(config("horario.dias.{$dia}", "día {$dia}"));

        return $bloqueConfig
            ? "{$nombreDia} de {$bloqueConfig['inicio']} a {$bloqueConfig['fin']}"
            : "{$nombreDia} (bloque {$bloque})";
    }
}
