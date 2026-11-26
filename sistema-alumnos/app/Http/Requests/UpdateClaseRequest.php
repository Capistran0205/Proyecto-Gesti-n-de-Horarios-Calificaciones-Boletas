<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaClase;
use Illuminate\Foundation\Http\FormRequest;

// Cambia el docente, la materia o el aula de una clase: el día y el bloque no se mueven (para eso se vacía y se captura de nuevo)
class UpdateClaseRequest extends FormRequest
{
    use ValidaClase;

    public function rules(): array
    {
        return $this->reglasClase();
    }

    public function messages(): array
    {
        return $this->mensajesClase();
    }
}
