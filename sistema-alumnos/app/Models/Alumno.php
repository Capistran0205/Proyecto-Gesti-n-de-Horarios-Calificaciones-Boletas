<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Datos propios del alumno: CURP, NSS, año de ingreso, semestre y especialidad.
// Sus datos de acceso (matrícula, correo y contraseña) están en la tabla de usuarios y se conectan con el modelo User.
class Alumno extends Model
{
    // Formato válido de la CURP y del NSS. Son los mismos que revisa la base de datos al guardar
    // (la CURP se define una sola vez, en el modelo Administrador, y aquí se reutiliza).
    public const REGEX_CURP = Administrador::REGEX_CURP;
    // El NSS (número de seguro social) debe tener exactamente 11 números
    public const REGEX_NSS = '/^[0-9]{11}$/';

    // El bachillerato tiene 6 semestres
    public const SEMESTRE_MINIMO = 1;
    public const SEMESTRE_MAXIMO = 6;
    // Desde este semestre el alumno cursa una especialidad
    public const SEMESTRE_INICIO_ESPECIALIDAD = 5;

    // Años permitidos para el año de ingreso (la generación del alumno)
    public const ANIO_INGRESO_MINIMO = 2000;
    public const ANIO_INGRESO_MAXIMO = 2100;

    // Tabla de la base de datos donde se guardan los datos del alumno
    protected $table = 'alumno';

    // El identificador del alumno es el mismo número que el de su usuario (no se crea uno nuevo)
    protected $primaryKey = 'id_alumno';

    // Ese número no se asigna solo: viene del usuario al que pertenece el alumno
    public $incrementing = false;

    // Esta tabla no guarda fecha de registro ni de modificación
    public $timestamps = false;

    // Datos que se pueden llenar al registrar o modificar un alumno.
    // id_opcion_ca e id_opcion_fl (su CA y su FL, Plan 13) no están aquí: solo las cambian la elección del alumno y la corrección del administrador.
    protected $fillable = ['id_alumno', 'id_especialidad', 'curp', 'nss', 'anio_ingreso', 'semestre'];

    // Al leer estos datos de la base, se convierten a números enteros
    protected function casts(): array
    {
        return [
            'id_especialidad' => 'integer',
            'anio_ingreso' => 'integer',
            'semestre' => 'integer',
            'id_opcion_ca' => 'integer',
            'id_opcion_fl' => 'integer',
        ];
    }

    // Opción de Currículum Ampliado elegida (una para toda su estancia; se elige en 1.º)
    public function opcionCa(): BelongsTo
    {
        return $this->belongsTo(OpcionCaFl::class, 'id_opcion_ca');
    }

    // Opción de Formación Laboral elegida (una para toda su estancia; se elige desde 3.º)
    public function opcionFl(): BelongsTo
    {
        return $this->belongsTo(OpcionCaFl::class, 'id_opcion_fl');
    }

    // Inscripciones en ofertas de CA/FL, de todos los periodos
    public function inscripcionesOpcion(): HasMany
    {
        return $this->hasMany(AlumnoMateria::class, 'id_alumno', 'id_alumno');
    }

    // Tipo de opción que le toca elegir ahora (OpcionCaFl::TIPO_CA o TIPO_FL): la CA en 1.º y la FL en 3.º, solo si todavía no la tiene.
    // Devuelve null si no le toca elegir nada (RN-CAFL-03: después, solo el administrador la registra o corrige).
    public function tipoPorElegir(): ?int
    {
        foreach ([OpcionCaFl::TIPO_CA => 'id_opcion_ca', OpcionCaFl::TIPO_FL => 'id_opcion_fl'] as $tipo => $columna) {
            if ($this->semestre === OpcionCaFl::SEMESTRES[$tipo][0] && $this->{$columna} === null) {
                return $tipo;
            }
        }

        return null;
    }

