<?php

namespace App\Http\Requests\Concerns;

use App\Models\Alumno;
use App\Models\Grupo;
use App\Models\Salon;
use Illuminate\Validation\Rule;

// Reglas de validación que comparten registrar y modificar grupos.
// Validar es revisar que los datos escritos sean correctos antes de guardarlos.
/** Reglas y mensajes compartidos por el alta y la edición de grupos. */
trait ValidaGrupo
{
    // Limpia los datos antes de revisarlos: la letra se pasa a mayúscula y la especialidad solo se conserva en los grupos de 5.º y 6.º semestre
    // (en los demás se descarta, aunque el formulario la envíe).
    protected function normalizarGrupo(): void
    {
        // Semestre y especialidad que llegaron del formulario.
        $semestre = (int) $this->input('semestre');
        $especialidad = $this->input('id_especialidad');

        // Los datos limpios reemplazan a los que escribió la persona.
        $this->merge([
            'letra' => mb_strtoupper(trim((string) $this->input('letra'))),
            'id_especialidad' => Alumno::semestreRequiereEspecialidad($semestre) && filled($especialidad) ? $especialidad : null,
        ]);
    }

    // Semestre: obligatorio, un número entero entre 1 y 6.
    protected function reglasSemestre(): array
    {
        return ['required', 'integer', 'between:' . Alumno::SEMESTRE_MINIMO . ',' . Alumno::SEMESTRE_MAXIMO];
    }

    // Especialidad: obligatoria solo si el grupo es de 5.º o 6.º semestre; si se manda, debe existir en el catálogo.
    protected function reglasEspecialidad(): array
    {
        return [
            // Obligatoria únicamente cuando el semestre es 5 o 6.
            Rule::requiredIf(fn () => Alumno::semestreRequiereEspecialidad((int) $this->input('semestre'))),
            'nullable', 'integer', 'exists:especialidad,id',
        ];
    }

    // Letra del grupo: una sola letra de la A a la Z que no se repita en el mismo periodo y semestre (no puede haber dos "3°A" en un periodo).
    // $idGrupoActual es el grupo que se está modificando, para que no se compare contra sí mismo.
    protected function reglasLetra(int|string|null $idPeriodo, ?int $idGrupoActual = null): array
    {
        $reglas = ['required', 'string', 'size:1', 'regex:/^[A-Z]$/'];

        // Solo se busca si el grupo ya existe cuando el periodo y el semestre son números válidos; si no, esos campos ya muestran su propio error.
        if (is_numeric($idPeriodo) && is_numeric($this->input('semestre'))) {
            // Regla "no repetido": busca otro grupo con la misma letra en ese periodo y semestre.
            $reglas[] = Rule::unique('grupo', 'letra')
                ->where(fn ($consulta) => $consulta
                    ->where('id_periodo', (int) $idPeriodo)
                    ->where('semestre', (int) $this->input('semestre')))
                ->ignore($idGrupoActual);
        }

        return $reglas;
    }

    // Aula fija del grupo: obligatoria, debe existir, ser un aula normal (las especiales no pueden ser el aula de un grupo) y no estar
    // asignada a otro grupo del mismo periodo. $idGrupoActual es el grupo que se está modificando, para que no se compare contra sí mismo.
    protected function reglasAula(int|string|null $idPeriodo, ?int $idGrupoActual = null): array
    {
        $reglas = [
            'required', 'integer',
            Rule::exists('salon', 'id')->where('tipo', Salon::TIPO_NORMAL),
        ];

        // Solo se busca si el aula ya está en uso cuando el periodo es válido; si no, ese campo ya muestra su propio error.
        if (is_numeric($idPeriodo)) {
            $reglas[] = Rule::unique('grupo', 'id_salon')->where('id_periodo', (int) $idPeriodo)->ignore($idGrupoActual);
        }

        return $reglas;
    }

    // Textos que se muestran cuando un dato no cumple una regla. Reciben el nombre del periodo para decir, por ejemplo,
    // "El grupo 3°A ya está registrado en el periodo Enero 2026 - Junio 2026".
    protected function mensajesGrupo(string $nombrePeriodo): array
    {
        // Nombre del grupo que se intentó registrar (por ejemplo, "3°A"), para usarlo en el mensaje de repetido.
        $nombreGrupo = Alumno::nombreGrupo((int) $this->input('semestre'), (string) $this->input('letra'));

        return [
            'id_periodo.required' => 'Selecciona el periodo.',
            'id_periodo.exists' => 'El periodo seleccionado no existe.',
            'semestre.required' => 'Selecciona el semestre.',
            'semestre.integer' => 'El semestre no es válido.',
            'semestre.between' => 'El semestre debe estar entre 1 y 6.',
            'letra.required' => 'Selecciona la letra del grupo.',
            'letra.size' => 'La letra debe ser un solo carácter.',
            'letra.regex' => 'La letra debe ir de la A a la Z.',
            'letra.unique' => "El grupo {$nombreGrupo} ya está registrado en el periodo {$nombrePeriodo}.",
            'id_especialidad.required' => 'Selecciona la especialidad: los grupos de 5.º y 6.º semestre la llevan.',
            'id_especialidad.exists' => 'La especialidad seleccionada no existe.',
            'id_salon.required' => 'Selecciona el aula del grupo.',
            'id_salon.integer' => 'El aula no es válida.',
            'id_salon.exists' => 'Elige un aula normal de la lista (las aulas especiales no pueden ser el aula de un grupo).',
            'id_salon.unique' => "Esa aula ya está asignada a otro grupo del periodo {$nombrePeriodo}. Elige otra.",
        ];
    }
}