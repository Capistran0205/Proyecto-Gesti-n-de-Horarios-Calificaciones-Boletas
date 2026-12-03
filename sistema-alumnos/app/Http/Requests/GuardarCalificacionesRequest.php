<?php

namespace App\Http\Requests;

use App\Models\PeriodoEscolar;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario donde el docente captura las calificaciones de un parcial de su grupo y materia.
// Ojo: aquí "bloque" es el parcial (1, 2 o 3), no el bloque de hora del horario.
/**
 * Captura de calificaciones de un bloque (Plan 09). Solo números de 5 a 10 con un solo decimal.
 * Las filas vacías se aceptan: son alumnos sin capturar todavía y el controlador las ignora.
 * Los errores llegan por fila, bajo la clave "calificaciones.{id_alumno}", para marcarlos en la tabla.
 */
class GuardarCalificacionesRequest extends FormRequest
{
    // Formato permitido de una calificación: un número de una o dos cifras y, si acaso, un solo decimal con punto (por ejemplo 8, 8.1, 10 o 10.0).
    private const PATRON_UN_DECIMAL = '/^\d{1,2}(\.\d)?$/';

    // Permiso: solo puede capturar un docente, y únicamente en el grupo y la materia que imparte en el periodo vigente.
    // Si no cumple, el sistema responde "prohibido" (error 403) y no muestra el formulario.
    public function authorize(): bool
    {
        // Perfil de docente de quien está usando el sistema (queda vacío si no es docente).
        $docente = $this->user()?->docente;
        // Periodo escolar en curso.
        $periodo = PeriodoEscolar::vigente();

        // Se permite solo si es docente, hay un periodo en curso y ese docente da esa materia en ese grupo.
        return $docente !== null
            && $periodo !== null
            && $docente->imparte($this->route('grupo')->id, $this->route('materia')->id, $periodo->id);
    }

    // El parcial (1, 2 o 3) viene en la dirección de la página, no en el formulario;
    // se agrega a los datos para revisarlo junto con lo demás.
    protected function prepareForValidation(): void
    {
        $this->merge(['bloque' => $this->route('bloque')]);
    }

    // Reglas de los datos que se mandan: el parcial y una calificación por alumno.
    public function rules(): array
    {
        return [
            'bloque' => ['required', 'integer', 'in:1,2,3'], // El parcial es obligatorio y solo puede ser 1, 2 o 3
            'calificaciones' => ['required', 'array'], // Debe llegar una lista con una calificación por alumno (la llave es el número del alumno)
            // Cada calificación puede quedar vacía (alumno sin capturar todavía). Si trae algo, se revisa en este orden:
            // que sea un número, que esté entre 5 y 10 y que tenga un solo decimal. "bail" hace que, si una revisión falla, no se hagan las siguientes,
            // así cada fila muestra un solo error.
            'calificaciones.*' => ['bail', 'nullable', 'numeric', 'between:5,10', 'regex:' . self::PATRON_UN_DECIMAL],
        ];
    }

    // Revisión extra, después de las reglas anteriores: los alumnos de la lista deben estar inscritos en el grupo
    // (evita que alguien manipule el formulario para calificar a un alumno de otro grupo).
    public function after(): array
    {
        return [
            function (Validator $validador) {
                // Números de los alumnos que llegaron en el formulario.
                $enviados = array_map('intval', array_keys((array) $this->input('calificaciones', [])));
                // Números de los alumnos que realmente están inscritos en el grupo.
                $inscritos = $this->route('grupo')->usuariosInscritos()->pluck('id')->map(fn ($id) => (int) $id)->all();

                // Si llegó algún alumno que no es del grupo, se rechaza toda la captura.
                if (array_diff($enviados, $inscritos) !== []) {
                    $validador->errors()->add('calificaciones', 'Hay alumnos que no pertenecen a este grupo.');
                }
            },
        ];
    }

    // Textos que se muestran cuando un dato no cumple una regla (cada mensaje explica qué hay que corregir).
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
