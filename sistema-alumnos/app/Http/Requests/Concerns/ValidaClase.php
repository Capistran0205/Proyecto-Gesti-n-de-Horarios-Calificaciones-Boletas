<?php

namespace App\Http\Requests\Concerns;

/**
 * Reglas de formato y mensajes de la captura de una clase del horario. Las reglas de negocio
 * (materia del grupo, disponibilidad, choques, etc.) las revisa App\Services\ValidadorHorario.
 */
trait ValidaClase
{
    protected function reglasClase(): array
    {
        return [
            'id_materia' => ['required', 'integer', 'exists:materia,id'],
            'id_docente' => ['required', 'integer', 'exists:docente,id_docente'],
            'id_salon' => ['required', 'integer', 'exists:salon,id'],
        ];
    }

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
            'dia_semana.required' => 'Indica el día de la clase.',
            'dia_semana.integer' => 'El día no es válido.',
            'dia_semana.between' => 'El día debe ser de lunes (1) a viernes (5).',
            'bloque.required' => 'Indica el bloque de la clase.',
            'bloque.integer' => 'El bloque no es válido.',
            'bloque.between' => 'El bloque debe estar entre 1 y 7.',
        ];
    }
}
