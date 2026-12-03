<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Calificación de un alumno en una materia: una por cada parcial (1, 2 o 3) de cada periodo escolar.
 * Ojo: aquí "bloque" es el parcial, no el bloque de hora del horario.
 * No puede haber dos calificaciones del mismo alumno en la misma materia, periodo y parcial:
 * si se captura de nuevo, se actualiza la que ya existe.
 * La calificación final no se guarda: se calcula al mostrarla (promedio de los tres parciales) con la clase App\Support\Calificacion.
 */
class CalificacionAlumno extends Model
{
    // Tabla de la base de datos que representa este modelo.
    protected $table = 'calificacion_alumno';

    // La tabla llama a sus fechas fecha_registro (cuándo se creó) y fecha_modificacion (cuándo se cambió por última vez);
    // aquí se le indica a Laravel. La fecha de modificación también la actualiza la base de datos por sí sola.
    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';

    // Datos que se pueden guardar al registrar o actualizar: quién captura (docente), a quién (alumno),
    // en qué grupo, materia y periodo, el parcial (bloque) y la calificación.
    protected $fillable = ['id_docente', 'id_alumno', 'id_grupo', 'id_materia', 'id_periodo', 'bloque', 'calificacion'];

    // Tipo de cada dato al leerlo: los números de identificación y el parcial son enteros,
    // y la calificación es un número con dos decimales (la base la guarda con dos, aunque se captura con uno; por ejemplo 8.10).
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

    // Docente que capturó la calificación.
    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'id_docente', 'id_docente');
    }

    // Alumno al que pertenece la calificación.
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'id_alumno', 'id_alumno');
    }

    // Grupo en el que estaba el alumno cuando se capturó.
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'id_grupo');
    }

    // Materia que se calificó.
    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia');
    }

    // Periodo escolar al que pertenece la calificación.
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoEscolar::class, 'id_periodo');
    }
}
