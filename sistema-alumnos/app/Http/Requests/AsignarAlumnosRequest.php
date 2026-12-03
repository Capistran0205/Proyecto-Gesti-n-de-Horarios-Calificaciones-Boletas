<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Asignar alumnos" (la lista de alumnos marcados). Solo comprueba que la lista tenga la forma correcta.
// Que cada alumno sea elegible y que haya cupo se revisa en el controlador, dentro de una transacción,
// para que el resultado sea confiable aunque dos personas asignen alumnos al mismo tiempo.
class AsignarAlumnosRequest extends FormRequest
{
    // Reglas de la lista: debe haber al menos un alumno marcado y cada uno debe ser un número que no se repita.
    public function rules(): array
    {
        return [
            'alumnos' => ['required', 'array', 'min:1'], // Obligatoria, debe ser una lista y tener al menos un alumno
            'alumnos.*' => ['required', 'integer', 'distinct'], // Cada elemento de la lista es el número de un alumno y no puede aparecer dos veces
        ];
    }

    // Textos que se muestran cuando la lista no cumple una regla (cada mensaje explica qué hay que corregir).
    public function messages(): array
    {
        return [
            'alumnos.required' => 'Selecciona al menos un alumno.',
            'alumnos.array' => 'La selección de alumnos no es válida.',
            'alumnos.min' => 'Selecciona al menos un alumno.',
            'alumnos.*.integer' => 'La selección de alumnos no es válida.',
            'alumnos.*.distinct' => 'Un alumno aparece más de una vez en la selección.',
        ];
    }
}