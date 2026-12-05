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

// Servicio que revisa las reglas del horario. Cada vez que se agrega o se cambia una clase, aquí se decide si se puede guardar (errores)
// o si solo hay que avisar (avisos). También calcula cuántas horas de clase tiene cada grupo y cuántas le faltan.
/**
 * Reglas del horario (Plan 07). Lo usan la captura y la edición de clases.
 * Las reglas 1 a 7 (con la 1 bis: celda reservada para CA/FL, y la 6 bis: aula fija del grupo) y la 10 son errores (no se guarda);
 * las 8 y 9 son avisos (se guarda y se avisa). Los choques y las horas del docente cuentan también las clases de las ofertas de CA/FL (Plan 13).
 * Una clase que se está editando se excluye de los conteos y choques con $idDetalleIgnorar.
 */
class ValidadorHorario
{
    // Un docente de tiempo completo imparte como máximo 3 materias distintas en el periodo (RN-HOR-01)
    public const MAX_MATERIAS_TIEMPO_COMPLETO = 3;

    // Revisa una clase antes de guardarla y devuelve dos listas: los errores (si hay alguno, la clase NO se guarda)
    // y los avisos (la clase se guarda de todos modos). Si se está editando una clase, se manda su número para que no se compare contra sí misma.
    /**
     * $datos: id_grupo, id_materia, id_docente, id_salon, dia_semana, bloque.
     * Devuelve ['errores' => [...], 'avisos' => [...]] con mensajes en español, en el orden de las reglas.
     */
    public function validarClase(array $datos, ?int $idDetalleIgnorar = null): array
    {
        // Se buscan los datos que se van a revisar: el grupo, la materia, el docente y el aula que llegaron en la petición.
        $grupo = Grupo::with('periodo')->find($datos['id_grupo'] ?? null);

        // Si el grupo no existe, no hay nada más que revisar.
        if (! $grupo) {
            return ['errores' => ['El grupo no existe.'], 'avisos' => []];
        }

        // Si se está editando una clase, se lee la clase actual: lo que no cambia (por ejemplo, una materia o un docente que se dieron de baja
        // después de asignarlos) no se vuelve a exigir como activo.
        $actual = $idDetalleIgnorar ? DetalleHorarioGrupo::find($idDetalleIgnorar) : null;
        $materia = Materia::find($datos['id_materia'] ?? null);
        $docente = Docente::with('usuario')->find($datos['id_docente'] ?? null);
        $salon = Salon::find($datos['id_salon'] ?? null);
        // Día (1 lunes a 5 viernes) y bloque (1 a 7) de la celda que se está revisando.
        $dia = (int) ($datos['dia_semana'] ?? 0);
        $bloque = (int) ($datos['bloque'] ?? 0);

        // Aquí se van juntando los errores; las reglas que no aplican dejan un valor vacío y al final se descartan.
        $errores = [];

        // Primero se revisa el periodo: si ya terminó, el horario es solo de consulta y no se revisa nada más.
        if (! $grupo->permiteEditarHorario()) {
            return ['errores' => ["El periodo {$grupo->periodo->nombre} ya terminó: su horario no se puede modificar."], 'avisos' => []];
        }

        // Reglas que se revisan siempre, en este orden: 1) la celda del grupo está libre, 1 bis) no está reservada para CA/FL,
        // 2) la materia corresponde al grupo, 3) el docente tiene esa materia y 10) en este grupo la materia no la da otro docente.
        // Después, que el aula exista.
        $errores[] = $this->celdaLibre($grupo, $dia, $bloque, $idDetalleIgnorar);
        $errores[] = $this->celdaReservada($grupo, $dia, $bloque, $actual);
        $errores[] = $this->materiaValidaParaGrupo($grupo, $materia, $actual);
        $errores[] = $this->docenteConLaMateria($docente, $materia, $actual);
        $errores[] = ($docente && $materia) ? $this->unSoloDocentePorMateria($grupo, $materia, $docente, $idDetalleIgnorar) : null;

        if (! $salon) {
            $errores[] = 'El aula seleccionada no existe.';
        }

        // Reglas que dependen del docente: 4) está disponible a esa hora, 5) no tiene clase en otro grupo y 7) límite de materias de tiempo completo.
        if ($docente) {
            $errores[] = $this->docenteDisponible($docente, $dia, $bloque);
            $errores[] = $this->choqueDeDocente($docente, $grupo->id_periodo, $dia, $bloque, $idDetalleIgnorar);
            $errores[] = $materia ? $this->limiteTiempoCompleto($docente, $materia, $grupo->id_periodo, $idDetalleIgnorar) : null;
        }

        // Reglas 6 bis y 6: el aula debe ser la fija del grupo (si la tiene) y no puede estar ocupada a esa hora por otro grupo.
        // Si el aula no es la del grupo, se avisa solo eso (no tiene sentido revisar choques en un aula que no se puede usar).
        if ($salon) {
            $errores[] = $this->aulaFijaDelGrupo($grupo, $salon)
                ?? $this->choqueDeAula($salon, $grupo->id_periodo, $dia, $bloque, $idDetalleIgnorar);
        }

        // Avisos de horas: no impiden guardar. Sirven para que quien captura sepa si una materia o un docente se pasa de las horas que le corresponden.
        $avisos = [];
        if ($materia) {
            $avisos[] = $this->avisoHorasMateria($grupo, $materia, $idDetalleIgnorar);
        }
        if ($docente) {
            $avisos[] = $this->avisoHorasPlaza($docente, $grupo->id_periodo, $idDetalleIgnorar);
        }

        return [
            // Se quitan los resultados vacíos y se devuelven solo los errores y avisos reales.
            'errores' => array_values(array_filter($errores)),
            'avisos' => array_values(array_filter($avisos)),
        ];
    }

