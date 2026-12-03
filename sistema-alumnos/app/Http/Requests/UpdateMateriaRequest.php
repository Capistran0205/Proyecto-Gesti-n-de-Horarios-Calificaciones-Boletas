<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaMateria;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Revisa los datos del formulario "Modificar materia" antes de guardarlos. Una materia que ya está en un horario no se puede modificar.
class UpdateMateriaRequest extends FormRequest
{
    // ValidaMateria trae la limpieza, las reglas, las comprobaciones entre campos y los mensajes (los comparte con StoreMateriaRequest).
    use ValidaMateria;

    // Antes de validar se limpian los datos recibidos (por ejemplo, la clave pasa a mayúsculas).
    protected function prepareForValidation(): void
    {
        $this->normalizarMateria();
    }

    public function rules(): array
    {
        // Reglas de los datos de la materia. La clave no puede repetirse, pero se excluye a la propia materia que se modifica
        // (así no choca consigo misma).
        return $this->reglasMateria(Rule::unique('materia', 'clave')->ignore($this->route('materia')->id));
    }

    // Revisión extra, después de las reglas anteriores.
    public function withValidator(Validator $validador): void
    {
        $materia = $this->route('materia');

        // Si la materia ya está en un horario, no se puede modificar: hay que quitarla del horario y volver a asignarla.
        // La pantalla ya muestra los campos bloqueados; esta revisión protege por si alguien manda el formulario a la fuerza.
        if ($materia->estaEnHorario()) {
            $validador->after(fn (Validator $v) => $v->errors()->add(
                'materia',
                'La materia ya está en un horario: quítala del horario antes de modificarla.'
            ));

            // Ya no se revisan las demás reglas: de todos modos no se guardará nada.
            return;
        }
        // Comprobaciones entre campos (especialidad solo en 5.º y 6.º, nombre no repetido en el semestre).
        // Se manda el número de la materia para no compararla contra sí misma.
        $this->validarMateria($validador, $materia->id);
    }
    // Avisos en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return $this->mensajesMateria();
    }
}
