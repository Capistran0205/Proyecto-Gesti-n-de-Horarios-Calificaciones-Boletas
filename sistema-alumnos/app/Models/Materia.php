<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

// Clase para representar la materia dentro del sistema y el acceso a datos del docker
class Materia extends Model
{
    // Constantes para representar el tipo de materia
    public const TIPO_TRONCO_COMUN = 1;
    public const TIPO_ESPECIALIDAD = 2;
    // Asociar descripción del tipo de materia si es de tronco común o específica de especialidad
    public const TIPOS = [
        self::TIPO_TRONCO_COMUN => 'Tronco común',
        self::TIPO_ESPECIALIDAD => 'Especialidad',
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
    protected $fillable = [
        'id_especialidad', 'id_area_disciplinar', 'nombre', 'clave',
        'horas_semana', 'tipo', 'semestre', 'estado',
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
        ];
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

    // Docentes que pueden impartir la materia (tabla docente_materia, cargada directamente en la base)
    public function docentes(): BelongsToMany
    {
        return $this->belongsToMany(Docente::class, 'docente_materia', 'id_materia', 'id_docente');
    }

    // Una materia que ya está en algún horario no se puede modificar: hay que quitarla del horario y volver a asignarla
    public function estaEnHorario(): bool
    {
        return DetalleHorarioGrupo::where('id_materia', $this->id)->exists();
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