    // Total de clases del docente en el periodo (todos sus grupos); cada clase vale 1 hora
    public function horasAsignadasDocente(int $idDocente, int $idPeriodo): int
    {
        return DetalleHorarioGrupo::delPeriodo($idPeriodo)->where('id_docente', $idDocente)->count();
    }

    // Números de los docentes que ya dan una materia en un grupo (sin repetir), sin contar la clase que se está editando.
    // Sirve para saber si la materia ya tiene docente en el grupo: lo usan la regla 10 y la lista de docentes de la pantalla de captura,
    // para que las dos coincidan siempre.
    public function docentesDeLaMateriaEnGrupo(int $idGrupo, int $idMateria, ?int $idIgnorar = null): Collection
    {
        return DetalleHorarioGrupo::delGrupo($idGrupo)
            ->where('id_materia', $idMateria)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar))
            ->distinct()
            ->pluck('id_docente')
            ->map(fn ($id) => (int) $id);
    }

    // Resumen de horas de un solo grupo (usa la misma función que calcula varios grupos a la vez).
    public function resumenHorasGrupo(Grupo $grupo): array
    {
        return $this->resumenHorasGrupos(collect([$grupo]))[$grupo->id];
    }

    // Lo mismo que el resumen de un grupo, pero con los datos de cada materia en forma simple (clave, nombre y horas), listos para enviarse a la pantalla.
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

    // Calcula, para varios grupos a la vez, cuántas horas de clase tiene asignadas cada materia contra las que necesita por semana (horas_semana).
    // Con eso se sabe si el horario de cada grupo está completo: lo está solo si tiene materias y todas tienen exactamente sus horas.
    /**
     * Horas asignadas contra requeridas de varios grupos con consultas agrupadas (sin consultar grupo por grupo).
     * Devuelve [id_grupo => ['materias' => [...], 'clases' => n, 'requeridas' => n (horas semanales de todas sus materias), 'faltan' => n, 'sobran' => n, 'completo' => bool]].
     * Cada materia: ['materia', 'requeridas', 'asignadas', 'diferencia', 'estado' => 'completa'|'faltan'|'sobran'].
     * Un grupo está completo solo si tiene materias y todas tienen exactamente sus horas_semana.
     */
    public function resumenHorasGrupos(Collection $grupos): array
    {
        // Sin grupos no hay nada que calcular.
        if ($grupos->isEmpty()) {
            return [];
        }

        // Cuenta las clases de cada materia en cada grupo, todo en una sola consulta (en vez de preguntar grupo por grupo).
        $conteos = DB::table('detalle_horario_grupo as d')
            ->join('horario_grupo as h', 'h.id', '=', 'd.id_horario_grupo')
            ->whereIn('h.id_grupo', $grupos->pluck('id')->all())
            ->groupBy('h.id_grupo', 'd.id_materia')
            ->get(['h.id_grupo', 'd.id_materia', DB::raw('count(*) as total')])
            ->groupBy('id_grupo');

        // Se juntan dos listas de materias: las que ya aparecen en los horarios (aunque hoy estén dadas de baja)
        // y las activas que le corresponden a cada tipo de grupo (mismo semestre y especialidad).
        $usadas = Materia::whereIn('id', $conteos->flatten()->pluck('id_materia')->unique()->all())->get()->keyBy('id');
        $porTipoDeGrupo = [];
        $resumenes = [];

        // Se calcula el resumen de cada grupo.
        foreach ($grupos as $grupo) {
            // Los grupos del mismo semestre y especialidad tienen las mismas materias: se buscan una sola vez y se reutilizan.
            $clave = $grupo->semestre . '-' . ($grupo->id_especialidad ?? 0);
            $porTipoDeGrupo[$clave] ??= Materia::activas()
                ->paraGrupo($grupo->semestre, $grupo->id_especialidad)
                ->get()
                ->keyBy('id');

            // Horas que ya tiene asignadas este grupo en cada materia.
            $conteoDelGrupo = ($conteos->get($grupo->id) ?? collect())->pluck('total', 'id_materia');
            // De las materias ya usadas, se toman solo las de este grupo y se unen a las que le corresponden, sin repetir ninguna.
            $usadasDelGrupo = $usadas->filter(fn ($materia) => $conteoDelGrupo->has($materia->id));
            // Lista final de materias del grupo, ordenada por clave.
            $materias = $porTipoDeGrupo[$clave]->union($usadasDelGrupo)->sortBy('clave');

            // Por cada materia se compara lo asignado contra lo requerido, y se suman las horas que faltan y las que sobran en todo el grupo.
            $filas = [];
            $faltan = 0;
            $sobran = 0;
            $requeridas = 0;

            foreach ($materias as $materia) {
                $asignadas = (int) ($conteoDelGrupo[$materia->id] ?? 0);
                // Diferencia: 0 significa completa, negativa que faltan horas y positiva que sobran horas.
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

            // Resumen del grupo: sus materias, cuántas clases tiene en total, las horas requeridas, las que faltan y las que sobran, y si está completo.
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

    // REGLA 1 (error): la celda del grupo debe estar libre. Un grupo no puede tener dos clases a la misma hora; la base de datos también lo exige.
    private function celdaLibre(Grupo $grupo, int $dia, int $bloque, ?int $idIgnorar): ?string
    {
        // Busca si el grupo ya tiene una clase en ese día y bloque (sin contar la clase que se está editando).
        $ocupada = DetalleHorarioGrupo::delGrupo($grupo->id)
            ->enDiaBloque($dia, $bloque)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar))
            ->exists();

        return $ocupada ? 'Esa celda del grupo ya tiene una clase asignada.' : null;
    }

    // REGLA 1 bis (error): las celdas del bloque común reservado para CA/FL del semestre no se usan en el horario del grupo
    // (Plan 13, RN-CAFL-17; config horario.bloque_opciones). Una clase que ya estaba ahí antes de la reserva se puede editar sin moverla.
    private function celdaReservada(Grupo $grupo, int $dia, int $bloque, ?DetalleHorarioGrupo $actual): ?string
    {
        if (! in_array([$dia, $bloque], $grupo->celdasReservadas(), true)) {
            return null;
        }

        if ($actual && $actual->dia_semana === $dia && $actual->bloque === $bloque) {
            return null;
        }

        return 'El ' . $this->textoDiaBloque($dia, $bloque) . " está reservado para las opciones de CA/FL de {$grupo->semestre}.º semestre: "
            . 'el horario del grupo no lo usa.';
    }

    // REGLA 2 (error): la materia debe corresponder al grupo (tronco común de su semestre o de su especialidad) y estar activa.
    private function materiaValidaParaGrupo(Grupo $grupo, ?Materia $materia, ?DetalleHorarioGrupo $actual): ?string
    {
        if (! $materia) {
            return 'La materia seleccionada no existe.';
        }

        // ¿La materia es del semestre del grupo (o de su especialidad)?
        $correspondeAlGrupo = Materia::paraGrupo($grupo->semestre, $grupo->id_especialidad)
            ->where('id', $materia->id)
            ->exists();

        if (! $correspondeAlGrupo) {
            return "La materia {$materia->nombre} no corresponde al grupo {$grupo->nombre_grupo}: debe ser de tronco común del mismo semestre o de la especialidad del grupo.";
        }

        // Si se está editando y la materia no cambió, se acepta aunque ya esté dada de baja.
        $sinCambio = $actual && $actual->id_materia === $materia->id;
        if ($materia->estado !== Materia::ESTADO_ACTIVA && ! $sinCambio) {
            return "La materia {$materia->nombre} está dada de baja y ya no se puede asignar.";
        }

        return null;
    }

    // REGLA 3 (error): el docente debe estar activo y tener esa materia entre las que puede impartir; la base de datos también lo exige.
    private function docenteConLaMateria(?Docente $docente, ?Materia $materia, ?DetalleHorarioGrupo $actual): ?string
    {
        if (! $docente) {
            return 'El docente seleccionado no existe.';
        }

        $nombre = $docente->usuario->nombre_completo;
        // Si se está editando y el docente no cambió, se acepta aunque ya esté dado de baja.
        $sinCambio = $actual && $actual->id_docente === $docente->id_docente;

        if ($docente->usuario->estado !== User::ESTADO_ACTIVO && ! $sinCambio) {
            return "El docente {$nombre} está dado de baja y ya no se le puede asignar clases.";
        }

        // ¿El docente tiene registrada esta materia?
        if ($materia && ! $docente->materias()->where('materia.id', $materia->id)->exists()) {
            return "El docente {$nombre} no tiene registrada la materia {$materia->nombre} entre las que puede impartir.";
        }

        return null;
    }

    // Las reglas 4, 5, 6, 7 y el aviso 9 son públicas porque también las usa el horario de las ofertas de CA/FL (HorarioOpcionValidator).

    // REGLA 4 (error): el docente debe estar disponible ese día y a esa hora, según la disponibilidad que se capturó al registrarlo.
    public function docenteDisponible(Docente $docente, int $dia, int $bloque): ?string
    {
        if ($docente->estaDisponible($dia, $bloque)) {
            return null;
        }

        return "El docente {$docente->usuario->nombre_completo} no está disponible el " . $this->textoDiaBloque($dia, $bloque) . '.';
    }

    // REGLA 5 (error): el docente no puede tener otra clase a la misma hora en otro grupo (o en una oferta de CA/FL) del mismo periodo.
    public function choqueDeDocente(Docente $docente, int $idPeriodo, int $dia, int $bloque, ?int $idIgnorar): ?string
    {
        // Busca si el docente ya da clase a esa hora en algún grupo u oferta del periodo.
        $choque = $this->clasesDelPeriodo($idPeriodo, $idIgnorar)
            ->where('id_docente', $docente->id_docente)
            ->enDiaBloque($dia, $bloque)
            ->with(DetalleHorarioGrupo::CON_UBICACION)
            ->first();

        if (! $choque) {
            return null;
        }

        return "El docente {$docente->usuario->nombre_completo} ya tiene clase el " . $this->textoDiaBloque($dia, $bloque)
            . " en {$choque->ubicacion}.";
    }

    // REGLA 6 bis (error): si el grupo tiene aula fija, todas sus clases se dan en ella. Los grupos anteriores a ese cambio (sin aula fija) pueden usar cualquier aula.
    private function aulaFijaDelGrupo(Grupo $grupo, Salon $salon): ?string
    {
        if (! $grupo->tieneAulaFija() || $grupo->id_salon === $salon->id) {
            return null;
        }

        $fija = Salon::find($grupo->id_salon);

        return "El grupo {$grupo->nombre_grupo} tiene fija el aula {$fija?->etiqueta}: todas sus clases se dan en ella.";
    }

    // REGLA 6 (error): el aula no puede estar ocupada a la misma hora por otro grupo (o por una oferta de CA/FL) del mismo periodo.
    public function choqueDeAula(Salon $salon, int $idPeriodo, int $dia, int $bloque, ?int $idIgnorar): ?string
    {
        // Busca si el aula ya está en uso a esa hora en algún grupo u oferta del periodo.
        $choque = $this->clasesDelPeriodo($idPeriodo, $idIgnorar)
            ->where('id_salon', $salon->id)
            ->enDiaBloque($dia, $bloque)
            ->with(DetalleHorarioGrupo::CON_UBICACION)
            ->first();

        if (! $choque) {
            return null;
        }

        return "El aula {$salon->edificio} · {$salon->descripcion} ya está ocupada el " . $this->textoDiaBloque($dia, $bloque)
            . " por {$choque->ubicacion}.";
    }

    // REGLA 7 (error): un docente de tiempo completo (40 horas) puede dar como máximo 3 materias distintas en el periodo.
    // Si da la misma materia en varios grupos, cuenta como una sola. Las materias de sus ofertas de CA/FL también cuentan.
    public function limiteTiempoCompleto(Docente $docente, Materia $materia, int $idPeriodo, ?int $idIgnorar): ?string
    {
        // Solo aplica a docentes de tiempo completo.
        if (! $docente->esTiempoCompleto()) {
            return null;
        }

        // Materias distintas que el docente ya imparte en el periodo.
        $materiasDelDocente = $this->clasesDelPeriodo($idPeriodo, $idIgnorar)
            ->where('id_docente', $docente->id_docente)
            ->distinct()
            ->pluck('id_materia');

        // Si ya da esta materia, o todavía no llega a 3 materias, se permite.
        if ($materiasDelDocente->contains($materia->id) || $materiasDelDocente->count() < self::MAX_MATERIAS_TIEMPO_COMPLETO) {
            return null;
        }

        return "El docente {$docente->usuario->nombre_completo} es de tiempo completo y ya imparte "
            . self::MAX_MATERIAS_TIEMPO_COMPLETO . ' materias distintas en este periodo.';
    }

    // REGLA 10 (error): en un mismo grupo, cada materia la da un solo docente. Si el grupo ya tiene esa materia con otro docente,
    // no se puede asignar a alguien más (otro grupo sí puede tener otro docente para la misma materia).
    // Para cambiar de docente hay que vaciar primero las demás clases de esa materia en el grupo.
    private function unSoloDocentePorMateria(Grupo $grupo, Materia $materia, Docente $docente, ?int $idIgnorar): ?string
    {
        // Docentes que ya dan la materia en el grupo, sin contar al que se está asignando (ni la clase que se está editando).
        $otros = $this->docentesDeLaMateriaEnGrupo($grupo->id, $materia->id, $idIgnorar)
            ->reject(fn ($id) => $id === (int) $docente->id_docente);

        if ($otros->isEmpty()) {
            return null;
        }

        $asignado = Docente::with('usuario')->find($otros->first());

        return "La materia {$materia->nombre} ya la imparte {$asignado->usuario->nombre_completo} en el grupo {$grupo->nombre_grupo}. "
            . 'Una materia solo puede tener un docente por grupo: para cambiarlo, vacía primero las demás clases de esa materia en este grupo.';
    }

    // AVISO 8: las clases de una materia en el grupo deben sumar sus horas a la semana (horas_semana). Sale este aviso si con esta clase se pasaría de ese número.
    // No impide guardar, porque mientras se arma el horario los totales van incompletos.
    private function avisoHorasMateria(Grupo $grupo, Materia $materia, ?int $idIgnorar): ?string
    {
        // Cuántas clases de esta materia tendría el grupo con la que se está agregando.
        $quedarian = DetalleHorarioGrupo::delGrupo($grupo->id)
            ->where('id_materia', $materia->id)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar))
            ->count() + 1;

        if ($quedarian <= $materia->horas_semana) {
            return null;
        }

        return "La materia {$materia->nombre} tendría {$quedarian} horas en este grupo y su requerimiento es de {$materia->horas_semana}.";
    }

    // AVISO 9: el total de clases del docente en el periodo debe ser igual a las horas de su plaza. Sale este aviso si con esta clase se pasaría.
    // No impide guardar.
    public function avisoHorasPlaza(Docente $docente, int $idPeriodo, ?int $idIgnorar): ?string
    {
        // Cuántas horas tendría el docente en el periodo con la clase que se está agregando (grupos y ofertas de CA/FL).
        $quedarian = $this->clasesDelPeriodo($idPeriodo, $idIgnorar)
            ->where('id_docente', $docente->id_docente)
            ->count() + 1;

        if ($quedarian <= $docente->horas_plaza) {
            return null;
        }

        return "El docente {$docente->usuario->nombre_completo} tendría {$quedarian} horas y su plaza es de {$docente->horas_plaza}.";
    }

    // Clases de todos los grupos del periodo, sin contar la clase que se está editando (para que no choque consigo misma).
    private function clasesDelPeriodo(int $idPeriodo, ?int $idIgnorar): Builder
    {
        return DetalleHorarioGrupo::delPeriodo($idPeriodo)
            ->when($idIgnorar, fn (Builder $q) => $q->where('id', '!=', $idIgnorar));
    }

    // Escribe el día y la hora en palabras para los mensajes, por ejemplo "lunes de 15:00 a 15:50".
    public function textoDiaBloque(int $dia, int $bloque): string
    {
        // Toma los nombres de los días y las horas de cada bloque de la configuración (config/horario.php).
        $bloqueConfig = config("horario.bloques.{$bloque}");
        $nombreDia = mb_strtolower(config("horario.dias.{$dia}", "día {$dia}"));

        return $bloqueConfig
            ? "{$nombreDia} de {$bloqueConfig['inicio']} a {$bloqueConfig['fin']}"
            : "{$nombreDia} (bloque {$bloque})";
    }
}