    // Opción que el alumno tiene registrada de un tipo (CA o FL), o null si todavía no la tiene
    public function opcionDeTipo(int $tipo): ?OpcionCaFl
    {
        return $tipo === OpcionCaFl::TIPO_CA ? $this->opcionCa : $this->opcionFl;
    }

    // ¿Su semestre permite tener una opción de ese tipo? La CA desde 1.º y la FL desde 3.º (mismo límite que el CHECK ck_alumno_fl_semestre)
    public function puedeTenerOpcion(int $tipo): bool
    {
        return $this->semestre >= OpcionCaFl::SEMESTRES[$tipo][0];
    }

    // ¿Ya tiene calificaciones en alguna materia de la opción que tiene registrada de ese tipo (de cualquier periodo)?
    // Si las tiene, el administrador ya no puede cambiarla ni quitarla (RN-CAFL-10). Sin opción registrada, devuelve falso.
    public function tieneCalificacionesEnOpcion(int $tipo): bool
    {
        $idOpcion = $tipo === OpcionCaFl::TIPO_CA ? $this->id_opcion_ca : $this->id_opcion_fl;

        if ($idOpcion === null) {
            return false;
        }

        return $this->calificaciones()
            ->whereIn('id_materia', Materia::where('id_opcion', $idOpcion)->select('id'))
            ->exists();
    }

    // Todas las clases del alumno en un periodo: las de su grupo y las de sus opciones de CA/FL, ordenadas por día y bloque.
    // Se leen de la vista vw_horario_alumno_completo; las de una opción traen id_oferta, las del grupo traen id_grupo.
    public function clasesDelPeriodo(int $idPeriodo): Collection
    {
        return DB::table('vw_horario_alumno_completo')
            ->where('id_alumno', $this->id_alumno)
            ->where('id_periodo', $idPeriodo)
            ->orderBy('dia_semana')
            ->orderBy('bloque')
            ->get();
    }

    // Todas las calificaciones capturadas del alumno (de cualquier materia, parcial y periodo)
    public function calificaciones(): HasMany
    {
        return $this->hasMany(CalificacionAlumno::class, 'id_alumno', 'id_alumno');
    }

    /**
     * Calificaciones capturadas del alumno en un periodo, agrupadas por materia:
     * [id_materia => [1 => 8.1, 2 => 9.0, 3 => 7.5]]. Los parciales sin capturar no aparecen.
     * La usan "Mis calificaciones" y la boleta, a través del servicio CalificacionesDelAlumno.
     */
    public function calificacionesDelPeriodo(int $idPeriodo): array
    {
        return $this->calificaciones()
            ->where('id_periodo', $idPeriodo)
            ->get(['id_materia', 'bloque', 'calificacion'])
            ->groupBy('id_materia')
            ->map(fn ($filas) => $filas->mapWithKeys(fn ($fila) => [(int) $fila->bloque => (float) $fila->calificacion])
                ->sortKeys()
                ->all())
            ->all();
    }

