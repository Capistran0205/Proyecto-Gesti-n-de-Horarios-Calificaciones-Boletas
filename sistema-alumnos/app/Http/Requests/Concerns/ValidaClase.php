<?php

namespace App\Http\Requests\Concerns;

use App\Models\Grupo;

// Reglas del formulario de una clase del horario: que la materia, el docente y el aula existan y lleguen en el formato correcto.
// Que la clase sea posible (sin choques, con el docente disponible, etc.) lo revisa el servicio ValidadorHorario.
/**
 * Reglas de formato y mensajes de la captura de una clase del horario. Las reglas de negocio
 * (materia del grupo, disponibilidad, choques, etc.) las revisa App\Services\ValidadorHorario.
 */
trait ValidaClase
{
    // Reglas de los tres datos que se eligen en el panel de captura: materia, docente y aula (el día y el bloque se agregan en StoreClaseRequest).
    // Si el grupo tiene aula fija, el aula ya no se elige: se toma la del grupo y lo que llegue se ignora (ver ClaseHorarioController).
    protected function reglasClase(): array
    {
        $grupo = $this->route('grupo');
        $aulaFija = $grupo instanceof Grupo && $grupo->tieneAulaFija();

        return [
            'id_materia' => ['required', 'integer', 'exists:materia,id'], // Obligatoria, un número, y debe ser una materia que exista
            'id_docente' => ['required', 'integer', 'exists:docente,id_docente'], // Obligatorio y debe ser un docente que exista
            // Obligatoria y debe ser un aula que exista, salvo en los grupos con aula fija (no se envía)
            'id_salon' => $aulaFija ? ['nullable'] : ['required', 'integer', 'exists:salon,id'],
        ];
    }

    // Textos que se muestran cuando un dato no cumple una regla (cada mensaje explica qué hay que corregir).
    // Incluye los del día y el bloque, que solo se piden al agregar una clase nueva.
    protected function mensajesClase(): array
    {
        return [
            'id_materia.required' => 'Selecciona la materia.',
            'id_materia.integer' => 'La materia no es válida.',
            'id_materia.exists' => 'La materia seleccionada no existe.',
            'id_docente.required' => 'Selecciona el docente.',
            'id_docente.integer' => 'El docente no es válido.',
            'id_docente.exists' => 'El docente seleccionado no existe.',
            'id_salon.required' => 'Selecciona el aula.',
            'id_salon.integer' => 'El aula no es válida.',
            'id_salon.exists' => 'El aula seleccionada no existe.',
            // Día (de lunes a viernes) y bloque (del 1 al 7) de la celda
            'dia_semana.required' => 'Indica el día de la clase.',
            'dia_semana.integer' => 'El día no es válido.',
            'dia_semana.between' => 'El día debe ser de lunes (1) a viernes (5).',
            'bloque.required' => 'Indica el bloque de la clase.',
            'bloque.integer' => 'El bloque no es válido.',
            'bloque.between' => 'El bloque debe estar entre 1 y 7.',
        ];
    }
}
