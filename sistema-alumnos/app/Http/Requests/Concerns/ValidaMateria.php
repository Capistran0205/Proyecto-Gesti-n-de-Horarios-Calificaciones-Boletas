<?php

namespace App\Http\Requests\Concerns;

use App\Models\Materia;
use App\Models\OpcionCaFl;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

// Reglas de validación que comparten registrar y modificar materias.
// Validar es revisar que los datos escritos sean correctos antes de guardarlos.
/** Reglas y mensajes compartidos por el alta y la edición de materias. */
trait ValidaMateria
{
    // Limpia los datos antes de revisarlos: quita espacios de más del nombre, pone la clave en mayúsculas
    // y deja la especialidad vacía si la materia no es de especialidad (tronco común, currículum ampliado o formación laboral).
    protected function normalizarMateria(): void
    {
        $datos = [
            // Quita los espacios del principio y del final, y deja un solo espacio entre palabras
            'nombre' => preg_replace('/\s+/u', ' ', trim((string) $this->input('nombre'))),
            // La clave se pasa a mayúsculas antes de revisar si está repetida: así se compara igual que como se guarda
            'clave' => mb_strtoupper(trim((string) $this->input('clave'))),
        ];
        // Solo las materias de especialidad llevan especialidad (la base de datos también lo exige): en los demás tipos, si llega una, se descarta.
        // Si la especialidad llega vacía, se deja en blanco (null).
        if ($this->filled('tipo') && (string) $this->input('tipo') !== (string) Materia::TIPO_ESPECIALIDAD) {
            $datos['id_especialidad'] = null;
        } elseif ($this->input('id_especialidad') === '') {
            $datos['id_especialidad'] = null;
        }
        // Lo mismo con la opción de CA/FL (Plan 13): solo la llevan los tipos currículum ampliado y formación laboral
        if ($this->filled('tipo') && ! Materia::esTipoDeOpcion((int) $this->input('tipo'))) {
            $datos['id_opcion'] = null;
        } elseif ($this->input('id_opcion') === '') {
            $datos['id_opcion'] = null;
        }

        $this->merge($datos);
    }

