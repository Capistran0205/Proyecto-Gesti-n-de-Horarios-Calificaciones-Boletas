<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaDisponibilidad;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Revisa el formulario para cambiar la disponibilidad semanal de un docente ya registrado (DisponibilidadDocenteController, función update).
// Usa el mismo trait que el alta de docentes (StoreDocenteRequest), así que las reglas son idénticas.
class UpdateDisponibilidadRequest extends FormRequest
{
    // ValidaDisponibilidad trae la limpieza de las horas, las reglas, las comprobaciones de fondo y los mensajes.
    use ValidaDisponibilidad;

    // Antes de validar, deja las horas "Desde" y "Hasta" en un formato uniforme (por ejemplo, 15:00:00 pasa a 15:00).
    protected function prepareForValidation(): void
    {
        $this->merge($this->normalizarHorasDisponibilidad());
    }
    
    // Reglas de formato: la disponibilidad es obligatoria y cada día lleva su casilla y sus horas "Desde" y "Hasta" (en formato hora:minutos).
    public function rules(): array
    {
        return $this->reglasDisponibilidad();
    }
    // Comprobaciones entre campos, después de las reglas anteriores: al menos un día, cada rango dentro del horario escolar y "Desde" antes de "Hasta".
    public function withValidator(Validator $validador): void
    {
        $this->validarDisponibilidad($validador);
    }
    // Avisos en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return $this->mensajesDisponibilidad();
    }
}
