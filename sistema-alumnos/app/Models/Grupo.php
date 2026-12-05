<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Un grupo reúne a los alumnos de un mismo semestre y letra dentro de un periodo escolar (por ejemplo, 3°A).
// Aquí están sus datos, su cupo, su horario y los alumnos inscritos.
/**
 * Grupo = periodo + semestre + letra (único por periodo). Los de 5.º y 6.º llevan especialidad.
 * El administrador crea grupos con capacidad de 40; solo el SuperUsuario la modifica (HU-06).
 * Su horario (HU-07/HU-08) vive en HorarioGrupo; mientras tenga clases, el semestre y la especialidad no cambian.
 */
class Grupo extends Model
{
    // Capacidad con la que el administrador crea cada grupo (40 alumnos). Solo el SuperUsuario puede cambiarla después.
    public const CAPACIDAD_INICIAL = 40;

    // Capacidad más grande que acepta la base de datos (32767). Es un límite técnico, no una regla de la escuela.
    public const CAPACIDAD_MAXIMA_BD = 32767;

    // Tabla de la base de datos donde se guardan los grupos
    protected $table = 'grupo';

    // Columnas donde se guarda cuándo se creó el grupo y cuándo se modificó por última vez
    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';

    // Datos que se pueden llenar al registrar o modificar un grupo
    // (id_salon es el aula fija del grupo en el periodo; los grupos anteriores a ese cambio la tienen vacía)
    protected $fillable = ['id_especialidad', 'id_periodo', 'semestre', 'letra', 'capacidad_max', 'id_salon'];

    // Al leer estos datos de la base, se convierten a números enteros
    protected function casts(): array
    {
        return [
            'id_especialidad' => 'integer',
            'id_periodo' => 'integer',
            'semestre' => 'integer',
            'capacidad_max' => 'integer',
            'id_salon' => 'integer',
        ];
    }

