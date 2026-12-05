<?php

namespace App\Http\Requests;

use App\Models\OfertaMateria;
use Illuminate\Foundation\Http\FormRequest;

// Revisa el formulario donde el SuperUsuario cambia el cupo de una oferta de CA/FL: un número entero que no sea menor a los alumnos
// ya inscritos (ni a 1) y que no pase del máximo que acepta la base de datos (32767).
// OfertaMateriaService::cambiarCupo vuelve a comprobarlo con la oferta bloqueada, por si alguien se inscribe en ese mismo momento.
class UpdateOfertaCupoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'capacidad_max' => ['required', 'integer', 'min:' . max(1, $this->inscritos()), 'max:' . OfertaMateria::CAPACIDAD_MAXIMA_BD],
        ];
    }

    public function messages(): array
    {
        return [
            'capacidad_max.required' => 'Escribe el cupo.',
            'capacidad_max.integer' => 'El cupo debe ser un número entero.',
            'capacidad_max.min' => 'El cupo no puede ser menor a los alumnos ya inscritos (' . $this->inscritos() . ') ni menor a 1.',
            'capacidad_max.max' => 'El cupo no puede pasar de ' . OfertaMateria::CAPACIDAD_MAXIMA_BD . ' alumnos.',
        ];
    }

    // Cuántos alumnos tiene inscritos la oferta en este momento (la oferta viene de la dirección de la página)
    private function inscritos(): int
    {
        return $this->route('oferta')->totalInscritos();
    }
}
