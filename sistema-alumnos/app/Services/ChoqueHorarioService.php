<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\OfertaMateria;

/**
 * Choques entre las clases de una oferta de CA/FL y el horario que el alumno ya tiene en el periodo (RN-CAFL-09).
 * Compara contra la vista vw_horario_alumno_completo: su grupo y las ofertas en que ya está inscrito.
 */
class ChoqueHorarioService
{
    public function __construct(private ValidadorHorario $validador)
    {
    }

    /**
     * Devuelve un texto por cada clase de la oferta que cae en una celda donde el alumno ya tiene clase,
     * por ejemplo "lunes de 17:50 a 18:40 (Matemáticas I)". Si no hay choques, devuelve [].
     */
    public function choques(Alumno $alumno, OfertaMateria $oferta): array
    {
        // Celdas ocupadas del alumno ("día-bloque" => materia), sin contar las clases de esta misma oferta
        $ocupadas = $alumno->clasesDelPeriodo($oferta->id_periodo)
            ->reject(fn ($clase) => $clase->id_oferta === $oferta->id)
            ->mapWithKeys(fn ($clase) => ["{$clase->dia_semana}-{$clase->bloque}" => $clase->materia_nombre]);

        $choques = [];

        foreach ($oferta->clases->sortBy(['dia_semana', 'bloque']) as $clase) {
            $materia = $ocupadas->get("{$clase->dia_semana}-{$clase->bloque}");

            if ($materia !== null) {
                $choques[] = $this->validador->textoDiaBloque($clase->dia_semana, $clase->bloque) . " ({$materia})";
            }
        }

        return $choques;
    }
}
