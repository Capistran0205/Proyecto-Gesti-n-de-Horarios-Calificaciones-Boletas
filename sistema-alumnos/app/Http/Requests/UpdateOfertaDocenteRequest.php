<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cambiar el docente de una oferta de CA/FL (Plan 13). Aquí solo se revisa el formato; que el docente esté activo,
 * tenga la materia y esté libre en las clases de la oferta lo revisa OfertaMateriaService::cambiarDocente.
 */
class UpdateOfertaDocenteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_docente' => ['required', 'integer', 'exists:docente,id_docente'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_docente.required' => 'Selecciona el docente.',
            'id_docente.integer' => 'El docente no es válido.',
            'id_docente.exists' => 'El docente no es válido.',
        ];
    }
}
