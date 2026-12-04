<?php

namespace App\Http\Requests;

use App\Models\Salon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Revisa los datos del formulario "Nueva aula": nombre o número (descripción), edificio y tipo.
class StoreSalonRequest extends FormRequest
{
    // Antes de validar se quitan los espacios del principio y del final, y se deja un solo espacio entre palabras (en la descripción y en el edificio).
    protected function prepareForValidation(): void
    {
        $this->merge([
            'descripcion' => preg_replace('/\s+/u', ' ', trim((string) $this->input('descripcion'))),
            'edificio' => preg_replace('/\s+/u', ' ', trim((string) $this->input('edificio'))),
        ]);
    }

    // Reglas de los tres datos del aula.
    public function rules(): array
    {
        return [
            // La descripción es obligatoria (máximo 40 caracteres) y no puede repetirse dentro del mismo edificio; la base de datos también lo exige.
            // Sí puede repetirse en edificios distintos.
            'descripcion' => [
                'required', 'string', 'max:40',
                Rule::unique('salon', 'descripcion')->where('edificio', $this->input('edificio')),
            ],
            'edificio' => ['required', 'string', 'max:20', Rule::in(Salon::edificios())], // Obligatorio y debe ser uno de los edificios o zonas de la lista desplegable (config/edificios.php)
            'tipo' => ['required', 'integer', Rule::in(array_keys(Salon::TIPOS))], // Obligatorio y debe ser uno de los tipos de aula (normal o especial)
        ];
    }

    // Textos de aviso en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return [
            'descripcion.required' => 'Escribe la descripción del aula.',
            'descripcion.max' => 'La descripción no puede pasar de 40 caracteres.',
            'descripcion.unique' => 'Ya existe un aula con esa descripción en ese edificio.',
            'edificio.required' => 'Elige el edificio o la zona del aula.',
            'edificio.max' => 'El edificio no puede pasar de 20 caracteres.',
            'edificio.in' => 'Elige un edificio o zona de la lista.',
            'tipo.required' => 'Elige el tipo de aula.',
            'tipo.in' => 'El tipo de aula no es válido.',
            'tipo.integer' => 'El tipo de aula no es válido.',
        ];
    }
}
