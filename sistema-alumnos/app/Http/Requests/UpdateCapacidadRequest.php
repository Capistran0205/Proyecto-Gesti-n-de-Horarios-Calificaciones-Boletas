<?php

namespace App\Http\Requests;

use App\Models\Grupo;
use Illuminate\Foundation\Http\FormRequest;

// Revisa el formulario donde el SuperUsuario cambia la capacidad de un grupo: un número entero que no sea menor a los alumnos ya inscritos (ni a 1)
// y que no pase del máximo que acepta la base de datos (32767).
// El controlador vuelve a comprobarlo con el grupo bloqueado, por si alguien se inscribe en ese mismo momento.
class UpdateCapacidadRequest extends FormRequest
{
    // Regla de la capacidad: obligatoria, entera, no menor a los alumnos inscritos y no mayor al máximo permitido.
    public function rules(): array
    {
        return [
            'capacidad_max' => ['required', 'integer', 'min:' . max(1, $this->inscritos()), 'max:' . Grupo::CAPACIDAD_MAXIMA_BD], // El mínimo es el número de alumnos inscritos (o 1, si no hay ninguno)
        ];
    }

    // Textos de aviso en español; los de mínimo y máximo dicen los números concretos.
    public function messages(): array
    {
        return [
            'capacidad_max.required' => 'Escribe la capacidad máxima.',
            'capacidad_max.integer' => 'La capacidad debe ser un número entero.',
            'capacidad_max.min' => 'La capacidad no puede ser menor a los alumnos ya inscritos (' . $this->inscritos() . ') ni menor a 1.',
            'capacidad_max.max' => 'La capacidad no puede pasar de ' . Grupo::CAPACIDAD_MAXIMA_BD . ' alumnos.',
        ];
    }

    // Cuántos alumnos tiene el grupo en este momento (el grupo viene de la dirección de la página).
    private function inscritos(): int
    {
        return $this->route('grupo')->alumnos()->count();
    }
}