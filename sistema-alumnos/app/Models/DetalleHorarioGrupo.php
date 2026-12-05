<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Una "celda" del horario de un grupo: dice qué materia se da, quién la imparte, en qué aula, qué día y a qué hora (bloque).
// Cada clase dura 1 hora (un bloque de 50 minutos). El horario de un docente se arma juntando sus clases de todos los grupos.
/**
 * Una clase del horario: docente + materia + salón en un día (1 lunes ... 5 viernes) y un bloque (1-7).
 * Cada clase vale 1 hora (bloque de 50 minutos).
 */
class DetalleHorarioGrupo extends Model
{
    // Tabla de la base de datos donde se guardan las clases de los horarios
    protected $table = 'detalle_horario_grupo';

    // Esta tabla no guarda fecha de registro ni de modificación
    public $timestamps = false;

    // Datos de una clase: el horario al que pertenece, el docente, la materia, el aula, el día (1 lunes a 5 viernes) y el bloque (1 a 7).
    // Una clase es de un grupo (id_horario_grupo) o de una oferta de CA/FL (id_oferta), nunca de los dos (Plan 13).
    protected $fillable = ['id_horario_grupo', 'id_oferta', 'id_docente', 'id_materia', 'id_salon', 'dia_semana', 'bloque'];

    // Al leer estos datos de la base, se convierten a números enteros
    protected function casts(): array
    {
        return [
            'id_horario_grupo' => 'integer',
            'id_oferta' => 'integer',
            'id_docente' => 'integer',
            'id_materia' => 'integer',
            'id_salon' => 'integer',
            'dia_semana' => 'integer',
            'bloque' => 'integer',
        ];
    }

    // Horario (del grupo) al que pertenece la clase
    public function horario(): BelongsTo
    {
        return $this->belongsTo(HorarioGrupo::class, 'id_horario_grupo');
    }

    // Oferta de CA/FL a la que pertenece la clase (vacía en las clases de grupo)
    public function oferta(): BelongsTo
    {
        return $this->belongsTo(OfertaMateria::class, 'id_oferta');
    }

    // Relaciones que necesitan lugar_corto y ubicacion; cárgalas con ->with(DetalleHorarioGrupo::CON_UBICACION)
    public const CON_UBICACION = ['horario.grupo', 'oferta.materia.opcion'];

    // Dónde está la clase, en corto: "1°A" (grupo) o "CA Música" (oferta de CA/FL)
    public function getLugarCortoAttribute(): string
    {
        if ($this->id_oferta !== null) {
            $opcion = $this->oferta?->materia?->opcion;

            return $opcion ? "{$opcion->siglas} {$opcion->nombre}" : ($this->oferta?->materia?->nombre ?? 'CA/FL');
        }

        return $this->horario?->grupo?->nombre_grupo ?? '';
    }

    // Dónde está la clase, para los mensajes de choque: "el grupo 1°A" o "la oferta de CA Música"
    public function getUbicacionAttribute(): string
    {
        return ($this->id_oferta !== null ? 'la oferta de ' : 'el grupo ') . $this->lugar_corto;
    }

