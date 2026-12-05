<?php

namespace App\Http\Requests;

use App\Models\Materia;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Revisa los cambios que se mandan desde la pantalla donde se eligen las materias de un docente.
// La pantalla manda solo los cambios: "agregar" (materias nuevas o que se vuelven a elegir) y "quitar" (materias que se dan de baja).
// Lo usan el propio docente y el administrador (la ruta ya limita quién entra). Que una materia por quitar tenga clases
// en el periodo vigente no se revisa aquí sino al guardar (Docente::guardarMaterias).
class GuardaMateriasDocenteRequest extends FormRequest
{
    // Los dos arreglos quedan como números enteros, sin repetidos; lo que no sea número se descarta antes de validar.
    protected function prepareForValidation(): void
    {
        $this->merge([
            'agregar' => $this->soloIds($this->input('agregar')),
            'quitar' => $this->soloIds($this->input('quitar')),
        ]);
    }

    public function rules(): array
    {
        return [
            'agregar' => ['array'],
            // Solo se pueden elegir materias activas
            'agregar.*' => ['integer', Rule::exists('materia', 'id')->where('estado', Materia::ESTADO_ACTIVA)],
            'quitar' => ['array'],
            'quitar.*' => ['integer', 'exists:materia,id'],
        ];
    }

    // Una materia no puede agregarse y quitarse en el mismo envío
    public function withValidator(Validator $validador): void
    {
        $validador->after(function (Validator $validador) {
            if (array_intersect($this->input('agregar', []), $this->input('quitar', []))) {
                $validador->errors()->add('agregar', 'Una materia no puede agregarse y quitarse al mismo tiempo.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'agregar.array' => 'Los cambios enviados no son válidos.',
            'quitar.array' => 'Los cambios enviados no son válidos.',
            'agregar.*.integer' => 'Una de las materias elegidas no es válida.',
            'agregar.*.exists' => 'Una de las materias elegidas no existe o está dada de baja.',
            'quitar.*.integer' => 'Una de las materias por quitar no es válida.',
            'quitar.*.exists' => 'Una de las materias por quitar no existe.',
        ];
    }

    // Ids para el controlador (ya validados)
    public function agregar(): array
    {
        return $this->input('agregar', []);
    }

    public function quitar(): array
    {
        return $this->input('quitar', []);
    }

    // Deja solo los valores numéricos enteros positivos, como números y sin repetir
    private function soloIds(mixed $valor): array
    {
        if (! is_array($valor)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_filter($valor, fn ($id) => is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0))));
    }
}
