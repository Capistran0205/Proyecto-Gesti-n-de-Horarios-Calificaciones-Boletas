<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaPeriodoEscolar;
use App\Models\PeriodoEscolar;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Revisa los datos del formulario "Modificar periodo escolar": el nombre y las fechas de inicio y de fin.
class UpdatePeriodoRequest extends FormRequest
{
    // ValidaPeriodoEscolar trae la limpieza del nombre, la revisión de empalmes y los mensajes (los comparte con StorePeriodoRequest).
    use ValidaPeriodoEscolar;

    // Antes de validar se limpia el nombre (guiones, espacios y mayúsculas).
    protected function prepareForValidation(): void
    {
        $this->normalizarNombrePeriodo();
    }

    public function rules(): array
    {
        // Se toma el número del periodo que se modifica, para que su propio nombre y sus propias fechas no cuenten como repetidos.
        $idPeriodo = $this->route('periodo')->id;

        return [
            'nombre' => ['required', 'string', 'max:40', 'regex:' . PeriodoEscolar::regexNombre(), Rule::unique('periodo_escolar', 'nombre')->ignore($idPeriodo)], // Obligatorio, máximo 40 caracteres, con un formato válido (por ejemplo, Enero2026-Julio2026, Ene26-Jul26 o 26-27) y no repetido en otro periodo
            'fecha_inicio' => ['required', 'date_format:Y-m-d'], // Obligatoria, con formato año-mes-día (por ejemplo, 2026-01-12)
            'fecha_fin' => ['required', 'date_format:Y-m-d', 'after:fecha_inicio'], // Obligatoria, con el mismo formato y posterior a la fecha de inicio
        ];
    }

    // Revisión extra: que las fechas no se empalmen con las de otro periodo (sin contar este mismo).
    public function withValidator(Validator $validador): void
    {
        $this->validarTraslape($validador, $this->route('periodo')->id);
    }

    // Avisos en español (están en ValidaPeriodoEscolar).
    public function messages(): array
    {
        return $this->mensajesPeriodo();
    }
}
