<?php

namespace App\Http\Requests;

use App\Services\GeneradorHorario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Revisa la petición del botón "Generar horario automáticamente": solo hace falta saber el modo.
// "completar" respeta las clases que ya tiene el grupo y solo llena lo que falta; "rehacer" las quita y genera todo de nuevo.
class GenerarHorarioRequest extends FormRequest
{
    // El permiso ya lo revisa la ruta (solo el Administrador).
    public function authorize(): bool
    {
        return true;
    }

    // Regla: el modo es obligatorio y solo puede ser "completar" o "rehacer".
    public function rules(): array
    {
        return [
            'modo' => ['required', 'string', Rule::in(GeneradorHorario::MODOS)],
        ];
    }

    // Textos de aviso en español.
    public function messages(): array
    {
        return [
            'modo.required' => 'Indica si quieres completar lo que falta o rehacer el horario desde cero.',
            'modo.in' => 'La opción de generación no es válida: elige completar lo que falta o rehacer desde cero.',
        ];
    }
}
