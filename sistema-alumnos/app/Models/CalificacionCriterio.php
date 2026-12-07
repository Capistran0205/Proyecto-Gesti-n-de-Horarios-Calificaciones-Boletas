<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Puntos que un alumno obtuvo en un criterio de evaluación (Plan 09, HU-11), de 0 al puntaje del criterio y con un decimal.
 * La suma de los puntos del bloque (con piso de 5) es lo que se guarda en calificacion_alumno.
 * Un alumno solo tiene una fila por criterio: si se captura de nuevo, se actualiza.
 */
class CalificacionCriterio extends Model
{
    protected $table = 'calificacion_criterio';

    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';

    protected $fillable = ['id_criterio', 'id_alumno', 'puntaje_obtenido'];

    protected function casts(): array
    {
        return [
            'id_criterio' => 'integer',
            'id_alumno' => 'integer',
            'puntaje_obtenido' => 'decimal:1',
        ];
    }

    public function criterio(): BelongsTo
    {
        return $this->belongsTo(CriterioEvaluacion::class, 'id_criterio');
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }
}
