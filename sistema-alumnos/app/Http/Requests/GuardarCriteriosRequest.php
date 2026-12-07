<?php

namespace App\Http\Requests;

use App\Services\CriteriosEvaluacionService;

/**
 * Criterios de un bloque (Plan 09): llega el conjunto completo, una lista de {nombre, puntaje}.
 * Aquí solo se revisa la forma de los datos; las reglas de negocio (suma 10, enteros de 1 a 10, nombres únicos,
 * bloque sin calificaciones) las revisa CriteriosEvaluacionService, que da un mensaje por renglón.
 * Los errores llegan por renglón con la llave "criterios.{posición}.nombre" o "criterios.{posición}.puntaje", y los generales con "criterios".
 */
class GuardarCriteriosRequest extends DocenteDeMateriaRequest
{
    public function rules(): array
    {
        $escalar = fn ($atributo, $valor, $fallar) => $valor === null || is_scalar($valor) || $fallar('Dato no válido.');

        return [
            'criterios' => ['nullable', 'array', 'max:' . CriteriosEvaluacionService::MAXIMO_CRITERIOS],
            'criterios.*' => ['array'],
            'criterios.*.nombre' => ['nullable', $escalar],
            'criterios.*.puntaje' => ['nullable', $escalar],
        ];
    }

    public function messages(): array
    {
        return [
            'criterios.max' => 'Cada bloque admite máximo ' . CriteriosEvaluacionService::MAXIMO_CRITERIOS . ' criterios.',
        ];
    }
}
