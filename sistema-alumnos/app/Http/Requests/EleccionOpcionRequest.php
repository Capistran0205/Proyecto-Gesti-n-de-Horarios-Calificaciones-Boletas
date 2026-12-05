<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * El alumno elige su opción de CA/FL (Plan 13). Solo viene la oferta elegida: el alumno sale de la sesión
 * y todo lo demás (periodo, tipo, semestre, cupo y choque) lo vuelve a validar EleccionCaFlService al guardar.
 */
class EleccionOpcionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_oferta' => ['required', 'integer', 'exists:oferta_materia,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_oferta.required' => 'Selecciona la opción que quieres cursar.',
            'id_oferta.integer' => 'La opción seleccionada no es válida.',
            'id_oferta.exists' => 'Esa opción ya no está disponible.',
        ];
    }
}
