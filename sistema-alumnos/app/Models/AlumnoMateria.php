<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inscripción de un alumno en la oferta de su opción de CA/FL en un periodo (Plan 13).
 * La crea el sistema (InscripcionAutomaticaService); el alumno no la edita. El historial se conserva al pasar de semestre (RN-CAFL-14).
 */
class AlumnoMateria extends Model
{
    protected $table = 'alumno_materia';

    // Solo guarda la fecha de registro
    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = null;

    protected $fillable = ['id_alumno', 'id_periodo', 'id_materia'];

    protected function casts(): array
    {
        return [
            'id_alumno' => 'integer',
            'id_periodo' => 'integer',
            'id_materia' => 'integer',
        ];
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno');
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoEscolar::class, 'id_periodo');
    }

    // Oferta en la que está inscrito (se une por periodo y materia)
    public function oferta(): ?OfertaMateria
    {
        return OfertaMateria::where('id_periodo', $this->id_periodo)->where('id_materia', $this->id_materia)->first();
    }
}
