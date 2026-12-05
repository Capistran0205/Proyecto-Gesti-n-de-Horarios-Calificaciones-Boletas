<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Criterio de evaluación (Plan 09, HU-11): un renglón del conjunto que el docente define por materia, periodo y bloque (1 a 3).
 * Ejemplo: "Examen", puntaje 5. La suma de los puntajes de un bloque debe ser 10 (se valida en CriteriosEvaluacionService).
 * Es compartido por todos los grupos que el docente tiene de esa materia, incluidos los de CA y FL (oferta).
 * Ojo: aquí "bloque" es el parcial (1, 2 o 3), no el bloque de hora del horario.
 */
class CriterioEvaluacion extends Model
{
    protected $table = 'criterio_evaluacion';

    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';

    protected $fillable = ['id_docente', 'id_materia', 'id_periodo', 'bloque', 'nombre', 'puntaje'];

    protected function casts(): array
    {
        return [
            'id_docente' => 'integer',
            'id_materia' => 'integer',
            'id_periodo' => 'integer',
            'bloque' => 'integer',
            'puntaje' => 'integer',
        ];
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'id_docente', 'id_docente');
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoEscolar::class, 'id_periodo');
    }

    // Puntos que los alumnos obtuvieron en este criterio
    public function calificaciones(): HasMany
    {
        return $this->hasMany(CalificacionCriterio::class, 'id_criterio');
    }
}