    // Docente que da la clase
    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'id_docente');
    }

    // Materia que se imparte en la clase
    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia');
    }

    // Aula donde se da la clase
    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class, 'id_salon');
    }

    // Arma las filas que se dibujan en la cuadrícula del horario, en orden: cada bloque de clase y, justo después del bloque que corresponde, su descanso.
    // Cada fila dice si es un bloque de clase o un descanso, y a qué hora empieza y termina (los horarios salen de config/horario.php).
    public static function filasDeLaCuadricula(): array
    {
        // Los descansos de la configuración, ordenados por el bloque después del cual ocurren
        $descansos = collect(config('horario.descansos'))->keyBy('despues_del_bloque');
        $filas = [];

        // Se recorre cada bloque de clase; si después de él hay un descanso, se agrega justo a continuación
        foreach (config('horario.bloques') as $numero => $bloque) {
            $filas[] = ['tipo' => 'bloque', 'clave' => "b{$numero}", 'numero' => $numero, 'inicio' => $bloque['inicio'], 'fin' => $bloque['fin']];

            if ($descanso = $descansos->get($numero)) {
                $filas[] = ['tipo' => 'descanso', 'clave' => "d{$numero}", 'inicio' => $descanso['inicio'], 'fin' => $descanso['fin']];
            }
        }

        return $filas;
    }

    // Ordena las clases leídas de las vistas de la base de datos (vw_horario_docente y vw_horario_alumno) en una tabla: para cada día y cada bloque queda la clase que toca, o nada si no hay.
    // Así la pantalla puede buscar rápido "¿qué clase hay el martes en el bloque 3?".
    public static function cuadriculaDe(iterable $filas): array
    {
        $cuadricula = [];

        foreach ($filas as $fila) {
            // Cada clase se guarda en su día y su bloque
            $cuadricula[$fila->dia_semana][$fila->bloque] = (array) $fila;
        }

        return $cuadricula;
    }

    // Convierte la clase en un conjunto de datos listo para mostrarse en la cuadrícula y para enviarse a la pantalla (JSON): materia, docente, aula, día y bloque.
    // Así la pantalla no tiene que consultar nada más.
    public function comoCelda(): array
    {
        // Carga la materia, el docente (con su cuenta) y el aula, solo si todavía no se habían cargado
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
            // Nombre corto para la celda: inicial del nombre y apellido paterno, por ejemplo "A. López"
            'docente_corto' => mb_substr($this->docente->usuario->nombre, 0, 1) . '. ' . $this->docente->usuario->apellido_pat,
            'id_salon' => $this->id_salon,
            'salon_edificio' => $this->salon->edificio,
            'salon_descripcion' => $this->salon->descripcion,
        ];
    }

    // Filtro: clases de todos los grupos de un periodo escolar (se busca desde la clase hasta su horario, su grupo y el periodo del grupo)
    // y de todas las ofertas de CA/FL del periodo (Plan 13).
    // Sirve para detectar choques de docente o de aula y para contar las horas del docente en el periodo.
    public function scopeDelPeriodo(Builder $consulta, int $idPeriodo): Builder
    {
        // Entre paréntesis, para que el "o" no se mezcle con los demás filtros de la consulta
        return $consulta->where(fn (Builder $q) => $q
            ->whereIn('id_horario_grupo', fn ($s) => $s
                ->select('h.id')
                ->from('horario_grupo as h')
                ->join('grupo as g', 'g.id', '=', 'h.id_grupo')
                ->where('g.id_periodo', $idPeriodo))
            ->orWhereIn('id_oferta', fn ($s) => $s
                ->select('id')
                ->from('oferta_materia')
                ->where('id_periodo', $idPeriodo)));
    }

    // Filtro: clases de una oferta de CA/FL
    public function scopeDeLaOferta(Builder $consulta, int $idOferta): Builder
    {
        return $consulta->where('id_oferta', $idOferta);
    }

    // Filtro: clases de otros grupos y de ofertas (todo lo que no sea del horario dado). Con "!=" solo, las clases de oferta
    // (id_horario_grupo vacío) quedarían fuera, porque en SQL NULL != x no es verdadero.
    public function scopeFueraDelHorario(Builder $consulta, int $idHorario): Builder
    {
        return $consulta->where(fn (Builder $q) => $q->whereNull('id_horario_grupo')->orWhere('id_horario_grupo', '!=', $idHorario));
    }

    // Filtro: clases de un día y una hora (bloque) concretos
    public function scopeEnDiaBloque(Builder $consulta, int $dia, int $bloque): Builder
    {
        return $consulta->where('dia_semana', $dia)->where('bloque', $bloque);
    }

    // Filtro: clases de un grupo. Si el grupo todavía no tiene horario, no devuelve ninguna.
    public function scopeDelGrupo(Builder $consulta, int $idGrupo): Builder
    {
        return $consulta->whereIn('id_horario_grupo', fn ($q) => $q
            ->select('id')
            ->from('horario_grupo')
            ->where('id_grupo', $idGrupo));
    }
}
