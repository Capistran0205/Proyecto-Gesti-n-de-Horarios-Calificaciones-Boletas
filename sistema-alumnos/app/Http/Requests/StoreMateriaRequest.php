<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaMateria;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Revisa los datos del formulario "Nueva materia" antes de guardarlos.
class StoreMateriaRequest extends FormRequest
{
    // ValidaMateria trae la limpieza, las reglas, las comprobaciones entre campos y los mensajes (los comparte con UpdateMateriaRequest).
    use ValidaMateria;

    // Antes de validar se limpian los datos recibidos (por ejemplo, la clave pasa a mayúsculas).
    protected function prepareForValidation(): void
    {
        $this->normalizarMateria();
    }

    public function rules(): array
    {
        // La clave no puede repetirse. Al registrar no hay ninguna materia que excluir; al modificar, UpdateMateriaRequest excluye
        // a la propia materia para que no choque consigo misma.
        return $this->reglasMateria(Rule::unique('materia', 'clave'));
    }

    // Comprobaciones entre campos (por ejemplo, especialidad solo en 5.º y 6.º, y nombre no repetido en el semestre).
    // null significa que es una materia nueva, sin nadie a quien excluir.
    public function withValidator(Validator $validador): void
    {
        $this->validarMateria($validador, null);
    }
    // Avisos en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return $this->mensajesMateria();
    }
}
