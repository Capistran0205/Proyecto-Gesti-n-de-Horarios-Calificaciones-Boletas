<?php

namespace App\Http\Requests;

use App\Models\Docente;
use App\Models\Materia;
use App\Models\OfertaMateria;
use App\Models\PeriodoEscolar;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Abrir una oferta de CA/FL en el periodo vigente (Plan 13). El periodo no viene del formulario: siempre es el vigente
 * y no debe haber terminado. La materia es de una opción (tipo 3 o 4), activa y sin oferta en el periodo;
 * el docente está activo y tiene la materia elegida y vigente.
 */
class StoreOfertaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_materia' => ['required', 'integer', 'exists:materia,id'],
            'id_docente' => ['required', 'integer', 'exists:docente,id_docente'],
        ];
    }

    public function withValidator(Validator $validador): void
    {
        $validador->after(function (Validator $validador) {
            $errores = $validador->errors();
            $periodo = PeriodoEscolar::vigente();

            if (! $periodo || $periodo->fecha_fin->toDateString() < now()->toDateString()) {
                $errores->add('periodo', 'No hay un periodo vigente o futuro para abrir ofertas.');

                return;
            }

            if ($errores->hasAny(['id_materia', 'id_docente'])) {
                return;
            }

            $materia = Materia::find((int) $this->input('id_materia'));

            if (! Materia::esTipoDeOpcion($materia->tipo)) {
                $errores->add('id_materia', 'Solo se abren ofertas de materias de currículum ampliado o de formación laboral.');

                return;
            }

            if ($materia->estado !== Materia::ESTADO_ACTIVA) {
                $errores->add('id_materia', "La materia {$materia->nombre} está dada de baja.");
            }

            if (OfertaMateria::delPeriodo($periodo->id)->where('id_materia', $materia->id)->exists()) {
                $errores->add('id_materia', "La materia {$materia->nombre} ya tiene oferta en el periodo {$periodo->nombre}.");
            }

            $docente = Docente::with('usuario')->find((int) $this->input('id_docente'));

            if ($docente->usuario->estado !== User::ESTADO_ACTIVO) {
                $errores->add('id_docente', "El docente {$docente->usuario->nombre_completo} está dado de baja.");
            } elseif (! $docente->materias()->where('materia.id', $materia->id)->exists()) {
                $errores->add('id_docente', "El docente {$docente->usuario->nombre_completo} no tiene registrada la materia {$materia->nombre}.");
            }
        });
    }

    public function messages(): array
    {
        return [
            'id_materia.required' => 'Selecciona la materia de la opción.',
            'id_materia.integer' => 'La materia no es válida.',
            'id_materia.exists' => 'La materia no es válida.',
            'id_docente.required' => 'Selecciona el docente.',
            'id_docente.integer' => 'El docente no es válido.',
            'id_docente.exists' => 'El docente no es válido.',
        ];
    }
}
