<?php

namespace App\Http\Requests;

use App\Models\PeriodoEscolar;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base de los formularios de criterios de evaluación (Plan 09): solo puede usarlos un docente que imparte esa materia
 * (en algún grupo o en una oferta de CA/FL) en el periodo vigente. Si no cumple, el sistema responde "prohibido" (error 403).
 * La materia viene en la dirección de la página, nunca en el formulario.
 */
abstract class DocenteDeMateriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $docente = $this->user()?->docente;
        $periodo = PeriodoEscolar::vigente();

        return $docente !== null
            && $periodo !== null
            && $docente->imparteMateria($this->route('materia')->id, $periodo->id);
    }
}
