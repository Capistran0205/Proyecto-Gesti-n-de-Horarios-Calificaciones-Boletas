<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaClase;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario para agregar una clase a una celda vacía (un día y un bloque) del horario de un grupo.
// Solo comprueba el formato; las reglas de fondo (choques, disponibilidad, etc.) las revisa ValidadorHorario.
class StoreClaseRequest extends FormRequest
{
    // ValidaClase trae las reglas y los mensajes de materia, docente y aula (los comparte con UpdateClaseRequest).
    use ValidaClase;

    // Reglas: las de materia, docente y aula, más el día y el bloque de la celda elegida.
    // Al editar una clase no se piden el día ni el bloque, porque la celda no cambia.
    public function rules(): array
    {
        return $this->reglasClase() + [
            'dia_semana' => ['required', 'integer', 'between:1,5'], // De 1 (lunes) a 5 (viernes)
            'bloque' => ['required', 'integer', 'between:1,7'], // Bloque de clase, del 1 al 7 (las horas están en config/horario.php)
        ];
    }

    // Textos de aviso en español (están en ValidaClase).
    public function messages(): array
    {
        return $this->mensajesClase();
    }
}
