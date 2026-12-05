<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaDocente;
use App\Http\Requests\Concerns\ValidaDuplicadosDocente;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Modificar docente". El número de empleado no se edita (es con lo que el docente inicia sesión).
// La contraseña, la disponibilidad y las materias que puede impartir tampoco se tocan aquí:
// la disponibilidad se cambia en su propia pantalla y las materias las elige el docente (o el administrador) en la suya.
class UpdateDocenteRequest extends FormRequest
{
    // ValidaDocente trae la limpieza, las reglas y los mensajes (los mismos del alta, sin lo exclusivo del alta).
    // ValidaDuplicadosDocente revisa que correo, CURP y RFC no estén ya registrados en otro docente.
    use ValidaDocente, ValidaDuplicadosDocente;

    // Antes de validar se limpian los datos: sin espacios de más, correo en minúsculas, CURP y RFC en mayúsculas, y se descartan las filas de estudios vacías.
    protected function prepareForValidation(): void
    {
        $this->merge($this->normalizarDocente());
    }

    // Reglas de los datos del docente: nombre, correo, CURP, RFC, área, horas de plaza y estudios (sin número de empleado ni contraseña).
    public function rules(): array
    {
        return $this->reglasDocente();
    }

    // Revisión extra, después de las reglas anteriores: que correo, CURP y RFC no estén repetidos en otro docente.
    public function withValidator(Validator $validador): void
    {
        // Se le pasa el número del docente que se está modificando, para que su propio correo, CURP o RFC no cuenten como repetidos.
        // false = no se revisa el número de empleado, porque aquí no se cambia.
        $this->validarDuplicados($validador, $this->route('docente')->id, false);
    }

    // Avisos en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return $this->mensajesDocente();
    }
}
