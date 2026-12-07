<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Clase para representar el Docente dentro del sistema y el acceso a datos en el Docker
class Docente extends Model
{
    // Mismas expresiones que los CHECK del esquema (una sola definición, la del administrador)
    public const REGEX_CURP = Administrador::REGEX_CURP;
    public const REGEX_RFC = Administrador::REGEX_RFC;
    // Constantes para indicar el tiempo máximo y mínimo de plaza del docente
    public const HORAS_TIEMPO_COMPLETO = 40;
    public const HORAS_PLAZA_MINIMA = 2;

    protected $table = 'docente'; // Tabla de postgre

    protected $primaryKey = 'id_docente';

    public $incrementing = false;

    public $timestamps = false;

    // Columnas de la tabla para llenado
    protected $fillable = ['id_docente', 'id_area_disciplinar', 'curp', 'rfc', 'disponibilidad', 'horas_plaza'];
    protected function casts(): array
    {
        return [
            'id_area_disciplinar' => 'integer',
            'horas_plaza' => 'integer',
            'disponibilidad' => 'array', // Representación de la columna JSONB: se lee y se guarda como arreglo de PHP
        ];
    }
    // Cuenta de acceso del docente
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_docente');
    }

    public function areaDisciplinar(): BelongsTo
    {
        return $this->belongsTo(AreaDisciplinar::class, 'id_area_disciplinar');
    }
    // Estudios asociados con el docente
    public function estudios(): HasMany
    {
        return $this->hasMany(DocenteEstudio::class, 'id_docente', 'id_docente');
    }

    // Materias que el docente puede impartir hoy: las que tiene elegidas y vigentes (docente_materia.estado = 1).
    // Es la relación que usan el validador, el generador y las listas de docentes del horario.
    public function materias(): BelongsToMany
    {
        return $this->belongsToMany(Materia::class, 'docente_materia', 'id_docente', 'id_materia')
            ->wherePivot('estado', 1);
    }

    // Todas las materias que alguna vez eligió, incluidas las dadas de baja; el estado queda en $materia->pivot->estado.
    // Sirve a la pantalla donde se eligen las materias; para saber qué puede impartir se usa materias().
    public function materiasConBaja(): BelongsToMany
    {
        return $this->belongsToMany(Materia::class, 'docente_materia', 'id_docente', 'id_materia')
            ->withPivot('estado');
    }

    // Docentes sin ninguna materia activa elegida (cuenta solo materias que siguen activas). Se usa con whereHas('docente', ...)
    public function scopeSinMaterias(Builder $consulta): Builder
    {
        return $consulta->whereNotExists(fn ($sub) => $sub
            ->select(DB::raw(1))
            ->from('docente_materia as dm')
            ->join('materia as m', 'm.id', '=', 'dm.id_materia')
            ->whereColumn('dm.id_docente', 'docente.id_docente')
            ->where('dm.estado', 1)
            ->where('m.estado', Materia::ESTADO_ACTIVA));
    }

    /**
     * Materias que el docente tiene con clases en el horario del periodo dado (el vigente), por no poder quitarse.
     * Devuelve [id_materia => ['clave' => 'MAT-101', 'nombre' => 'Álgebra', 'grupos' => ['1°A', '1°B']]]; sin periodo, arreglo vacío.
     */
    public function materiasBloqueadas(?int $idPeriodo): array
    {
        if ($idPeriodo === null) {
            return [];
        }

        $bloqueadas = $this->clasesDelPeriodo($idPeriodo)
            ->groupBy('id_materia')
            ->map(fn ($filas) => [
                'clave' => $filas->first()->materia_clave,
                'nombre' => $filas->first()->materia_nombre,
                'grupos' => $filas->pluck('grupo_nombre')->unique()->sort()->values()->all(),
            ])
            ->all();

        // Una oferta de CA/FL abierta con este docente también bloquea su materia, aunque todavía no tenga clases (RN-CAFL-13)
        foreach ($this->ofertas()->delPeriodo($idPeriodo)->with('materia.opcion')->get() as $oferta) {
            $bloqueadas[$oferta->id_materia] ??= [
                'clave' => $oferta->materia->clave,
                'nombre' => $oferta->materia->nombre,
                'grupos' => [self::nombreDeOferta($oferta)],
            ];
        }

        return $bloqueadas;
    }

    // Ofertas de CA/FL que imparte (una por materia y periodo)
    public function ofertas(): HasMany
    {
        return $this->hasMany(OfertaMateria::class, 'id_docente', 'id_docente');
    }

    // Cómo se nombra una oferta donde iría el nombre del grupo: "CA Música"
    private static function nombreDeOferta(OfertaMateria $oferta): string
    {
        $opcion = $oferta->materia?->opcion;

        return $opcion ? "{$opcion->siglas} {$opcion->nombre}" : ($oferta->materia?->nombre ?? 'CA/FL');
    }

    /**
     * Guarda los cambios de materias del docente (lo usan el propio docente y el administrador, con la misma regla):
     * $agregar se agregan o reactivan (estado = 1) y $quitar se dan de baja (estado = 0), sin borrar filas.
     * Si alguna materia por quitar tiene clases en el periodo vigente no se guarda NADA y se devuelve
     * [id_materia => ['nombre', 'grupos']] con las que lo impiden; si se guardó, devuelve un arreglo vacío.
     */
    public function guardarMaterias(array $agregar, array $quitar, ?int $idPeriodo): array
    {
        return DB::transaction(function () use ($agregar, $quitar, $idPeriodo) {
            // Bloquea las filas del docente: asignar una clase hace una revisión de llave sobre su fila de docente_materia,
            // así que una clase nueva espera a que terminemos (o nosotros esperamos a que se guarde la clase) y el bloqueo es confiable.
            DB::table('docente_materia')->where('id_docente', $this->id_docente)->lockForUpdate()->get();

            $impiden = array_intersect_key($this->materiasBloqueadas($idPeriodo), array_flip($quitar));
            if ($impiden) {
                return $impiden;
            }

            if ($quitar) {
                DB::table('docente_materia')
                    ->where('id_docente', $this->id_docente)
                    ->whereIn('id_materia', $quitar)
                    ->update(['estado' => 0]);
            }

            if ($agregar) {
                // Elegir de nuevo una materia dada de baja la reactiva: la unicidad (id_docente, id_materia) evita duplicar la fila
                DB::table('docente_materia')->upsert(
                    array_map(fn ($idMateria) => ['id_docente' => $this->id_docente, 'id_materia' => $idMateria, 'estado' => 1], $agregar),
                    ['id_docente', 'id_materia'],
                    ['estado']
                );
            }

            return [];
        });
    }

    // Clases del docente en todos los grupos (usa ->delPeriodo($id) para limitarlas a un periodo)
    public function clases(): HasMany
    {
        return $this->hasMany(DetalleHorarioGrupo::class, 'id_docente', 'id_docente');
    }

    // Clases del docente en un periodo, leídas de la vista vw_horario_docente (con materia, grupo y aula), por día y bloque.
    // Incluye las clases de sus ofertas de CA/FL: en ellas id_grupo queda vacío y grupo_nombre dice la opción ("CA Música").
    public function clasesDelPeriodo(int $idPeriodo): Collection
    {
        $clases = DB::table('vw_horario_docente')
            ->where('id_docente', $this->id_docente)
            ->where('id_periodo', $idPeriodo)
            ->orderBy('dia_semana')
            ->orderBy('bloque')
            ->get();

        // Nombre de cada oferta en una sola consulta (solo si tiene clases de oferta)
        $idsOferta = $clases->pluck('id_oferta')->filter()->unique()->all();
        if ($idsOferta !== []) {
            $nombres = OfertaMateria::with('materia.opcion')->whereKey($idsOferta)->get()
                ->mapWithKeys(fn (OfertaMateria $oferta) => [$oferta->id => self::nombreDeOferta($oferta)]);

            $clases->each(function ($clase) use ($nombres) {
                if ($clase->id_oferta !== null) {
                    $clase->grupo_nombre = $nombres[$clase->id_oferta] ?? 'CA/FL';
                }
            });
        }

        return $clases;
    }

    /**
     * Por cada materia que imparte en el periodo: clave, nombre, grupos donde la da y horas totales (una por clase).
     * Alimenta la lista "Materias que imparte" al final del horario.
     */
    public function horasPorMateria(int $idPeriodo): array
    {
        return $this->clasesDelPeriodo($idPeriodo)
            ->groupBy('id_materia')
            ->map(fn ($filas) => [
                'clave' => $filas->first()->materia_clave,
                'nombre' => $filas->first()->materia_nombre,
                'grupos' => $filas->pluck('grupo_nombre')->unique()->sort()->values()->all(),
                'horas' => $filas->count(),
            ])
            ->sortBy('clave')
            ->values()
            ->all();
    }

    /**
     * Función para obtener Grupos donde imparte en el periodo (HU-10), por nombre: id, nombre ("3°A"), alumnos activos inscritos
     * y las materias que da en cada uno (clave, nombre y horas a la semana).
     */
    public function gruposDelPeriodo(int $idPeriodo): array
    {
        // Solo clases de grupo: los alumnos de una oferta de CA/FL se consultan aparte (Plan 13, etapa D)
        $clases = $this->clasesDelPeriodo($idPeriodo)->whereNotNull('id_grupo');

        if ($clases->isEmpty()) {
            return [];
        }

        // Alumnos activos por grupo en una sola consulta
        $alumnosPorGrupo = DB::table('detalle_grupo as d')
            ->join('usuario as u', 'u.id', '=', 'd.id_alumno')
            ->whereIn('d.id_grupo', $clases->pluck('id_grupo')->unique()->all())
            ->where('u.estado', User::ESTADO_ACTIVO)
            ->groupBy('d.id_grupo')
            ->selectRaw('d.id_grupo, count(*) as total')
            ->pluck('total', 'id_grupo');
        
        // Se agrupan las clases por grupo y, dentro de cada uno, por materia
        return $clases->groupBy('id_grupo')
            ->map(fn ($filas, $idGrupo) => [
                'id' => (int) $idGrupo,
                'nombre' => $filas->first()->grupo_nombre,
                'alumnos' => (int) ($alumnosPorGrupo[$idGrupo] ?? 0),
                'materias' => $filas->groupBy('id_materia')
                    ->map(fn ($deLaMateria) => [
                        'clave' => $deLaMateria->first()->materia_clave,
                        'nombre' => $deLaMateria->first()->materia_nombre,
                        'horas' => $deLaMateria->count(),
                    ])
                    ->sortBy('clave')
                    ->values()
                    ->all(),
            ])
            ->sortBy('nombre')
            ->values()
            ->all();
    }

    // Función para para obtener al menos una clase en ese grupo del periodo. Es la condición para que el docente vea el grupo y sus alumnos
    public function imparteEnGrupo(int $idGrupo, int $idPeriodo): bool
    {
        return DB::table('vw_horario_docente')
            ->where('id_docente', $this->id_docente)
            ->where('id_periodo', $idPeriodo)
            ->where('id_grupo', $idGrupo)
            ->exists();
    }

    // ¿Imparte esa materia en ese grupo y periodo? Es la condición para capturar calificaciones (Plan 09)
    public function imparte(int $idGrupo, int $idMateria, int $idPeriodo): bool
    {
        return DB::table('vw_horario_docente')
            ->where('id_docente', $this->id_docente)
            ->where('id_periodo', $idPeriodo)
            ->where('id_grupo', $idGrupo)
            ->where('id_materia', $idMateria)
            ->exists();
    }

    // ¿Es el docente de esa oferta de CA/FL? Es la condición para calificar a sus inscritos (Plan 13, RN-CAFL-11)
    public function imparteOferta(int $idOferta): bool
    {
        return $this->ofertas()->whereKey($idOferta)->exists();
    }

    // ¿Imparte esa materia en el periodo, en algún grupo o en una oferta de CA/FL? Es la condición para definir sus criterios de evaluación (Plan 09).
    // vw_horario_docente trae tanto las clases de grupo como las de oferta, así que una sola consulta cubre los dos casos.
    public function imparteMateria(int $idMateria, int $idPeriodo): bool
    {
        return DB::table('vw_horario_docente')
            ->where('id_docente', $this->id_docente)
            ->where('id_periodo', $idPeriodo)
            ->where('id_materia', $idMateria)
            ->exists();
    }

    // Plaza de tiempo completo: 40 horas (el límite de 3 materias distintas se revisa en el horario
    public function esTiempoCompleto(): bool
    {
        return $this->horas_plaza === self::HORAS_TIEMPO_COMPLETO;
    }

    // Disponibilidad vacía con las cinco claves (1 lunes ... 5 viernes), como se guarda siempre
    public static function disponibilidadVacia(): array
    {
        return array_fill_keys(array_keys(config('horario.dias')), []);
    }

    // Una disponibilidad NULL (docente sin captura) equivale a no tener ningún bloque disponible
    // La disponibilidad se guarda como número y no como texto 1:[1,2,3,]
    public function estaDisponible(int $dia, int $bloque): bool
    {
        $bloques = $this->disponibilidad[(string) $dia] ?? [];

        return in_array($bloque, $bloques, true);
    }

    // Bloques de clase (1-7) que quedan completamente dentro del rango "Desde-Hasta" (p. ej. "15:00" a "21:20")
    // Las horas se comparan como texto: funciona porque tiene formato de 24 HH:MM con cero a la izquierda
    public static function bloquesDelRango(string $desde, string $hasta): array
    {
        $bloques = [];

        foreach (config('horario.bloques') as $numero => $bloque) {
            if ($bloque['inicio'] >= $desde && $bloque['fin'] <= $hasta) {
                $bloques[] = $numero;
            }
        }

        return $bloques;
    }

    // Rango que cubre una lista de bloques: del inicio del primero al fin del último
    public static function rangoDeBloques(array $bloques): ?array
    {
        if (count($bloques) === 0) {
            return null;
        }

        $configuracion = config('horario.bloques');

        return [
            'desde' => $configuracion[min($bloques)]['inicio'],
            'hasta' => $configuracion[max($bloques)]['fin'],
        ];
    }

    // Para los formularios: por cada día, si labora y su rango. Un día sin bloques muestra el horario escolar completo.
    public function rangosPorDia(): array
    {
        $configuracion = config('horario.bloques');
        $rangos = [];

        foreach (array_keys(config('horario.dias')) as $dia) {
            $rango = self::rangoDeBloques(array_map('intval', $this->disponibilidad[(string) $dia] ?? []));

            $rangos[$dia] = [
                'activo' => $rango !== null,
                'desde' => $rango['desde'] ?? $configuracion[array_key_first($configuracion)]['inicio'],
                'hasta' => $rango['hasta'] ?? $configuracion[array_key_last($configuracion)]['fin'],
            ];
        }

        return $rangos;
    }

    // Texto corto de la disponibilidad: "Lun a Vie · 15:00 a 21:20" (o "Aún sin definir")
    public function resumenDisponibilidad(): string
    {
        $grupos = [];

        foreach ($this->rangosPorDia() as $dia => $rango) {
            if ($rango['activo']) {
                $grupos["{$rango['desde']} a {$rango['hasta']}"][] = $dia;
            }
        }

        if (count($grupos) === 0) {
            return 'Aún sin definir';
        }

        $partes = [];
        foreach ($grupos as $horario => $dias) {
            $partes[] = self::textoDeDias($dias) . ' · ' . $horario;
        }

        return implode(' | ', $partes);
    }
    // Función para crear los días de la semana "Lunes" a "Viernes", (3 o más seguidos), "Lun y Mié" (dos) o "Lun, Mié, Vie"
    private static function textoDeDias(array $dias): string
    {
        $cortos = config('horario.dias_cortos');
        $primero = $cortos[$dias[0]];
        $ultimo = $cortos[end($dias)];

        if (count($dias) >= 3 && end($dias) - $dias[0] + 1 === count($dias)) {
            return "{$primero} a {$ultimo}"; // días seguidos
        }

        if (count($dias) === 2) {
            return "{$primero} y {$ultimo}";
        }

        return implode(', ', array_map(fn ($dia) => $cortos[$dia], $dias));
    }

    // ¿Tiene clases en el horario de ese periodo? Cuentan las de grupo y las de sus ofertas de CA/FL.
    public function tieneClasesEnPeriodo(?int $idPeriodo): bool
    {
        if ($idPeriodo === null) {
            return false;
        }

        return DetalleHorarioGrupo::delPeriodo($idPeriodo)->where('id_docente', $this->id_docente)->exists();
    }

    // ¿Tiene alguna oferta de CA/FL abierta en ese periodo (aunque todavía no tenga clases)? (aviso de baja, RN-CAFL-13)
    public function tieneOfertasEnPeriodo(?int $idPeriodo): bool
    {
        return $idPeriodo !== null && $this->ofertas()->delPeriodo($idPeriodo)->exists();
    }
}
