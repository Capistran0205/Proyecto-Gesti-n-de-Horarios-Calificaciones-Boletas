<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Calificación de un alumno en una materia, periodo y bloque (parcial 1, 2 o 3; no es el bloque horario).
 * Única por (id_alumno, id_materia, id_periodo, bloque). La final no se guarda: se calcula con App\Support\Calificacion.
 */
class CalificacionAlumno extends Model
{
    protected $table = 'calificacion_alumno';

    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';

    protected $fillable = ['id_docente', 'id_alumno', 'id_grupo', 'id_materia', 'id_periodo', 'bloque', 'calificacion'];

    protected function casts(): array
    {
        return [
            'id_docente' => 'integer',
            'id_alumno' => 'integer',
            'id_grupo' => 'integer',
            'id_materia' => 'integer',
            'id_periodo' => 'integer',
            'bloque' => 'integer',
            'calificacion' => 'decimal:2',
        ];
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'id_docente', 'id_docente');
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'id_grupo');
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoEscolar::class, 'id_periodo');
    }
}