    // Aula fija del grupo durante todo el periodo (vacía en los grupos anteriores, cuya aula va por clase)
    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class, 'id_salon');
    }

    // ¿El grupo tiene aula fija? Si la tiene, todas sus clases se dan en ella; si no (grupos anteriores), cada clase lleva su aula.
    public function tieneAulaFija(): bool
    {
        return $this->id_salon !== null;
    }

    /**
     * Cambia el aula fija del grupo y mueve todas sus clases a la nueva aula, en una sola transacción.
     * Si en alguna hora del grupo la nueva aula ya está ocupada por otro grupo del periodo, no cambia nada y devuelve los choques:
     * [['grupo' => '1°B', 'dia' => 2, 'bloque' => 3], ...]. Devuelve [] si el cambio se hizo.
     * Bloquea primero el horario del grupo y luego el aula (el mismo orden que la captura manual y la generación automática).
     */
    public function cambiarAula(int $idSalon): array
    {
        return DB::transaction(function () use ($idSalon) {
            DB::table('horario_grupo')->insertOrIgnore(['id_grupo' => $this->id]);
            $horario = HorarioGrupo::where('id_grupo', $this->id)->lockForUpdate()->firstOrFail();
            Salon::whereKey($idSalon)->lockForUpdate()->first();

            // Horas del grupo y clases de OTROS grupos (o de ofertas de CA/FL) del periodo en la aula nueva en esas mismas horas
            $choques = DetalleHorarioGrupo::delPeriodo($this->id_periodo)
                ->where('id_salon', $idSalon)
                ->fueraDelHorario($horario->id)
                ->whereExists(fn ($q) => $q->select(DB::raw(1))
                    ->from('detalle_horario_grupo as propia')
                    ->where('propia.id_horario_grupo', $horario->id)
                    ->whereColumn('propia.dia_semana', 'detalle_horario_grupo.dia_semana')
                    ->whereColumn('propia.bloque', 'detalle_horario_grupo.bloque'))
                ->with(DetalleHorarioGrupo::CON_UBICACION)
                ->orderBy('dia_semana')
                ->orderBy('bloque')
                ->get()
                ->map(fn ($clase) => ['grupo' => $clase->lugar_corto, 'dia' => $clase->dia_semana, 'bloque' => $clase->bloque])
                ->all();

            if ($choques !== []) {
                return $choques;
            }

            DetalleHorarioGrupo::where('id_horario_grupo', $horario->id)->update(['id_salon' => $idSalon]);
            $this->update(['id_salon' => $idSalon]);

            return [];
        });
    }

    // Celdas reservadas para las opciones de CA/FL en el semestre del grupo ([[día, bloque], ...]; vacío si el semestre no tiene).
    // El horario del grupo no las usa: ni la captura manual ni la generación automática (Plan 13, RN-CAFL-17).
    public function celdasReservadas(): array
    {
        return OfertaMateria::bloqueReservado($this->semestre) ?? [];
    }

    // Periodo escolar al que pertenece el grupo
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoEscolar::class, 'id_periodo');
    }

    // Especialidad del grupo. Solo la tienen los grupos de 5.º y 6.º semestre; en los demás queda vacía
    public function especialidad(): BelongsTo
    {
        return $this->belongsTo(Especialidad::class, 'id_especialidad');
    }

    // Alumnos inscritos en el grupo (la lista se guarda en la tabla detalle_grupo).
    // Quitar a un alumno solo borra su asignación al grupo, no su cuenta.
    public function alumnos(): BelongsToMany
    {
        return $this->belongsToMany(Alumno::class, 'detalle_grupo', 'id_grupo', 'id_alumno');
    }

    // Horario del grupo (uno por grupo): ahí están todas sus clases de la semana
    public function horario(): HasOne
    {
        return $this->hasOne(HorarioGrupo::class, 'id_grupo');
    }

    // ¿El grupo ya tiene alguna clase en su horario? Si la tiene, ya no se puede cambiar su semestre ni su especialidad,
    // porque las materias del horario dependen de ellos.
    public function tieneClases(): bool
    {
        return DetalleHorarioGrupo::delGrupo($this->id)->exists();
    }

    // Clases del grupo tal como las ve el alumno (con el nombre del docente y el aula), ordenadas por día y bloque.
    // Se leen de una vista de la base de datos (vw_horario_alumno).
    public function clasesParaAlumno(): Collection
    {
        return DB::table('vw_horario_alumno')
            ->where('id_grupo', $this->id)
            ->orderBy('dia_semana')
            ->orderBy('bloque')
            ->get();
    }

    // El horario solo se puede armar o modificar si el periodo del grupo es el vigente o uno futuro.
    // Si el periodo ya terminó, el horario solo se consulta (es la misma regla que para asignar alumnos).
    public function permiteEditarHorario(): bool
    {
        return $this->permiteAsignarAlumnos();
    }

    // Filtro: grupos de un periodo escolar
    public function scopeDelPeriodo(Builder $consulta, int $idPeriodo): Builder
    {
        return $consulta->where('id_periodo', $idPeriodo);
    }

    // Filtro de orden: primero por semestre y luego por letra (1°A, 1°B, 2°A...)
    public function scopeOrdenados(Builder $consulta): Builder
    {
        return $consulta->orderBy('semestre')->orderBy('letra');
    }

    // Letras que puede tener un grupo: de la A a la Z (la base de datos también lo exige).
    public static function letras(): array
    {
        return range('A', 'Z');
    }

    // Nombre del grupo como se muestra en pantalla: semestre, el símbolo ° y la letra, por ejemplo "5°A".
    // Se usa así: $grupo->nombre_grupo
    public function getNombreGrupoAttribute(): string
    {
        return Alumno::nombreGrupo($this->semestre, $this->letra);
    }

    // ¿Es un grupo de especialidad? Lo son los de 5.º y 6.º semestre, y solo ellos llevan especialidad (la base de datos también lo exige).
    public function esDeEspecialidad(): bool
    {
        return Alumno::semestreRequiereEspecialidad($this->semestre);
    }

    // Cuántos alumnos tiene el grupo. Si el grupo ya se cargó junto con su conteo de alumnos (útil en listas largas), usa ese número y se ahorra una consulta;
    // si no, los cuenta en la base de datos.
    public function totalInscritos(): int
    {
        return (int) ($this->alumnos_count ?? $this->alumnos()->count());
    }

    // Lugares libres: la capacidad menos los alumnos inscritos (nunca baja de 0)
    public function lugaresDisponibles(): int
    {
        return max(0, $this->capacidad_max - $this->totalInscritos());
    }

    // ¿Ya no quedan lugares?
    public function estaLleno(): bool
    {
        return $this->lugaresDisponibles() === 0;
    }

    // Solo se pueden asignar o quitar alumnos si el periodo del grupo es el vigente o uno futuro (es decir, si todavía no termina).
    // Esto es porque el semestre que se guarda del alumno es el actual, no el de periodos pasados.
    public function permiteAsignarAlumnos(): bool
    {
        return $this->periodo->fecha_fin->toDateString() >= now()->toDateString();
    }

    // Cuentas de los alumnos inscritos en el grupo, ordenadas por apellido y nombre (para la pantalla de detalle del grupo).
    public function usuariosInscritos(): Builder
    {
        return User::alumnos()
            ->with('alumno')
            ->whereIn('id', fn ($q) => $q->select('id_alumno')->from('detalle_grupo')->where('id_grupo', $this->id))
            ->orderBy('apellido_pat')
            ->orderBy('apellido_mat')
            ->orderBy('nombre');
    }

    // Alumnos que se pueden asignar a este grupo: activos, del mismo semestre (y de la misma especialidad en 5.º y 6.º)
    // y que todavía no tengan grupo en este periodo.
    public function alumnosElegibles(): Builder
    {
        return User::alumnos()
            ->activos()
            ->with('alumno.especialidad')
            // Mismo semestre que el grupo y, si es de especialidad, la misma especialidad
            ->whereHas('alumno', function ($q) {
                $q->where('semestre', $this->semestre);

                if ($this->esDeEspecialidad()) {
                    $q->where('id_especialidad', $this->id_especialidad);
                }
            })
            // Se descartan los alumnos que ya están en algún grupo de este periodo (un alumno solo puede estar en un grupo por periodo)
            ->whereNotIn('id', fn ($q) => $q->select('d.id_alumno')
                ->from('detalle_grupo as d')
                ->join('grupo as g', 'g.id', '=', 'd.id_grupo')
                ->where('g.id_periodo', $this->id_periodo))
            ->orderBy('apellido_pat')
            ->orderBy('apellido_mat')
            ->orderBy('nombre');
    }
}