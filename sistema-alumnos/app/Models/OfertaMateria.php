<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\Calificacion;

/**
 * Oferta de CA/FL (Plan 13): la materia de una opción abierta en un periodo, con su docente, su cupo y su horario.
 * Un solo docente por materia y periodo (UNIQUE). Sus clases están en detalle_horario_grupo con id_oferta
 * y sus alumnos en alumno_materia (los inscribe el sistema, InscripcionAutomaticaService).
 */
class OfertaMateria extends Model
{
    // Cupo con el que se abre la oferta; solo el SuperUsuario lo amplía (RN-CAFL-07)
    public const CAPACIDAD_INICIAL = 40;

    // Tope de la columna (SMALLINT), igual que la capacidad de los grupos
    public const CAPACIDAD_MAXIMA_BD = Grupo::CAPACIDAD_MAXIMA_BD;

    protected $table = 'oferta_materia';

    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';

    protected $fillable = ['id_periodo', 'id_materia', 'id_docente', 'capacidad_max'];

    protected function casts(): array
    {
        return [
            'id_periodo' => 'integer',
            'id_materia' => 'integer',
            'id_docente' => 'integer',
            'capacidad_max' => 'integer',
        ];
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoEscolar::class, 'id_periodo');
    }

    // Materia de la opción que se ofrece (tipo 3 o 4; trae su opción con ->opcion)
    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia');
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'id_docente');
    }

    // Clases de la oferta (detalle_horario_grupo.id_oferta)
    public function clases(): HasMany
    {
        return $this->hasMany(DetalleHorarioGrupo::class, 'id_oferta');
    }

    // Alumnos inscritos: alumno_materia se une con la oferta por (id_periodo, id_materia)
    public function inscripciones(): Builder
    {
        return AlumnoMateria::where('id_periodo', $this->id_periodo)->where('id_materia', $this->id_materia);
    }

    /**
     * Alumnos activos inscritos en la oferta, listos para calificar (RN-CAFL-11): [{id, matricula, nombre, grupo}], por apellido y nombre.
     * Vienen de alumno_materia (periodo + materia) y pueden ser de varios grupos; "grupo" es su grupo vigente ("1°A") o vacío si no tiene.
     * Un alumno dado de baja no aparece.
     */
    public function alumnosParaCalificar(): array
    {
        $usuarios = User::alumnos()->activos()
            ->whereIn('id', $this->inscripciones()->select('id_alumno'))
            ->orderBy('apellido_pat')
            ->orderBy('apellido_mat')
            ->orderBy('nombre')
            ->get();

        $grupos = Alumno::gruposVigentesDe($usuarios->pluck('id')->all());

        return $usuarios->map(fn ($usuario) => [
            'id' => $usuario->id,
            'matricula' => $usuario->usuario,
            'nombre' => $usuario->nombre_completo,
            'grupo' => $grupos->get($usuario->id)?->nombre,
        ])->all();
    }

    // Cuántas calificaciones lleva capturadas de cada bloque (de alumnos activos inscritos): [1 => n, 2 => n, 3 => n]
    public function capturadasPorBloque(): array
    {
        $conteos = CalificacionAlumno::where('id_materia', $this->id_materia)
            ->where('id_periodo', $this->id_periodo)
            ->whereIn('id_alumno', User::alumnos()->activos()->whereIn('id', $this->inscripciones()->select('id_alumno'))->select('id'))
            ->groupBy('bloque')
            ->selectRaw('bloque, count(*) as total')
            ->pluck('total', 'bloque');

        $capturadas = [];
        foreach (Calificacion::BLOQUES as $bloque) {
            $capturadas[$bloque] = (int) ($conteos[$bloque] ?? 0);
        }

        return $capturadas;
    }

    // Cuántos alumnos tiene inscritos. Si la consulta trajo el conteo (inscritos_count, ver scopeConInscritos), lo usa sin consultar otra vez.
    public function totalInscritos(): int
    {
        return (int) ($this->inscritos_count ?? $this->inscripciones()->count());
    }

    // ¿Ya tiene todas las horas a la semana de su materia en el horario? Solo las ofertas completas se le ofrecen al alumno.
    // Si la consulta trajo el conteo (clases_count, ver scopeParaElegir), lo usa sin consultar otra vez.
    public function horarioCompleto(): bool
    {
        return (int) ($this->clases_count ?? $this->clases()->count()) >= $this->materia->horas_semana;
    }

    // Lugares libres (nunca baja de 0). La inscripción automática puede rebasar el cupo (RN-CAFL-06): entonces vale 0.
    public function lugaresDisponibles(): int
    {
        return max(0, $this->capacidad_max - $this->totalInscritos());
    }

    public function estaLlena(): bool
    {
        return $this->lugaresDisponibles() === 0;
    }

    // Alumnos inscritos por encima del cupo (por la inscripción automática); 0 si no lo rebasa
    public function sobrecupo(): int
    {
        return max(0, $this->totalInscritos() - $this->capacidad_max);
    }

    // Igual que los grupos: el horario se arma o cambia solo si el periodo es el vigente o uno futuro
    public function permiteEditarHorario(): bool
    {
        return $this->periodo->fecha_fin->toDateString() >= now()->toDateString();
    }

    // Celdas donde puede tener clases: el bloque reservado del semestre de su materia ([[día, bloque], ...]),
    // o null si ese semestre no tiene bloque reservado (entonces cualquier celda, con la regla RN-CAFL-16)
    public function celdasPermitidas(): ?array
    {
        return self::bloqueReservado($this->materia->semestre);
    }

    // Bloque reservado de un semestre (config/horario.php) o null si no tiene
    public static function bloqueReservado(int $semestre): ?array
    {
        return config("horario.bloque_opciones.{$semestre}");
    }

    // ¿Esa celda está dentro del bloque reservado del semestre? Falso si el semestre no tiene bloque reservado.
    public static function celdaReservada(int $semestre, int $dia, int $bloque): bool
    {
        return in_array([$dia, $bloque], self::bloqueReservado($semestre) ?? [], true);
    }

    // Filtro: ofertas de un periodo
    public function scopeDelPeriodo(Builder $consulta, int $idPeriodo): Builder
    {
        return $consulta->where('oferta_materia.id_periodo', $idPeriodo);
    }

    // Filtro: ofertas del periodo que un alumno puede elegir: de materias activas del tipo y semestre que le toca.
    // Trae ya sus inscritos, su conteo de clases y lo necesario para mostrarlas (opción, docente y clases).
    public function scopeParaElegir(Builder $consulta, int $idPeriodo, int $tipo, int $semestre): Builder
    {
        return $consulta->delPeriodo($idPeriodo)
            ->whereHas('materia', fn (Builder $q) => $q->where('tipo', $tipo)->where('semestre', $semestre)->where('estado', Materia::ESTADO_ACTIVA))
            ->conInscritos()
            ->withCount('clases')
            ->with(['materia.opcion', 'docente.usuario', 'clases']);
    }

    // Agrega a cada oferta su número de inscritos (inscritos_count) en la misma consulta
    public function scopeConInscritos(Builder $consulta): Builder
    {
        return $consulta->addSelect(['inscritos_count' => AlumnoMateria::selectRaw('count(*)')
            ->whereColumn('alumno_materia.id_periodo', 'oferta_materia.id_periodo')
            ->whereColumn('alumno_materia.id_materia', 'oferta_materia.id_materia')]);
    }
}
