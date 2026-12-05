<?php

namespace App\Http\Requests;

use App\Models\Grupo;
use App\Models\Salon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Revisa los datos del formulario "Modificar aula": nombre o número (descripción), edificio y tipo.
class UpdateSalonRequest extends FormRequest
{
    // Antes de validar se quitan los espacios del principio y del final, y se deja un solo espacio entre palabras.
    protected function prepareForValidation(): void
    {
        $this->merge([
            'descripcion' => preg_replace('/\s+/u', ' ', trim((string) $this->input('descripcion'))),
            'edificio' => preg_replace('/\s+/u', ' ', trim((string) $this->input('edificio'))),
        ]);
    }

    public function rules(): array
    {
        // Se toma el número del aula que se modifica, para que no choque consigo misma al revisar si el nombre está repetido.
        $idSalon = $this->route('salon')->id;

        return [
            // La descripción es obligatoria (máximo 40 caracteres) y no puede repetirse dentro del mismo edificio, sin contar la propia aula.
            'descripcion' => [
                'required', 'string', 'max:40',
                Rule::unique('salon', 'descripcion')->where('edificio', $this->input('edificio'))->ignore($idSalon),
            ],
            'edificio' => ['required', 'string', 'max:20', Rule::in(Salon::edificios())], // Obligatorio y debe ser uno de los edificios o zonas de la lista desplegable (config/edificios.php)
            'tipo' => [
                'required', 'integer', Rule::in(array_keys(Salon::TIPOS)), // Obligatorio y debe ser uno de los tipos de aula (normal o especial)
                // Un aula que es el aula fija de algún grupo debe seguir siendo normal (las especiales no pueden ser el aula de un grupo)
                function (string $atributo, mixed $valor, \Closure $falla) use ($idSalon) {
                    if ((int) $valor === Salon::TIPO_ESPECIAL && Grupo::where('id_salon', $idSalon)->exists()) {
                        $falla('Esta aula es el aula fija de un grupo: no puede cambiarse a aula especial.');
                    }
                },
            ],
        ];
    }

    // Avisos en español para cada dato que no cumpla una regla.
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
