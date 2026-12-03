<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaAlumno;
use App\Http\Requests\Concerns\ValidaDuplicadosAlumno;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Modificar alumno" antes de guardar los cambios.
// La matrícula no se edita (es el usuario con el que inicia sesión) y la contraseña tampoco se toca aquí.
// Con grupo en el periodo vigente tampoco se cambian el semestre ni la especialidad.
class UpdateAlumnoRequest extends FormRequest
{
    // ValidaAlumno trae las reglas de los datos del alumno.
    // ValidaDuplicadosAlumno revisa que correo, CURP y NSS no estén ya registrados en otro alumno.
    use ValidaAlumno, ValidaDuplicadosAlumno;

    // Se limpian los datos escritos antes de revisarlos.
    protected function prepareForValidation(): void
    {
        $datos = $this->normalizarAlumno();

        // Si el alumno ya está en un grupo del periodo en curso, su semestre y su especialidad no se pueden cambiar.
        // El formulario ni siquiera los envía (los muestra bloqueados), y aun así aquí se vuelven a poner los datos guardados, por si alguien intenta cambiarlos a la fuerza.
        $alumno = $this->route('alumno')->alumno;
        if ($alumno && $alumno->grupoVigente()) {
            $datos['semestre'] = (string) $alumno->semestre;
            $datos['id_especialidad'] = $alumno->id_especialidad === null ? null : (string) $alumno->id_especialidad;
        }

        // Los datos ya limpios (y, si aplica, los protegidos) quedan listos para revisarse.
        $this->merge($datos);
    }

    // Mismas reglas que al registrar, pero sin matrícula ni contraseña (esos datos no se cambian aquí).
    public function rules(): array
    {
        return $this->reglasAlumno();
    }

    // Revisa que correo, CURP y NSS no estén repetidos en otro alumno.
    public function withValidator(Validator $validador): void
    {
        // Se le pasa el número del alumno que se está modificando, para que no se compare contra sí mismo.
        $this->validarDuplicados($validador, $this->route('alumno')->id, false);
    }

    // Avisos en español para cada dato que no cumpla una regla.
    public function messages(): array
    {
        return $this->mensajesAlumno();
    }
}
