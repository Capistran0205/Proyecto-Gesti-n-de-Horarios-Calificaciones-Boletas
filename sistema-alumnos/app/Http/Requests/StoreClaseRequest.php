<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaClase;
use Illuminate\Foundation\Http\FormRequest;

// Agrega una clase a una celda (día + bloque) del horario del grupo
class StoreClaseRequest extends FormRequest
{
    use ValidaClase;

    public function rules(): array
    {
        return $this->reglasClase() + [
            'dia_semana' => ['required', 'integer', 'between:1,5'],
            'bloque' => ['required', 'integer', 'between:1,7'],
        ];
    }

    public function messages(): array
    {
        return $this->mensajesClase();
    }
}
