<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaDuplicadosAdministrador;
use App\Models\Administrador;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Modificar administrador". El número de empleado no se edita (en la pantalla solo se muestra)
// y la contraseña tampoco se toca aquí.
class UpdateAdministradorRequest extends FormRequest
{
    // ValidaDuplicadosAdministrador revisa que correo, CURP y RFC no estén ya registrados en otro administrador.
    use ValidaDuplicadosAdministrador;

    // Antes de validar se limpian los datos: sin espacios de más, correo en minúsculas, CURP y RFC en mayúsculas.
    protected function prepareForValidation(): void
    {
        $this->merge([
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

    // Reglas de los datos: obligatorios, tamaño máximo y formato (el apellido materno es opcional).
    // Que no estén repetidos se revisa más abajo, en withValidator.
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Obligatorio, máximo 60 caracteres, solo letras y espacios
            'apellido_pat' => ['required', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Obligatorio, mismas reglas que el nombre
            'apellido_mat' => ['nullable', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Opcional; si se escribe, mismas reglas que el nombre
            'correo_electronico' => ['required', 'email', 'max:120'], // Obligatorio y con forma de correo (por ejemplo, nombre@escuela.mx)
            'curp' => ['required', 'regex:' . Administrador::REGEX_CURP], // Obligatoria y con el formato oficial de 18 caracteres
            'rfc' => ['required', 'regex:' . Administrador::REGEX_RFC], // Obligatorio y con el formato de 13 caracteres
        ];
    }
    // Revisión extra, después de las reglas anteriores: que correo, CURP y RFC no estén repetidos en otro administrador.
    public function withValidator(Validator $validador): void
    {
        // Se le pasa el número del administrador que se está modificando, para que no se compare contra sí mismo.
        // false = no se revisa el número de empleado, porque aquí no se cambia.
        $this->validarDuplicados($validador, $this->route('usuario')->id, false);
    }
    // Avisos en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return [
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
        ];
    }
}
