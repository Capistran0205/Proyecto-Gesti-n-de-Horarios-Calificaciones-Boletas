<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaDisponibilidad;
use App\Http\Requests\Concerns\ValidaDocente;
use App\Http\Requests\Concerns\ValidaDuplicadosDocente;
use App\Models\Materia;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Revisa los datos del formulario "Nuevo docente" antes de guardarlos: datos personales, estudios, número de empleado,
// contraseña temporal, disponibilidad semanal y, si se quiere, las materias que imparte (opcional: el docente puede elegirlas después).
class StoreDocenteRequest extends FormRequest
{
    // Los traits traen lo que se comparte con la edición: ValidaDocente (limpieza, reglas y mensajes), ValidaDuplicadosDocente
    // (que no se repitan datos) y ValidaDisponibilidad (días y horas en que puede dar clase).
    use ValidaDocente, ValidaDuplicadosDocente, ValidaDisponibilidad;

    // Antes de validar se limpian los datos escritos.
    protected function prepareForValidation(): void
    {
        // Datos del docente ya limpios, más el número de empleado sin espacios en los extremos.
        $this->merge($this->normalizarDocente() + ['usuario' => trim((string) $this->input('usuario'))]);
        // Las horas de disponibilidad se dejan en un formato uniforme (por ejemplo, 15:00:00 pasa a 15:00).
        $this->merge($this->normalizarHorasDisponibilidad());
        // Materias elegidas en el alta: solo números enteros, sin repetir (lo demás se descarta)
        $this->merge(['materias' => $this->materiasElegidas()]);
    }

    // Reglas: las del docente y las de la disponibilidad, más el número de empleado y la contraseña temporal, que solo se piden al registrar.
    // La disponibilidad semanal es obligatoria en el alta (se define desde el formulario).
    public function rules(): array
    {
        return $this->reglasDocente() + $this->reglasDisponibilidad() + [
            'usuario' => ['required', 'digits_between:4,30'], // Obligatorio y solo números, de 4 a 30 dígitos (es con lo que entra al sistema)
            'contrasena' => ['required', 'string', 'min:8'], // Contraseña temporal: obligatoria y de mínimo 8 caracteres
            // Materias que imparte: opcionales; si se eligen, deben existir y estar activas (no tienen tope)
            'materias' => ['array'],
            'materias.*' => ['integer', Rule::exists('materia', 'id')->where('estado', Materia::ESTADO_ACTIVA)],
        ];
    }

    // Revisiones extra, después de las reglas anteriores: que no haya datos repetidos y que la disponibilidad sea válida.
    public function withValidator(Validator $validador): void
    {
        // null = es un docente nuevo (no hay nadie a quien excluir); true = también se revisa el número de empleado.
        $this->validarDuplicados($validador, null, true);
        // Que haya al menos un día marcado y que cada rango de horas sea correcto.
        $this->validarDisponibilidad($validador);
    }
    // Avisos en español: los del docente, los de la disponibilidad y los del número de empleado y la contraseña.
    public function messages(): array
    {
        return $this->mensajesDocente() + $this->mensajesDisponibilidad() + [
            'usuario.required' => 'Escribe el número de empleado.',
            'usuario.digits_between' => 'El número de empleado solo puede contener números (de 4 a 30 dígitos).',
            'contrasena.required' => 'La contraseña temporal es obligatoria.',
            'contrasena.min' => 'La contraseña temporal debe tener al menos 8 caracteres.',
            'materias.array' => 'Las materias elegidas no son válidas.',
            'materias.*.exists' => 'Una de las materias elegidas no existe o está dada de baja.',
        ];
    }

    // Ids de las materias elegidas en el formulario, como enteros positivos y sin repetir
    private function materiasElegidas(): array
    {
        $elegidas = $this->input('materias');

        if (! is_array($elegidas)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_filter($elegidas, fn ($id) => is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0))));
    }
}