    // Datos de acceso del alumno (matrícula, correo, contraseña): vienen de la tabla de usuarios
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_alumno');
    }

    // Especialidad que cursa. Solo la tiene desde 5.º semestre; antes queda vacía
    public function especialidad(): BelongsTo
    {
        return $this->belongsTo(Especialidad::class, 'id_especialidad');
    }

    // Grupos del alumno a lo largo de los periodos (detalle_grupo)
    public function grupos(): BelongsToMany
    {
        return $this->belongsToMany(Grupo::class, 'detalle_grupo', 'id_alumno', 'id_grupo');
    }

    // Funciones para saber en qué grupo está el alumno. "Vigente" quiere decir el periodo escolar que está en curso
    // (el que devuelve PeriodoEscolar::vigente()). Los grupos se leen de las tablas grupo y detalle_grupo.

    // Nombre en pantalla del grupo: "3°E"
    public static function nombreGrupo(int $semestre, string $letra): string
    {
        return "{$semestre}°{$letra}";
    }

    // Grupos del periodo vigente, para el filtro del listado: objetos {id, nombre}
    public static function gruposDelPeriodoVigente(): Collection
    {
        // Periodo escolar que está en curso
        $idPeriodo = PeriodoEscolar::vigente()?->id;

        // Si no hay ningún periodo registrado, no hay grupos que mostrar
        if ($idPeriodo === null) {
            return collect();
        }

        // Busca los grupos de ese periodo (ordenados por semestre y letra) y les pone su nombre, por ejemplo "3°E"
        return DB::table('grupo')
            ->where('id_periodo', $idPeriodo)
            ->orderBy('semestre')
            ->orderBy('letra')
            ->get(['id', 'semestre', 'letra'])
            ->map(fn ($grupo) => (object) ['id' => $grupo->id, 'nombre' => self::nombreGrupo($grupo->semestre, $grupo->letra)]);
    }

    // Grupo vigente de varios alumnos en una sola consulta: [id_alumno => {id, nombre}]. Quien no aparece no tiene grupo.
    public static function gruposVigentesDe(array $idsAlumno): Collection
    {
        // Periodo escolar que está en curso
        $idPeriodo = PeriodoEscolar::vigente()?->id;

        // Sin periodo en curso o sin alumnos en la lista, no hay nada que buscar
        if ($idPeriodo === null || count($idsAlumno) === 0) {
            return collect();
        }

        // Una sola búsqueda para todos los alumnos de la lista (más rápido que buscar uno por uno):
        // une a cada alumno con su grupo de este periodo
        return DB::table('detalle_grupo as d')
            ->join('grupo as g', 'g.id', '=', 'd.id_grupo')
            ->where('g.id_periodo', $idPeriodo)
            ->whereIn('d.id_alumno', $idsAlumno)
            ->get(['d.id_alumno', 'g.id', 'g.semestre', 'g.letra'])
            ->mapWithKeys(fn ($fila) => [
                $fila->id_alumno => (object) ['id' => $fila->id, 'nombre' => self::nombreGrupo($fila->semestre, $fila->letra)],
            ]);
    }

    // Grupo del alumno en el periodo vigente ({id, nombre}) o null si no tiene
    public function grupoVigente(): ?object
    {
        return self::gruposVigentesDe([$this->id_alumno])->get($this->id_alumno);
    }

    // Grupo del periodo vigente como modelo, con especialidad y periodo cargados (para "Mi horario"); null si no tiene
    public function grupoVigenteConDatos(): ?Grupo
    {
        $grupo = $this->grupoVigente();

        return $grupo ? Grupo::with(['especialidad', 'periodo'])->find($grupo->id) : null;
    }

    // Lo saca del grupo del periodo vigente (borra solo esa asignación; periodos anteriores y calificaciones se conservan)
    public function salirDelGrupoVigente(): int
    {
        // Periodo escolar que está en curso
        $idPeriodo = PeriodoEscolar::vigente()?->id;

        // Sin periodo en curso no hay grupo del cual salir
        if ($idPeriodo === null) {
            return 0;
        }

        // Borra solo la asignación a un grupo de este periodo; los grupos de periodos pasados no se tocan.
        // Devuelve cuántas asignaciones borró (0 si el alumno no tenía grupo)
        return DB::table('detalle_grupo')
            ->where('id_alumno', $this->id_alumno)
            ->whereIn('id_grupo', fn ($consulta) => $consulta->select('id')->from('grupo')->where('id_periodo', $idPeriodo))
            ->delete();
    }

    // En 5.º y 6.º la especialidad es obligatoria; en 1.º a 4.º no existe (CHECK ck_alumno_especialidad)
    public static function semestreRequiereEspecialidad(int $semestre): bool
    {
        return $semestre >= self::SEMESTRE_INICIO_ESPECIALIDAD;
    }

    // Etiqueta legible: "3.º semestre"
    public function getSemestreTextoAttribute(): string
    {
        return "{$this->semestre}.º semestre";
    }
}