<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaMateria;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMateriaRequest extends FormRequest
{
    use ValidaMateria;

    protected function prepareForValidation(): void
    {
        $this->normalizarMateria();
    }

    public function rules(): array
    {
        // {materia} de la ruta ya viene resuelto como modelo: la materia no choca consigo misma
        return $this->reglasMateria(Rule::unique('materia', 'clave')->ignore($this->route('materia')->id));
    }

    public function withValidator(Validator $validador): void
    {
        $materia = $this->route('materia');

        // Una materia que ya está en un horario no se modifica: hay que quitarla del horario y volver a asignarla
        if ($materia->estaEnHorario()) {
            $validador->after(fn (Validator $v) => $v->errors()->add(
                'materia',
                'La materia ya está en un horario: quítala del horario antes de modificarla.'
            ));

            return;
        }

        $this->validarMateria($validador, $materia->id);
    }

    public function messages(): array
    {
        return $this->mensajesMateria();
    }
}
