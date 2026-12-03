<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Horario de un grupo: la "hoja" donde se guardan todas las clases de la semana de ese grupo.
// Cada grupo tiene un solo horario.
/**
 * Horario de un grupo (1:1 con grupo). Es el único horario que se guarda: el horario de un docente
 * es la lista de sus clases en los grupos del periodo, no se guarda aparte.
 */
class HorarioGrupo extends Model
{
    // Tabla de la base de datos donde se guardan los horarios de los grupos
    protected $table = 'horario_grupo';

    // Columnas donde se guarda la fecha de registro y la de la última modificación (esta última la actualiza la propia base de datos)
    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';

    // Solo se llena el grupo al que pertenece el horario; las clases se guardan aparte, en DetalleHorarioGrupo
    protected $fillable = ['id_grupo'];

    // Grupo al que pertenece este horario
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'id_grupo');
    }

    // Todas las clases (materia, docente y aula, en un día y una hora) que forman este horario
    public function clases(): HasMany
    {
        return $this->hasMany(DetalleHorarioGrupo::class, 'id_horario_grupo');
    }
}
