<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Horario de un grupo (1:1 con grupo). Es el único horario que se guarda: el horario de un docente
 * es la lista de sus clases en los grupos del periodo, no se guarda aparte.
 */
class HorarioGrupo extends Model
{
    protected $table = 'horario_grupo';

    const CREATED_AT = 'fecha_registro';
    const UPDATED_AT = 'fecha_modificacion';

    protected $fillable = ['id_grupo'];

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'id_grupo');
    }

    public function clases(): HasMany
    {
        return $this->hasMany(DetalleHorarioGrupo::class, 'id_horario_grupo');
    }
}
