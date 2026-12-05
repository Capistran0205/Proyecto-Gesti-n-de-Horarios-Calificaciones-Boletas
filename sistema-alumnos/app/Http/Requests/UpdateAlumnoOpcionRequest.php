<?php

namespace App\Http\Requests;

use App\Models\OpcionCaFl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Corregir la CA y la FL de un alumno (Plan 13, RN-CAFL-10). Cada campo es opcional: si no viene (por ejemplo, la opción
 * está bloqueada por calificaciones) no se toca; si viene vacío, se quita la opción. Aquí solo se revisa el formato y que cada
 * opción sea del tipo que le toca; el semestre, las calificaciones y el estado del alumno los revisa CorreccionOpcionAlumnoService.
 */
class UpdateAlumnoOpcionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_opcion_ca' => ['sometimes', 'nullable', 'integer', Rule::exists('opcion_ca_fl', 'id')->where('tipo', OpcionCaFl::TIPO_CA)],
            'id_opcion_fl' => ['sometimes', 'nullable', 'integer', Rule::exists('opcion_ca_fl', 'id')->where('tipo', OpcionCaFl::TIPO_FL)],
        ];
    }

    public function messages(): array
    {
        return [
            'id_opcion_ca.integer' => 'El currículum ampliado seleccionado no es válido.',
            'id_opcion_ca.exists' => 'El currículum ampliado seleccionado no es válido.',
            'id_opcion_fl.integer' => 'La formación laboral seleccionada no es válida.',
            'id_opcion_fl.exists' => 'La formación laboral seleccionada no es válida.',
        ];
    }
}
