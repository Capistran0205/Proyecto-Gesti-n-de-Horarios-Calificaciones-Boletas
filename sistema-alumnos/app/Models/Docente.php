<?php

namespace App\Models;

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

    // Materias que el docente puede impartir. Se cargan directamente en la base (docente_materia);
    // la aplicación solo las lee.
    public function materias(): BelongsToMany
    {
        return $this->belongsToMany(Materia::class, 'docente_materia', 'id_docente', 'id_materia');
    }

    // Clases del docente en todos los grupos (usa ->delPeriodo($id) para limitarlas a un periodo)
    public function clases(): HasMany
    {
        return $this->hasMany(DetalleHorarioGrupo::class, 'id_docente', 'id_docente');
    }

    // Clases del docente en un periodo, leídas de la vista vw_horario_docente (con materia, grupo y aula), por día y bloque
    public function clasesDelPeriodo(int $idPeriodo): Collection
    {
        return DB::table('vw_horario_docente')
            ->where('id_docente', $this->id_docente)
            ->where('id_periodo', $idPeriodo)
            ->orderBy('dia_semana')
            ->orderBy('bloque')
            ->get();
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
        $clases = $this->clasesDelPeriodo($idPeriodo);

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

    // Función para obtener las clases en el horario de ese periodo (consulta directa: el modelo de clases llega con los horarios)
    public function tieneClasesEnPeriodo(?int $idPeriodo): bool
    {
        if ($idPeriodo === null) {
            return false;
        }

        return DB::table('detalle_horario_grupo as d')
            ->join('horario_grupo as h', 'h.id', '=', 'd.id_horario_grupo')
            ->join('grupo as g', 'g.id', '=', 'h.id_grupo')
            ->where('d.id_docente', $this->id_docente)
            ->where('g.id_periodo', $idPeriodo)
            ->exists();
    }
}
