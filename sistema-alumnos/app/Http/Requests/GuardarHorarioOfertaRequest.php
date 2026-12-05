<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Guardar el horario de una oferta de CA/FL (Plan 13): las celdas elegidas ("día-bloque", p. ej. "1-4") y una sola aula para todas.
 * Una lista vacía deja la oferta sin clases. Las reglas del horario las revisa HorarioOpcionValidator.
 */
class GuardarHorarioOfertaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // Sin celdas marcadas el formulario no manda el campo: se toma como lista vacía
    protected function prepareForValidation(): void
    {
        if (! $this->has('celdas')) {
            $this->merge(['celdas' => []]);
        }
    }

    public function rules(): array
    {
        return [
            'celdas' => ['present', 'array', 'max:35'],
            'celdas.*' => ['string', 'distinct', 'regex:/^[1-5]-[1-7]$/'],
            'id_salon' => ['nullable', 'integer', 'exists:salon,id'],
        ];
    }

    // Con al menos una celda marcada, el aula es obligatoria
    public function withValidator(Validator $validador): void
    {
        $validador->after(function (Validator $validador) {
            if (! $validador->errors()->has('celdas') && $this->input('celdas', []) !== [] && ! $this->filled('id_salon')) {
                $validador->errors()->add('id_salon', 'Selecciona el aula donde se dan las clases.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'celdas.array' => 'Las celdas del horario no son válidas.',
            'celdas.max' => 'Las celdas del horario no son válidas.',
            'celdas.*.distinct' => 'Una celda viene repetida.',
            'celdas.*.regex' => 'Una de las celdas no es válida.',
            'id_salon.integer' => 'El aula no es válida.',
            'id_salon.exists' => 'El aula no es válida.',
        ];
    }
}
