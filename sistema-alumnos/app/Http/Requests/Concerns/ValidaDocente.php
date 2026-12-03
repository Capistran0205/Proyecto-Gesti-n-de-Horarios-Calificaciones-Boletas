<?php

namespace App\Http\Requests\Concerns;

use App\Models\Docente;
use App\Models\User;

// Reglas de validación que comparten registrar y modificar docentes.
// Validar es revisar que los datos escritos sean correctos antes de guardarlos.
/** Normalización, reglas y mensajes compartidos por el alta y la edición de docentes. */
trait ValidaDocente
{
    // Nombres sin espacios sobrantes, correo en minúsculas, CURP y RFC en mayúsculas.
    // Los estudios completamente vacíos (filas agregadas y no llenadas) se descartan.
    // Se usa justo antes de validar: los datos limpios reemplazan a los que escribió la persona.
    protected function normalizarDocente(): array
    {
        // Estudios: se limpia el texto de cada fila y se descartan las filas que quedaron totalmente vacías.
        $estudios = collect($this->input('estudios', []))
            ->filter(fn ($estudio) => is_array($estudio))
            ->map(fn ($estudio) => [
                'descripcion' => $this->limpiarTexto($estudio['descripcion'] ?? ''),
                'grado_estudio' => trim((string) ($estudio['grado_estudio'] ?? '')),
            ])
            // Solo se quitan las filas totalmente vacías; las que están a medias se conservan para que la validación avise qué falta.
            ->reject(fn ($estudio) => $estudio['descripcion'] === '' && $estudio['grado_estudio'] === '')
            ->values()
            ->all();

        return [
            'nombre' => $this->limpiarTexto($this->input('nombre')),
            'apellido_pat' => $this->limpiarTexto($this->input('apellido_pat')),
            'apellido_mat' => $this->limpiarTexto($this->input('apellido_mat')) ?: null,
            'correo_electronico' => mb_strtolower(trim((string) $this->input('correo_electronico'))),
            'curp' => mb_strtoupper(trim((string) $this->input('curp'))),
            'rfc' => mb_strtoupper(trim((string) $this->input('rfc'))),
            'estudios' => $estudios,
        ];
    }

    // Quita los espacios del principio y del final, y deja un solo espacio entre palabras.
    protected function limpiarTexto($valor): string
    {
        return preg_replace('/\s+/u', ' ', trim((string) $valor));
    }

    // Reglas que deben cumplir los datos del docente para poder guardarse (obligatorios, tamaño máximo y formato).
    // Los formatos de nombre, CURP y RFC se escriben como listas porque contienen el símbolo "|".
    protected function reglasDocente(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Obligatorio, máximo 60 caracteres, solo letras y espacios
            'apellido_pat' => ['required', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Obligatorio, mismas reglas que el nombre
            'apellido_mat' => ['nullable', 'string', 'max:60', 'regex:' . User::REGEX_NOMBRE_PERSONA], // Opcional; si se escribe, mismas reglas que el nombre
            // Que no esté repetido (número de empleado, correo, CURP y RFC) se revisa en ValidaDuplicadosDocente, para poder avisar si el dato es de un docente dado de baja.
            'correo_electronico' => ['required', 'email', 'max:120'], // Obligatorio y con forma de correo (por ejemplo, nombre@escuela.mx)
            'curp' => ['required', 'regex:' . Docente::REGEX_CURP], // Obligatoria y con el formato oficial de 18 caracteres
            'rfc' => ['required', 'regex:' . Docente::REGEX_RFC], // Obligatorio y con el formato de 13 caracteres
            'id_area_disciplinar' => ['required', 'integer', 'exists:area_disciplinar,id'], // Obligatoria y debe ser un área disciplinar que exista en el catálogo
            'horas_plaza' => ['required', 'integer', 'between:' . Docente::HORAS_PLAZA_MINIMA . ',' . Docente::HORAS_TIEMPO_COMPLETO], // Obligatorias: un número entero entre 2 y 40 (40 es tiempo completo)
            'estudios' => ['required', 'array', 'min:1', 'max:4'], // Debe haber de 1 a 4 estudios
            'estudios.*.descripcion' => ['required', 'string', 'max:120'], // Cada estudio lleva su descripción (máximo 120 caracteres)
            'estudios.*.grado_estudio' => ['required', 'integer', 'between:1,5'], // y su grado, del 1 al 5 (TSU, Licenciatura, Especialidad, Maestría o Doctorado)
        ];
    }
    // Textos que se muestran cuando un dato no cumple una regla (cada mensaje explica qué hay que corregir).
    // La clave dice el campo y la regla; ".*" aplica a cada fila de estudios.
    protected function mensajesDocente(): array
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
            'id_area_disciplinar.required' => 'Selecciona el área disciplinar.',
            'id_area_disciplinar.integer' => 'El área disciplinar no es válida.',
            'id_area_disciplinar.exists' => 'El área disciplinar no es válida.',
            'horas_plaza.required' => 'Escribe las horas de plaza.',
            'horas_plaza.integer' => 'Las horas de plaza deben ser un número entero.',
            'horas_plaza.between' => 'Las horas de plaza deben estar entre 2 y 40.',
            'estudios.required' => 'Registra al menos un estudio.',
            'estudios.array' => 'Los estudios no son válidos.',
            'estudios.min' => 'Registra al menos un estudio.',
            'estudios.max' => 'Solo se pueden registrar hasta 4 estudios.',
            'estudios.*.descripcion.required' => 'Escribe la descripción de cada estudio.',
            'estudios.*.descripcion.max' => 'La descripción de un estudio no puede pasar de 120 caracteres.',
            'estudios.*.grado_estudio.required' => 'Selecciona el grado de cada estudio.',
            'estudios.*.grado_estudio.integer' => 'El grado de un estudio no es válido.',
            'estudios.*.grado_estudio.between' => 'El grado de un estudio no es válido.',
        ];
    }
}
