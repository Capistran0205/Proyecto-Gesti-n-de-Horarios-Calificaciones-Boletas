<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una clase del horario: docente + materia + salón en un día (1 lunes ... 5 viernes) y un bloque (1-7).
 * Cada clase vale 1 hora (bloque de 50 minutos).
 */
class DetalleHorarioGrupo extends Model
{
    protected $table = 'detalle_horario_grupo';

    public $timestamps = false;

    protected $fillable = ['id_horario_grupo', 'id_docente', 'id_materia', 'id_salon', 'dia_semana', 'bloque'];

    protected function casts(): array
    {
        return [
            'id_horario_grupo' => 'integer',
            'id_docente' => 'integer',
            'id_materia' => 'integer',
            'id_salon' => 'integer',
            'dia_semana' => 'integer',
            'bloque' => 'integer',
        ];
    }

    public function horario(): BelongsTo
    {
        return $this->belongsTo(HorarioGrupo::class, 'id_horario_grupo');
    }

    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'id_docente');
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia');
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class, 'id_salon');
    }

    // Filas de las cuadrículas, en orden: cada bloque de clase y, tras el bloque que corresponde, su descanso.
    // [['tipo' => 'bloque', 'clave' => 'b1', 'numero' => 1, 'inicio' => '15:00', 'fin' => '15:50'],
    //  ['tipo' => 'descanso', 'clave' => 'd3', 'inicio' => '17:30', 'fin' => '17:50'], ...]
    public static function filasDeLaCuadricula(): array
    {
        $descansos = collect(config('horario.descansos'))->keyBy('despues_del_bloque');
        $filas = [];

        foreach (config('horario.bloques') as $numero => $bloque) {
            $filas[] = ['tipo' => 'bloque', 'clave' => "b{$numero}", 'numero' => $numero, 'inicio' => $bloque['inicio'], 'fin' => $bloque['fin']];

            if ($descanso = $descansos->get($numero)) {
                $filas[] = ['tipo' => 'descanso', 'clave' => "d{$numero}", 'inicio' => $descanso['inicio'], 'fin' => $descanso['fin']];
            }
        }

        return $filas;
    }

    // Filas de las vistas de horario (vw_horario_docente / vw_horario_alumno) como cuadricula[dia][bloque] = fila (arreglo)
    public static function cuadriculaDe(iterable $filas): array
    {
        $cuadricula = [];

        foreach ($filas as $fila) {
            $cuadricula[$fila->dia_semana][$fila->bloque] = (array) $fila;
        }

        return $cuadricula;
    }

    // La clase como arreglo simple para las cuadrículas y las respuestas JSON (así la vista no consulta nada)
    public function comoCelda(): array
    {
        $this->loadMissing(['materia', 'docente.usuario', 'salon']);

        return [
            'id' => $this->id,
            'dia_semana' => $this->dia_semana,
            'bloque' => $this->bloque,
            'id_materia' => $this->id_materia,
            'materia_clave' => $this->materia->clave,
            'materia_nombre' => $this->materia->nombre,
            'id_docente' => $this->id_docente,
            'docente_nombre' => $this->docente->usuario->nombre_completo,
            'docente_corto' => mb_substr($this->docente->usuario->nombre, 0, 1) . '. ' . $this->docente->usuario->apellido_pat,
            'id_salon' => $this->id_salon,
            'salon_edificio' => $this->salon->edificio,
            'salon_descripcion' => $this->salon->descripcion,
        ];
    }

    // Clases de los grupos de un periodo (detalle → horario_grupo → grupo.id_periodo)
    public function scopeDelPeriodo(Builder $consulta, int $idPeriodo): Builder
    {
        return $consulta->whereIn('id_horario_grupo', fn ($q) => $q
            ->select('h.id')
            ->from('horario_grupo as h')
            ->join('grupo as g', 'g.id', '=', 'h.id_grupo')
            ->where('g.id_periodo', $idPeriodo));
    }

    public function scopeEnDiaBloque(Builder $consulta, int $dia, int $bloque): Builder
    {
        return $consulta->where('dia_semana', $dia)->where('bloque', $bloque);
    }

    // Clases de un grupo (el grupo puede no tener horario creado todavía)
    public function scopeDelGrupo(Builder $consulta, int $idGrupo): Builder
    {
        return $consulta->whereIn('id_horario_grupo', fn ($q) => $q
            ->select('id')
            ->from('horario_grupo')
            ->where('id_grupo', $idGrupo));
    }
}
