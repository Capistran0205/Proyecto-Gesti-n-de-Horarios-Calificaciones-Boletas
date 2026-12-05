<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidaGrupo;
use App\Models\PeriodoEscolar;
use Illuminate\Foundation\Http\FormRequest;

// Revisa los datos del formulario "Nuevo grupo", incluida el aula fija del grupo. La capacidad no se recibe: el administrador siempre crea el grupo con 40
// y el controlador la fija (solo el SuperUsuario puede cambiarla después).
class StoreGrupoRequest extends FormRequest
{
    // ValidaGrupo trae las reglas de semestre, letra y especialidad, y sus mensajes (los comparte con UpdateGrupoRequest).
    use ValidaGrupo;

    // Antes de validar se limpian los datos: la letra en mayúscula y la especialidad solo en 5.º y 6.º semestre.
    protected function prepareForValidation(): void
    {
        $this->normalizarGrupo();
    }

    // Reglas: periodo, semestre, letra (que no se repita en ese periodo y semestre) y especialidad (solo en 5.º y 6.º).
    public function rules(): array
    {
        return [
            'id_periodo' => ['required', 'integer', 'exists:periodo_escolar,id'], // Obligatorio y debe ser un periodo que exista
            'semestre' => $this->reglasSemestre(),
            'letra' => $this->reglasLetra($this->input('id_periodo')),
            'id_especialidad' => $this->reglasEspecialidad(),
            'id_salon' => $this->reglasAula($this->input('id_periodo')), // Aula fija del grupo: normal y sin otro grupo en ese periodo
        ];
    }

    // Textos de aviso en español. Se busca el nombre del periodo elegido para poder decir, por ejemplo,
    // "El grupo 3°A ya está registrado en el periodo Enero 2026 - Junio 2026".
    public function messages(): array
    {
        // Nombre del periodo elegido (queda vacío si todavía no se eligió uno válido).
        $periodo = is_numeric($this->input('id_periodo')) ? PeriodoEscolar::find((int) $this->input('id_periodo')) : null;

        return $this->mensajesGrupo($periodo?->nombre ?? '');
    }
}