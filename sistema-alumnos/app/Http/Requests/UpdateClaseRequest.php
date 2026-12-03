<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaClase;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario para cambiar una clase del horario: solo el docente, la materia o el aula.
// El día y el bloque no se mueven; para eso se vacía la celda y se captura de nuevo.
// Solo revisa el formato; las reglas de fondo las revisa ValidadorHorario.
class UpdateClaseRequest extends FormRequest
{
    // ValidaClase trae las reglas y los mensajes de materia, docente y aula (los comparte con StoreClaseRequest).
    use ValidaClase;

    // Reglas: solo materia, docente y aula (sin día ni bloque, porque la celda no cambia).
    public function rules(): array
    {
        return $this->reglasClase();
    }

    // Textos de aviso en español (están en ValidaClase).
    public function messages(): array
    {
        return $this->mensajesClase();
    }
}
