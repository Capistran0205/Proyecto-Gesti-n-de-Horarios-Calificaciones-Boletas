<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaDuplicadosAdministrador;
use App\Models\Administrador;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Nuevo administrador" antes de guardarlos.
// Si algo está mal, la persona regresa al formulario con los avisos de qué corregir.
class StoreAdministradorRequest extends FormRequest
{
    // ValidaDuplicadosAdministrador revisa que número de empleado, correo, CURP y RFC no estén ya registrados.
    use ValidaDuplicadosAdministrador;

    // Antes de validar se limpian los datos: sin espacios de más, correo en minúsculas, CURP y RFC en mayúsculas.
    protected function prepareForValidation(): void
    {
        $this->merge([
            'usuario' => trim((string) $this->input('usuario')),
            'nombre' => $this->limpiarNombre($this->input('nombre')),
            'apellido_pat' => $this->limpiarNombre($this->input('apellido_pat')),
            'apellido_mat' => $this->limpiarNombre($this->input('apellido_mat')) ?: null,
            'correo_electronico' => mb_strtolower(trim((string) $this->input('correo_electronico'))),
            'curp' => mb_strtoupper(trim((string) $this->input('curp'))),
            'rfc' => mb_strtoupper(trim((string) $this->input('rfc'))),
        ]);
    }

    // Quita los espacios del principio y del final, y deja un solo espacio entre palabras.
    private function limpiarNombre($valor): string
    {
        return preg_replace('/\s+/u', ' ', trim((string) $valor));
    }
    // Reglas de los datos del administrador: obligatorios, tamaño máximo y formato (el apellido materno es opcional).
    // Incluye el número de empleado y la contraseña temporal, que solo se piden al registrar.
    public function rules(): array
    {
        // Que no estén repetidos (número de empleado, correo, CURP y RFC) se revisa más abajo, en withValidator,
        // para poder avisar si el dato es de un administrador dado de baja.
        return [
            'usuario' => ['required', 'digits_between:4,30'], // Obligatorio y solo números, de 4 a 30 dígitos (es con lo que entra al sistema)
            'nombre' => ['required', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Obligatorio, máximo 60 caracteres, solo letras y espacios
            'apellido_pat' => ['required', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Obligatorio, mismas reglas que el nombre
            'apellido_mat' => ['nullable', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Opcional; si se escribe, mismas reglas que el nombre
            'correo_electronico' => ['required', 'email', 'max:120'], // Obligatorio y con forma de correo (por ejemplo, nombre@escuela.mx)
            'curp' => ['required', 'regex:' . Administrador::REGEX_CURP], // Obligatoria y con el formato oficial de 18 caracteres
            'rfc' => ['required', 'regex:' . Administrador::REGEX_RFC], // Obligatorio y con el formato de 13 caracteres
            'contrasena' => ['required', 'string', 'min:8'], // Contraseña temporal: obligatoria y de mínimo 8 caracteres
        ];
    }
    // Revisión extra, después de las reglas anteriores: que el número de empleado, el correo, la CURP y el RFC no estén repetidos.
    public function withValidator(Validator $validador): void
    {
        // null = es un administrador nuevo (no hay nadie a quien excluir); true = también se revisa el número de empleado.
        $this->validarDuplicados($validador, null, true);
    }
    // Avisos en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return [
            'usuario.required' => 'Escribe el número de empleado.',
            'usuario.digits_between' => 'El número de empleado solo puede contener números (de 4 a 30 dígitos).',
            'nombre.required' => 'Escribe el nombre.',
            'nombre.max' => 'El nombre no puede pasar de 60 caracteres.',
            'nombre.regex' => 'El nombre solo puede contener letras y espacios.',
            'apellido_pat.required' => 'Escribe el apellido paterno.',
            'apellido_pat.max' => 'El apellido paterno no puede pasar de 60 caracteres.',
            'apellido_pat.regex' => 'El apellido paterno solo puede contener letras y espacios.',
            'apellido_mat.max' => 'El apellido materno no puede pasar de 60 caracteres.',
            'apellido_mat.regex' => 'El apellido materno solo puede contener letras y espacios.',
            'correo_electronico.required' => 'Escribe el correo electrónico.',
            'correo_electronico.email' => 'Escribe un correo electrónico válido.',
            'correo_electronico.max' => 'El correo no puede pasar de 120 caracteres.',
            'curp.required' => 'Escribe la CURP.',
            'curp.regex' => 'La CURP no tiene un formato válido (18 caracteres).',
            'rfc.required' => 'Escribe el RFC.',
            'rfc.regex' => 'El RFC no tiene un formato válido (13 caracteres).',
            'contrasena.required' => 'La contraseña temporal es obligatoria.',
            'contrasena.min' => 'La contraseña temporal debe tener al menos 8 caracteres.',
        ];
    }
}
