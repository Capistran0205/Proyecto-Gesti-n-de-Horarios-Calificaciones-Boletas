<?php

namespace App\Http\Requests;

use App\Models\PeriodoEscolar;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Captura de calificaciones de un bloque por criterio (Plan 09), de un grupo o de una oferta de CA/FL (Plan 13).
 * Llega una matriz "puntos[id_alumno][id_criterio]". Aquí solo se revisa la forma de los datos y el permiso;
 * los puntos (0 al máximo del criterio, un decimal), que no falte ninguno por alumno, los tres bloques definidos
 * y que los alumnos sean de la captura los revisa CapturaCalificacionesService, con un mensaje por alumno
 * bajo la llave "calificaciones.{id_alumno}".
 * Ojo: aquí "bloque" es el parcial (1, 2 o 3), no el bloque de hora del horario.
 */
class GuardarCalificacionesRequest extends FormRequest
{
    // Permiso: solo un docente, en el grupo y la materia que imparte en el periodo vigente, o en su propia oferta de CA/FL.
    public function authorize(): bool
    {
        $docente = $this->user()?->docente;
        $periodo = PeriodoEscolar::vigente();

        if ($docente === null || $periodo === null) {
            return false;
        }

        // Captura de oferta (CA/FL): debe ser su oferta y del periodo en curso
        if ($oferta = $this->route('oferta')) {
            return $oferta->id_periodo === $periodo->id && $docente->imparteOferta($oferta->id);
        }

        return $docente->imparte($this->route('grupo')->id, $this->route('materia')->id, $periodo->id);
    }

    // El bloque viene en la dirección de la página; se agrega a los datos para revisarlo junto con lo demás
    protected function prepareForValidation(): void
    {
        $this->merge(['bloque' => $this->route('bloque')]);
    }

    public function rules(): array
    {
        return [
            'bloque' => ['required', 'integer', 'in:1,2,3'],
            'puntos' => ['required', 'array'],
            'puntos.*' => ['array'],
            'puntos.*.*' => ['nullable', 'string', 'max:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'bloque.in' => 'El bloque debe ser 1, 2 o 3.',
            'puntos.required' => 'No hay alumnos para capturar.',
            'puntos.array' => 'Los datos de captura no son válidos.',
            'puntos.*.*.string' => 'Escribe solo números, con punto para el decimal.',
            'puntos.*.*.max' => 'Escribe solo números, con un solo decimal.',
        ];
    }
}
