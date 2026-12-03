<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaAlumno;
use App\Http\Requests\Concerns\ValidaDuplicadosAlumno;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Nuevo alumno" antes de que el controlador los guarde.
// Si algo está mal, la persona regresa al formulario con los avisos de qué corregir.
class StoreAlumnoRequest extends FormRequest
{
    // ValidaAlumno trae las reglas de los datos del alumno.
    // ValidaDuplicadosAlumno revisa que matrícula, correo, CURP y NSS no estén ya registrados.
    use ValidaAlumno, ValidaDuplicadosAlumno;

    // Primero se limpian los datos escritos (espacios, mayúsculas y minúsculas) y después se revisan.
    protected function prepareForValidation(): void
    {
        $this->merge($this->normalizarAlumno() + ['usuario' => trim((string) $this->input('usuario'))]);
    }

    // Reglas del formulario: las de los datos del alumno, más la matrícula y la contraseña temporal, que solo se piden al registrar.
    public function rules(): array
    {
        return $this->reglasAlumno() + [
            // Matrícula: el formato es libre (cada escuela la define a su manera), pero sin espacios y con máximo 30 caracteres.
            'usuario' => ['required', 'string', 'max:30', 'regex:/^\S+$/u'],
            // Contraseña temporal: mínimo 8 caracteres (el sistema propone una y se puede cambiar).
            'contrasena' => ['required', 'string', 'min:8'],
        ];
    }

    // Revisión extra: que la matrícula, el correo, la CURP y el NSS no estén ya registrados.
    public function withValidator(Validator $validador): void
    {
        // null = es un alumno nuevo (no hay nadie a quien excluir); true = también se revisa la matrícula.
        $this->validarDuplicados($validador, null, true);
    }

    // Avisos en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return $this->mensajesAlumno() + [
            'usuario.required' => 'Escribe la matrícula.',
            'usuario.max' => 'La matrícula no puede pasar de 30 caracteres.',
            'usuario.regex' => 'La matrícula no puede contener espacios.',
            'contrasena.required' => 'La contraseña temporal es obligatoria.',
            'contrasena.min' => 'La contraseña temporal debe tener al menos 8 caracteres.',
        ];
    }
}
