<?php

namespace App\Http\Requests;

/**
 * Copiar los criterios del bloque 1 a los bloques 2 y/o 3 (Plan 09).
 * "reemplazar" es la confirmación de la ventana "se reemplazarán los criterios" cuando algún destino ya tiene criterios.
 */
class CopiarCriteriosRequest extends DocenteDeMateriaRequest
{
    public function rules(): array
    {
        return [
            'destinos' => ['required', 'array', 'min:1'],
            'destinos.*' => ['integer', 'in:2,3'],
            'reemplazar' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'destinos.required' => 'Elige el bloque 2, el bloque 3 o los dos.',
            'destinos.min' => 'Elige el bloque 2, el bloque 3 o los dos.',
            'destinos.*.in' => 'Solo se puede copiar al bloque 2 o al bloque 3.',
        ];
    }
}