    // Reglas que deben cumplir los datos de la materia (obligatorios, tamaño máximo y formato). Cada formulario manda la regla de "clave no repetida";
    // al modificar, esa regla ya excluye a la propia materia.
    protected function reglasMateria(Unique $claveUnica): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'], // Obligatorio, máximo 120 caracteres
            'clave' => ['required', 'string', 'max:20', $claveUnica], // Obligatoria, máximo 20 caracteres y que no esté repetida
            'horas_semana' => ['required', 'integer', 'between:1,10'], // Obligatorias: un número entero entre 1 y 10
            'tipo' => ['required', 'integer', 'in:' . implode(',', array_keys(Materia::TIPOS))], // Obligatorio: uno de los tipos de materia (tronco común, especialidad, currículum ampliado o formación laboral)
            'semestre' => ['required', 'integer', 'between:1,6'], // Obligatorio: del 1 al 6
            'id_area_disciplinar' => ['required', 'integer', 'exists:area_disciplinar,id'], // Obligatoria y debe existir en el catálogo
            // Especialidad: obligatoria si la materia es de especialidad, no permitida en los demás tipos, y debe existir en el catálogo.
            'id_especialidad' => [
                'nullable',
                'required_if:tipo,' . Materia::TIPO_ESPECIALIDAD,
                'prohibited_unless:tipo,' . Materia::TIPO_ESPECIALIDAD,
                'integer',
                'exists:especialidad,id',
            ],
            // Opción de CA/FL (Plan 13): obligatoria en los tipos 3 y 4, no permitida en los demás, y del mismo tipo que la materia
            'id_opcion' => [
                'nullable',
                'required_if:tipo,' . Materia::TIPO_CURRICULUM_AMPLIADO . ',' . Materia::TIPO_FORMACION_LABORAL,
                'prohibited_unless:tipo,' . Materia::TIPO_CURRICULUM_AMPLIADO . ',' . Materia::TIPO_FORMACION_LABORAL,
                'integer',
                Rule::exists('opcion_ca_fl', 'id')->where('tipo', (int) $this->input('tipo')),
            ],
        ];
    }

    // Reglas que dependen de varios campos a la vez. $idActual es la materia que se está modificando,
    // para que no se compare contra sí misma (vale null al registrar una nueva).
    protected function validarMateria(Validator $validador, ?int $idActual): void
    {
        // Esta revisión corre después de las demás reglas, aunque alguna haya fallado.
        $validador->after(function (Validator $validador) use ($idActual) {
            $errores = $validador->errors();
            $datos = $validador->getData();

            // Cada comprobación se omite si alguno de los campos que usa ya tiene un error de formato (primero se corrige ese).
            // Regla: las materias de especialidad solo existen en 5.º y 6.º semestre (la base de datos también lo exige). Los demás tipos existen en cualquier semestre.
            if (! $errores->hasAny(['tipo', 'semestre'])
                && (int) $datos['tipo'] === Materia::TIPO_ESPECIALIDAD && (int) $datos['semestre'] < 5) {
                $errores->add('semestre', 'Las materias de especialidad solo existen en 5.º y 6.º semestre.');
            }

            // Regla: el nombre no puede repetirse dentro del mismo semestre. No importan las mayúsculas y también cuentan las materias dadas de baja.
            if (! $errores->hasAny(['nombre', 'semestre'])) {
                // Se pasa todo a minúsculas para comparar sin distinguir mayúsculas de minúsculas.
                $repetida = Materia::where('semestre', (int) $datos['semestre'])
                    ->whereRaw('lower(nombre) = ?', [mb_strtolower($datos['nombre'])])
                    ->when($idActual, fn ($consulta) => $consulta->where('id', '!=', $idActual))
                    ->first();

                // Si ya existe otra materia con ese nombre en el semestre, se avisa cuál es.
                if ($repetida) {
                    $errores->add('nombre', "Ya existe una materia llamada «{$repetida->nombre}» en el semestre {$repetida->semestre}.");
                }
            }

            // Reglas de CA/FL (Plan 13): la CA solo tiene materias en 1.º y 2.º, la FL de 3.º a 6.º,
            // y cada opción tiene una sola materia por semestre (la base de datos también lo exige).
            if (! $errores->hasAny(['tipo', 'semestre', 'id_opcion']) && Materia::esTipoDeOpcion((int) $datos['tipo'])) {
                $tipo = (int) $datos['tipo'];
                $semestres = OpcionCaFl::SEMESTRES[$tipo];

                if (! in_array((int) $datos['semestre'], $semestres, true)) {
                    $errores->add('semestre', 'Las materias de ' . OpcionCaFl::TIPOS[$tipo] . ' solo existen de '
                        . reset($semestres) . '.º a ' . end($semestres) . '.º semestre.');
                } else {
                    $ocupada = Materia::where('id_opcion', (int) $datos['id_opcion'])
                        ->where('semestre', (int) $datos['semestre'])
                        ->when($idActual, fn ($consulta) => $consulta->where('id', '!=', $idActual))
                        ->first();

                    if ($ocupada) {
                        $errores->add('id_opcion', "Esa opción ya tiene su materia de {$ocupada->semestre}.º semestre: «{$ocupada->nombre}» ({$ocupada->clave}).");
                    }
                }
            }
        });
    }
    // Textos que se muestran cuando un dato no cumple una regla (cada mensaje explica qué hay que corregir).
    protected function mensajesMateria(): array
    {
        return [
            'nombre.required' => 'Escribe el nombre de la materia.',
            'nombre.max' => 'El nombre no puede pasar de 120 caracteres.',
            'clave.required' => 'Escribe la clave de la materia.',
            'clave.max' => 'La clave no puede pasar de 20 caracteres.',
            'clave.unique' => 'La clave :input ya está registrada.',
            'horas_semana.required' => 'Escribe las horas semanales.',
            'horas_semana.integer' => 'Las horas semanales deben ser un número entero.',
            'horas_semana.between' => 'Las horas semanales deben estar entre 1 y 10.',
            'tipo.required' => 'Selecciona el tipo de materia.',
            'tipo.integer' => 'El tipo de materia no es válido.',
            'tipo.in' => 'El tipo de materia no es válido.',
            'semestre.required' => 'Selecciona el semestre.',
            'semestre.integer' => 'El semestre no es válido.',
            'semestre.between' => 'El semestre debe estar entre 1 y 6.',
            'id_area_disciplinar.required' => 'Selecciona el área disciplinar.',
            'id_area_disciplinar.integer' => 'El área disciplinar no es válida.',
            'id_area_disciplinar.exists' => 'El área disciplinar no es válida.',
            'id_especialidad.required_if' => 'Selecciona la especialidad: las materias de especialidad la requieren.',
            'id_especialidad.prohibited_unless' => 'Solo las materias de especialidad llevan especialidad.',
            'id_especialidad.integer' => 'La especialidad no es válida.',
            'id_especialidad.exists' => 'La especialidad no es válida.',
            'id_opcion.required_if' => 'Selecciona la opción: las materias de currículum ampliado y de formación laboral pertenecen a una.',
            'id_opcion.prohibited_unless' => 'Solo las materias de currículum ampliado y de formación laboral llevan opción.',
            'id_opcion.integer' => 'La opción no es válida.',
            'id_opcion.exists' => 'La opción no es válida para el tipo de materia elegido.',
        ];
    }
}
