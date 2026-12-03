<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaAlumno;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos de la ventana "Reactivar alumno": al reactivar, el administrador confirma o corrige el semestre
// y, si queda en 5.º o 6.º, elige la especialidad. El semestre no se actualiza solo.
class ReactivarAlumnoRequest extends FormRequest
{
    // ValidaAlumno trae la limpieza, las reglas y los mensajes de semestre y especialidad (los mismos del registro y la edición del alumno).
    use ValidaAlumno;

    // Antes de validar se limpian solo estos dos datos: la especialidad queda vacía si el semestre es de 1.º a 4.º.
    protected function prepareForValidation(): void
    {
        $this->merge($this->normalizarSemestreYEspecialidad());
    }

    // Reglas: semestre del 1 al 6; la especialidad es obligatoria en 5.º y 6.º y no se permite en 1.º a 4.º.
    // No se piden los demás datos del alumno porque no cambian al reactivar.
    public function rules(): array
    {
        return $this->reglasSemestreYEspecialidad();
    }

    // Avisos en español cuando el semestre o la especialidad no cumplen una regla.
    public function messages(): array
    {
        return $this->mensajesSemestreYEspecialidad();
    }
}
