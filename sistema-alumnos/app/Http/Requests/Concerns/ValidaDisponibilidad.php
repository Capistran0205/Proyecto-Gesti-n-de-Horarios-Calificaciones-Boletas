<?php

namespace App\Http\Requests\Concerns;

use App\Models\Docente;
use Illuminate\Contracts\Validation\Validator;

// Reglas de la disponibilidad semanal del docente: en qué días y entre qué horas puede dar clase.
// La pantalla manda, por cada día, una casilla ("trabaja ese día") y las horas "Desde" y "Hasta". Aquí se revisan esas horas
// y se convierten en bloques de clase (del 1 al 7) para poder guardarlas.
/**
 * Disponibilidad semanal que captura la interfaz: por día, una casilla y un rango "Desde-Hasta":
 *   disponibilidad[día][activo]=1, disponibilidad[día][desde]="15:00", disponibilidad[día][hasta]="21:20".
 * Se guarda en docente.disponibilidad como bloques de clase: { "día": [bloques completamente dentro del rango] }.
 * Un día sin casilla marcada no llega en la petición y queda como [].
 */
trait ValidaDisponibilidad
{
    // Limpia las horas antes de validar: algunos navegadores mandan "15:00:00" (con segundos) y aquí se dejan como "15:00".
    protected function normalizarHorasDisponibilidad(): array
    {
        // Disponibilidad que llegó de la pantalla (una entrada por día).
        $disponibilidad = $this->input('disponibilidad');

        // Si no llegó nada con forma de lista, no hay qué limpiar (la regla "obligatoria" avisará después).
        if (! is_array($disponibilidad)) {
            return [];
        }

        // Se revisa cada día y, dentro de él, las horas "desde" y "hasta".
        foreach ($disponibilidad as $dia => $datos) {
            if (! is_array($datos)) {
                continue;
            }

            foreach (['desde', 'hasta'] as $campo) {
                // Si la hora trae segundos (por ejemplo 15:00:00), se le quitan.
                if (isset($datos[$campo]) && is_string($datos[$campo]) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $datos[$campo])) {
                    $disponibilidad[$dia][$campo] = substr($datos[$campo], 0, 5);
                }
            }
        }

        return ['disponibilidad' => $disponibilidad];
    }

    // Reglas de formato: la disponibilidad es obligatoria y cada día es una lista con su casilla y sus dos horas (en formato hora:minutos).
    protected function reglasDisponibilidad(): array
    {
        return [
            'disponibilidad' => ['required', 'array'],
            'disponibilidad.*' => ['array'],
            'disponibilidad.*.activo' => ['nullable', 'boolean'], // la casilla del día; necesita alguna regla para que no se pierda al guardar
            'disponibilidad.*.desde' => ['nullable', 'date_format:H:i'],
            'disponibilidad.*.hasta' => ['nullable', 'date_format:H:i'],
        ];
    }

    // Reglas de fondo, después de las de formato: debe haber al menos un día, solo de lunes a viernes,
    // y cada día marcado debe tener un horario válido dentro del horario de la escuela.
    protected function validarDisponibilidad(Validator $validador): void
    {
        // Esta revisión corre después de las demás reglas.
        $validador->after(function (Validator $validador) {
            foreach ($validador->errors()->keys() as $llave) {
                if (str_starts_with($llave, 'disponibilidad')) {
                    return; // si ya hay errores de formato, primero se corrigen esos
                }
            }

            // Días y horas de la escuela (vienen de config/horario.php): el inicio del primer bloque y el fin del último.
            $dias = config('horario.dias');
            $bloques = config('horario.bloques');
            $inicioEscolar = $bloques[array_key_first($bloques)]['inicio'];
            $finEscolar = $bloques[array_key_last($bloques)]['fin'];
            // Servirá para saber si se marcó al menos un día.
            $hayDia = false;

            // Se revisa día por día.
            foreach ($validador->getData()['disponibilidad'] ?? [] as $dia => $datos) {
                // El día debe ser un número de lunes (1) a viernes (5).
                if (! isset($dias[(int) $dia]) || (string) (int) $dia !== (string) $dia) {
                    $validador->errors()->add('disponibilidad', 'La disponibilidad solo admite los días de lunes a viernes.');
                    return;
                }

                // Los días sin la casilla marcada no se revisan (quedan sin disponibilidad).
                if (! filter_var($datos['activo'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }

                $hayDia = true;
                $nombre = $dias[(int) $dia];
                $desde = $datos['desde'] ?? null;
                $hasta = $datos['hasta'] ?? null;

                // Un día marcado debe cumplir, en orden: tener las dos horas, estar dentro del horario de la escuela,
                // que "Hasta" sea mayor que "Desde" y que alcance para al menos una clase completa.
                if (! $desde || ! $hasta) {
                    $validador->errors()->add('disponibilidad', "{$nombre}: indica la hora «Desde» y la hora «Hasta».");
                } elseif ($desde < $inicioEscolar || $hasta > $finEscolar) {
                    $validador->errors()->add('disponibilidad', "{$nombre}: el horario debe estar entre {$inicioEscolar} y {$finEscolar}.");
                } elseif ($hasta <= $desde) {
                    $validador->errors()->add('disponibilidad', "{$nombre}: la hora «Hasta» debe ser mayor que «Desde».");
                } elseif (count(Docente::bloquesDelRango($desde, $hasta)) === 0) {
                    $validador->errors()->add('disponibilidad', "{$nombre}: el rango debe incluir al menos un bloque de clase completo (50 minutos).");
                }
            }

            // Debe haber al menos un día marcado.
            if (! $hayDia) {
                $validador->errors()->add('disponibilidad', 'Selecciona al menos un día de disponibilidad.');
            }
        });
    }

    // Convierte lo capturado (rangos de horas) en lo que se guarda: para cada día, la lista de bloques de clase (1 a 7) que quedan completamente dentro del rango.
    // Los días sin casilla quedan como lista vacía; siempre salen los cinco días.
    public function disponibilidadNormalizada(): array
    {
        // Datos ya revisados y aceptados.
        $enviada = $this->validated()['disponibilidad'] ?? [];
        $resultado = [];

        foreach (array_keys(config('horario.dias')) as $dia) {
            $datos = $enviada[$dia] ?? [];
            // Solo los días con la casilla marcada tienen bloques.
            $activo = filter_var($datos['activo'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $resultado[$dia] = $activo ? Docente::bloquesDelRango($datos['desde'], $datos['hasta']) : [];
        }

        return $resultado;
    }

    // Textos que se muestran cuando un dato no cumple una regla (los mensajes de horas más específicos se generan en validarDisponibilidad).
    protected function mensajesDisponibilidad(): array
    {
        return [
            'disponibilidad.required' => 'Define la disponibilidad semanal: selecciona al menos un día.',
            'disponibilidad.array' => 'La disponibilidad no es válida.',
            'disponibilidad.*.array' => 'La disponibilidad de un día no es válida.',
            'disponibilidad.*.activo.boolean' => 'La casilla de un día no es válida.',
            'disponibilidad.*.desde.date_format' => 'La hora «Desde» no es válida.',
            'disponibilidad.*.hasta.date_format' => 'La hora «Hasta» no es válida.',
        ];
    }
}
