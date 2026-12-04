<?php

namespace App\Http\Requests\Concerns;

use App\Models\PeriodoEscolar;
use Illuminate\Contracts\Validation\Validator;

// Reglas de validación que comparten registrar y modificar periodos escolares: limpia el nombre,
// revisa que las fechas no se empalmen con otro periodo y define los mensajes de aviso.
/** Reglas y mensajes compartidos por el alta y la edición de periodos escolares. */
trait ValidaPeriodoEscolar
{
    // Limpia el nombre del periodo para que tenga el formato correcto (por ejemplo, "Enero2026-Julio2026", "Ene26-Jul26" o "26-27"):
    // cambia los guiones largos por un guion normal, quita todos los espacios (así también se acepta "Enero 2026 - Julio 2026")
    // y pone cada mes con inicial mayúscula y lo demás en minúscula.
    protected function normalizarNombrePeriodo(): void
    {
        // Nombre sin espacios al principio ni al final.
        $nombre = trim((string) $this->input('nombre'));
        // Cualquier tipo de guion (corto o largo) queda como un guion normal.
        $nombre = preg_replace('/[-–—]/u', '-', $nombre);
        // Se quitan todos los espacios: el formato correcto no lleva ninguno.
        $nombre = preg_replace('/\s+/u', '', $nombre);
        // Cada mes queda con inicial mayúscula y el resto en minúscula (así "AGOSTO26" o "ago26" quedan "Agosto26" y "Ago26").
        $nombre = preg_replace_callback('/\p{L}+/u', fn ($mes) => mb_convert_case(mb_strtolower($mes[0]), MB_CASE_TITLE), $nombre);

        // Los datos limpios reemplazan a los que escribió la persona.
        $this->merge([
            'nombre' => $nombre,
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

            // Si lo encuentra, avisa con qué periodo se empalma y en qué fechas. Este aviso no es de un solo campo, por eso lleva su propia clave ("traslape"):
            // la pantalla lo muestra en un recuadro debajo de las dos fechas.
            if ($otro) {
                $validador->errors()->add('traslape', "Las fechas se traslapan con «{$otro->nombre}» ({$otro->rango_texto}). Los periodos no pueden cruzarse.");
            }
        });
    }

    // Textos que se muestran cuando un dato no cumple una regla (cada mensaje explica qué hay que corregir).
    protected function mensajesPeriodo(): array
    {
        return [
            'nombre.required' => 'Escribe el nombre del periodo.',
            'nombre.max' => 'El nombre no puede pasar de 40 caracteres.',
            'nombre.regex' => 'El nombre no tiene un formato válido. Escribe el mes (completo o sus 3 primeras letras) y el año (4 dígitos o los 2 últimos) de cada lado del guion, por ejemplo Enero2026-Julio2026 o Ene26-Jul26. También se acepta solo el año con 2 dígitos, por ejemplo 26-27.',
            'nombre.unique' => 'Ya existe un periodo con ese nombre.',
            'fecha_inicio.required' => 'Selecciona la fecha de inicio.',
            'fecha_inicio.date_format' => 'La fecha de inicio no es válida.',
            'fecha_fin.required' => 'Selecciona la fecha de fin.',
            'fecha_fin.date_format' => 'La fecha de fin no es válida.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la fecha de inicio.',
        ];
    }
}
