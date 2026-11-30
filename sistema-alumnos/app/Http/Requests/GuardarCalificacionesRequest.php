<?php

namespace App\Http\Requests;

use App\Models\PeriodoEscolar;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Captura de calificaciones de un bloque (Plan 09). Solo números de 5 a 10 con un solo decimal.
 * Las filas vacías se aceptan: son alumnos sin capturar todavía y el controlador las ignora.
 * Los errores llegan por fila, bajo la clave "calificaciones.{id_alumno}", para marcarlos en la tabla.
 */
class GuardarCalificacionesRequest extends FormRequest
{
    // Un entero de 1 o 2 cifras con, como máximo, un decimal (8, 8.1, 10, 10.0)
    private const PATRON_UN_DECIMAL = '/^\d{1,2}(\.\d)?$/';

    // El docente solo captura en el grupo y la materia que imparte en el periodo vigente (si no, 403)
    public function authorize(): bool
    {
        $docente = $this->user()?->docente;
        $periodo = PeriodoEscolar::vigente();

        return $docente !== null
            && $periodo !== null
            && $docente->imparte($this->route('grupo')->id, $this->route('materia')->id, $periodo->id);
    }

    // El bloque (1 a 3) viene en la URL; se valida junto con el resto
    protected function prepareForValidation(): void
    {
        $this->merge(['bloque' => $this->route('bloque')]);
    }

    public function rules(): array
    {
        return [
            'bloque' => ['required', 'integer', 'in:1,2,3'],
            'calificaciones' => ['required', 'array'],
            // bail: una sola falla por fila (primero número, luego rango, luego decimales)
            'calificaciones.*' => ['bail', 'nullable', 'numeric', 'between:5,10', 'regex:' . self::PATRON_UN_DECIMAL],
        ];
    }

    // Las claves deben ser alumnos inscritos en el grupo
    public function after(): array
    {
        return [
            function (Validator $validador) {
                $enviados = array_map('intval', array_keys((array) $this->input('calificaciones', [])));
                $inscritos = $this->route('grupo')->usuariosInscritos()->pluck('id')->map(fn ($id) => (int) $id)->all();

                if (array_diff($enviados, $inscritos) !== []) {
                    $validador->errors()->add('calificaciones', 'Hay alumnos que no pertenecen a este grupo.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'bloque.in' => 'El bloque debe ser 1, 2 o 3.',
            'calificaciones.required' => 'No hay alumnos inscritos en el grupo para capturar.',
            'calificaciones.array' => 'Los datos de captura no son válidos.',
            'calificaciones.*.numeric' => 'Escribe solo números, con punto para el decimal.',
            'calificaciones.*.between' => 'El valor debe estar entre 5 y 10.',
            'calificaciones.*.regex' => 'Usa un solo decimal, por ejemplo 8.1.',
        ];
    }
}
