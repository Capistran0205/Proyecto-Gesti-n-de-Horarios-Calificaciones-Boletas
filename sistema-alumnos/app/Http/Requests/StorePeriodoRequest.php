<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaPeriodoEscolar;
use App\Models\PeriodoEscolar;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Nuevo periodo escolar": el nombre y las fechas de inicio y de fin.
class StorePeriodoRequest extends FormRequest
{
    // ValidaPeriodoEscolar trae la limpieza del nombre, la revisión de que no se empalme con otro periodo y los mensajes
    // (los comparte con UpdatePeriodoRequest).
    use ValidaPeriodoEscolar;

    // Antes de validar se limpia el nombre (guiones, espacios y mayúsculas).
    protected function prepareForValidation(): void
    {
        $this->normalizarNombrePeriodo();
    }

    // Reglas del nombre y de las fechas del periodo.
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:40', 'regex:' . PeriodoEscolar::regexNombre(), 'unique:periodo_escolar,nombre'], // Obligatorio, máximo 40 caracteres, con un formato válido (por ejemplo, Enero2026-Julio2026, Ene26-Jul26 o 26-27) y que no exista ya otro periodo con ese nombre
            'fecha_inicio' => ['required', 'date_format:Y-m-d'], // Obligatoria, con formato año-mes-día (por ejemplo, 2026-01-12)
            'fecha_fin' => ['required', 'date_format:Y-m-d', 'after:fecha_inicio'], // Obligatoria, con el mismo formato y posterior a la fecha de inicio
        ];
    }

    // Revisión extra: que las fechas no se empalmen con las de otro periodo (null significa que es un periodo nuevo, sin nadie a quien excluir).
    public function withValidator(Validator $validador): void
    {
        $this->validarTraslape($validador, null);
    }

    // Textos de aviso en español (están en ValidaPeriodoEscolar).
    public function messages(): array
    {
        return $this->mensajesPeriodo();
    }
}
