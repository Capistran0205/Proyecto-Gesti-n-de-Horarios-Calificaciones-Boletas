<?php

namespace App\Http\Requests\Concerns;

use App\Models\PeriodoEscolar;
use Illuminate\Contracts\Validation\Validator;

// Reglas de validación que comparten registrar y modificar periodos escolares: limpia el nombre,
// revisa que las fechas no se empalmen con otro periodo y define los mensajes de aviso.
/** Reglas y mensajes compartidos por el alta y la edición de periodos escolares. */
trait ValidaPeriodoEscolar
{
    // Limpia el nombre del periodo para que tenga el formato "Mes Año - Mes Año" (por ejemplo, "Enero 2026 - Junio 2026"):
    // cambia los guiones largos por un guion normal, deja un solo espacio entre palabras y pone cada mes con inicial mayúscula.
    protected function normalizarNombrePeriodo(): void
    {
        // Nombre sin espacios al principio ni al final.
        $nombre = trim((string) $this->input('nombre'));
        // Cualquier tipo de guion (corto o largo) queda como " - ", con un espacio a cada lado.
        $nombre = preg_replace('/\s*[-–—]\s*/u', ' - ', $nombre);
        // Los espacios repetidos se juntan en uno solo.
        $nombre = preg_replace('/\s+/u', ' ', $nombre);

        // Los datos limpios reemplazan a los que escribió la persona.
        $this->merge([
            // Todo se pasa a minúsculas y luego cada palabra lleva inicial mayúscula (así los meses quedan "Enero", "Junio"...).
            'nombre' => mb_convert_case(mb_strtolower($nombre), MB_CASE_TITLE),
            'fecha_inicio' => trim((string) $this->input('fecha_inicio')),
            'fecha_fin' => trim((string) $this->input('fecha_fin')),
        ]);
    }

    // Revisa que el periodo no se empalme con otro: no pueden compartir ni un solo día.
    // $idActual es el periodo que se está modificando, para que no se compare contra sí mismo (vale null al registrar uno nuevo).
    protected function validarTraslape(Validator $validador, ?int $idActual): void
    {
        // Esta revisión corre después de las demás reglas.
        $validador->after(function (Validator $validador) use ($idActual) {
            // Si las fechas ya tienen un error (por ejemplo, un formato inválido), no se comparan con otros periodos.
            if ($validador->errors()->hasAny(['fecha_inicio', 'fecha_fin'])) {
                return;
            }

            $datos = $validador->getData();
            // Busca otro periodo que comparta algún día con estas fechas (sin contar el propio periodo si se está modificando).
            $otro = PeriodoEscolar::traslapados($datos['fecha_inicio'], $datos['fecha_fin'])
                ->when($idActual, fn ($consulta) => $consulta->where('id', '!=', $idActual))
                ->first();

            // Si lo encuentra, avisa con qué periodo se empalma y en qué fechas.
            if ($otro) {
                $validador->errors()->add('fecha_inicio', "Las fechas se traslapan con el periodo {$otro->nombre} ({$otro->fecha_inicio->format('d/m/Y')} al {$otro->fecha_fin->format('d/m/Y')}).");
            }
        });
    }

    // Textos que se muestran cuando un dato no cumple una regla (cada mensaje explica qué hay que corregir).
    protected function mensajesPeriodo(): array
    {
        return [
            'nombre.required' => 'Escribe el nombre del periodo.',
            'nombre.max' => 'El nombre no puede pasar de 40 caracteres.',
            'nombre.regex' => 'El nombre debe tener el formato "Mes Año - Mes Año", por ejemplo: Enero 2026 - Junio 2026.',
            'nombre.unique' => 'Ya existe un periodo con ese nombre.',
            'fecha_inicio.required' => 'Selecciona la fecha de inicio.',
            'fecha_inicio.date_format' => 'La fecha de inicio no es válida.',
            'fecha_fin.required' => 'Selecciona la fecha de fin.',
            'fecha_fin.date_format' => 'La fecha de fin no es válida.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la fecha de inicio.',
        ];
    }
}
