<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Clase para representar la materia dentro del sistema y el acceso a datos del docker
class Materia extends Model
{
    // Constantes para representar el tipo de materia
    public const TIPO_TRONCO_COMUN = 1;
    public const TIPO_ESPECIALIDAD = 2;
    public const TIPO_CURRICULUM_AMPLIADO = 3;
    public const TIPO_FORMACION_LABORAL = 4;
    // Asociar descripción de cada tipo de materia
    public const TIPOS = [
        self::TIPO_TRONCO_COMUN => 'Tronco común',
        self::TIPO_ESPECIALIDAD => 'Especialidad',
        self::TIPO_CURRICULUM_AMPLIADO => 'Currículum ampliado',
        self::TIPO_FORMACION_LABORAL => 'Formación laboral',
    ];
    // Nombre de la clase de estilo (portal.css, ".insignia.tipo-…") con el color de la etiqueta de cada tipo en el listado:
    // tronco común naranja, especialidad verde, currículum ampliado rojo y formación laboral gris
    public const TIPOS_CLASE = [
        self::TIPO_TRONCO_COMUN => 'tronco',
        self::TIPO_ESPECIALIDAD => 'especialidad',
        self::TIPO_CURRICULUM_AMPLIADO => 'curriculum',
        self::TIPO_FORMACION_LABORAL => 'laboral',
    ];

    public const ESTADO_BAJA = 0;
    public const ESTADO_ACTIVA = 1;

    public const ESTADOS = [
        self::ESTADO_BAJA => 'De baja',
        self::ESTADO_ACTIVA => 'Activa',
    ];

    protected $table = 'materia'; // Tabla de postgre
    // Campos de fechas
    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';
    // Campos de la tabla materia
    // id_opcion: opción de CA/FL a la que pertenece (obligatoria en los tipos 3 y 4, vacía en los demás; Plan 13)
    protected $fillable = [
        'id_especialidad', 'id_area_disciplinar', 'nombre', 'clave',
        'horas_semana', 'tipo', 'semestre', 'estado', 'id_opcion',
    ];

    protected function casts(): array
    {
        // Casteo de datos enteros obtenidos de la tabla
        return [
            'id_especialidad' => 'integer',
            'id_area_disciplinar' => 'integer',
            'horas_semana' => 'integer',
            'tipo' => 'integer',
            'semestre' => 'integer',
            'estado' => 'integer',
            'id_opcion' => 'integer',
        ];
    }

    // ¿Es materia de una opción de CA/FL? (tipos 3 y 4). Estas no van en el horario del grupo sino en una oferta.
    public static function esTipoDeOpcion(int $tipo): bool
    {
        return in_array($tipo, [self::TIPO_CURRICULUM_AMPLIADO, self::TIPO_FORMACION_LABORAL], true);
    }

    // Opción de CA/FL a la que pertenece (solo tipos 3 y 4)
    public function opcion(): BelongsTo
    {
        return $this->belongsTo(OpcionCaFl::class, 'id_opcion');
    }

    // Ofertas de la materia (una por periodo como máximo)
    public function ofertas(): HasMany
    {
        return $this->hasMany(OfertaMateria::class, 'id_materia');
    }

    // Filtro: materias de opciones de CA/FL (tipos 3 y 4)
    public function scopeDeOpciones(Builder $consulta): Builder
    {
        return $consulta->whereIn('tipo', [self::TIPO_CURRICULUM_AMPLIADO, self::TIPO_FORMACION_LABORAL]);
    }

    // La clave siempre se guarda en mayúsculas y sin espacios en los extremos
    protected function clave(): Attribute
    {
        return Attribute::make(
            set: fn (?string $valor) => $valor === null ? null : mb_strtoupper(trim($valor)),
        );
    }

    // Etiquetas legibles: $materia->tipo_texto y $materia->estado_texto
    public function getTipoTextoAttribute(): string
    {
        return self::TIPOS[$this->tipo] ?? 'Sin tipo'; // El tipo de materia si es de tronco común o de especialidad
    }

    // Clase de estilo de la etiqueta del tipo (para el color en el listado): $materia->tipo_clase
    public function getTipoClaseAttribute(): string
    {
        return self::TIPOS_CLASE[$this->tipo] ?? 'laboral';
    }

    public function getEstadoTextoAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? 'Sin estado'; // En caso de tener un estado nulo o diferente a los actuales (activo = 1 y inactivo = 0), se asigna Sin estado
    }

    public function especialidad(): BelongsTo
    {
        return $this->belongsTo(Especialidad::class, 'id_especialidad'); // Relación con la especialidad de la materia
    }

    public function areaDisciplinar(): BelongsTo
    {
        return $this->belongsTo(AreaDisciplinar::class, 'id_area_disciplinar'); // Relación con el área disciplinar de la materia
    }

    // Docentes que pueden impartir la materia: los que la tienen elegida y vigente (docente_materia.estado = 1)
    public function docentes(): BelongsToMany
    {
        return $this->belongsToMany(Docente::class, 'docente_materia', 'id_materia', 'id_docente')
            ->wherePivot('estado', 1);
    }

    // Una materia que ya está en algún horario no se puede modificar: hay que quitarla del horario y volver a asignarla
    // (cuenta también las clases de las ofertas de CA/FL y las ofertas abiertas aunque aún no tengan clases)
    public function estaEnHorario(): bool
    {
        return DetalleHorarioGrupo::where('id_materia', $this->id)->exists()
            || OfertaMateria::where('id_materia', $this->id)->exists();
    }

    // Función para consulta de solo las materias que se pueden asignar a docentes y horarios (las de baja quedan fuera)
    public function scopeActivas(Builder $consulta): Builder
    {
        return $consulta->where('estado', self::ESTADO_ACTIVA); // Filtrado de materias inactivas
    }
    
    // Función para consulta de solo para las materias que se pueden asociar a un semestre del 1ro al 6to
    public function scopeDelSemestre(Builder $consulta, int $semestre): Builder
    {
        return $consulta->where('semestre', $semestre); // Filtrado de materias activas por el semestre (rango 1 a 6)
    }

    // Materias de un grupo: tronco común del semestre + las de la especialidad del grupo (5.º y 6.º).
    // Los tipos currículum ampliado y formación laboral nunca van en el horario del grupo: se dan en ofertas (Plan 13, RN-CAFL-08).
    // Las materias de CA que se imparten por grupo (Activación deportiva, Educación para la salud...) son de tronco común y sí entran.
    // No filtra por estado: combínalo con activas() donde corresponda.
    public function scopeParaGrupo(Builder $consulta, int $semestre, ?int $idEspecialidad): Builder
    {
        return $consulta->where('semestre', $semestre)->where(function (Builder $q) use ($idEspecialidad) {
            $q->where('tipo', self::TIPO_TRONCO_COMUN);

            if ($idEspecialidad) {
                $q->orWhere(fn (Builder $e) => $e
                    ->where('tipo', self::TIPO_ESPECIALIDAD)
                    ->where('id_especialidad', $idEspecialidad));
            }
        });
    }
}
