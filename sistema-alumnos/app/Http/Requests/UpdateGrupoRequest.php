<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaGrupo;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Modificar grupo". El administrador cambia la letra y, solo si el grupo no tiene alumnos ni clases en su horario,
// el semestre y la especialidad. También cambia el aula fija del grupo (si la tiene); sus clases se mueven con ella.
// El periodo y la capacidad no se editan aquí (la capacidad es del SuperUsuario).
class UpdateGrupoRequest extends FormRequest
{
    // ValidaGrupo trae las reglas de semestre, letra y especialidad, y sus mensajes (los comparte con StoreGrupoRequest).
    use ValidaGrupo;

    // Antes de validar se protegen los datos que no se pueden cambiar y se limpian los demás.
    protected function prepareForValidation(): void
    {
        $grupo = $this->route('grupo');

        // Si el grupo ya tiene alumnos inscritos o clases en su horario, se ignora lo que llegue de semestre y especialidad y se ponen los que ya tenía
        // (las materias del horario y los alumnos ya dependen de ese semestre y de esa especialidad).
        if ($grupo->alumnos()->exists() || $grupo->tieneClases()) {
            $this->merge([
                'semestre' => $grupo->semestre,
                'id_especialidad' => $grupo->id_especialidad,
            ]);
        }

        // Después, la letra se pasa a mayúscula y la especialidad se deja solo en 5.º y 6.º semestre.
        $this->normalizarGrupo();
    }

    // Reglas: semestre, letra y especialidad. La letra no puede repetirse en el mismo periodo y semestre (sin contar el propio grupo).
    public function rules(): array
    {
        $grupo = $this->route('grupo');

        $reglas = [
            'semestre' => $this->reglasSemestre(),
            'letra' => $this->reglasLetra($grupo->id_periodo, $grupo->id),
            'id_especialidad' => $this->reglasEspecialidad(),
        ];

        // El aula solo se pide (y se puede cambiar) en los grupos que ya tienen aula fija. Los grupos anteriores a ese cambio
        // no la tienen: no se les exige ni se les asigna aquí, y lo que llegue de aula se ignora (no entra en los datos validados).
        if ($grupo->tieneAulaFija()) {
            $reglas['id_salon'] = $this->reglasAula($grupo->id_periodo, $grupo->id);
        }

        return $reglas;
    }

    // Avisos en español. Se usa el nombre del periodo del grupo para el mensaje de grupo repetido.
    public function messages(): array
    {
        return $this->mensajesGrupo($this->route('grupo')->periodo->nombre);
    }
}