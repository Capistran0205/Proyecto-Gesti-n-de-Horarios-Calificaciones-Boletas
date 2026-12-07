<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\OpcionCaFl;

/**
 * Requisitos para generar la boleta (Plan 13, RN-CAFL-12, confirmada por el PO):
 * - 1.º y 2.º semestre: se bloquea si el alumno no tiene registrado su currículum ampliado (CA).
 * - 3.º en adelante: se bloquea si le falta el CA o la formación laboral (FL).
 * "Falta" quiere decir que el alumno no tiene la opción registrada (alumno.id_opcion_ca / id_opcion_fl);
 * desde qué semestre aplica cada una lo dice Alumno::puedeTenerOpcion().
 * La usan la boleta (vista previa y PDF); "Mis calificaciones" no se bloquea.
 */
class BoletaRequisitosService
{
    /**
     * Opciones que le faltan al alumno para tener boleta: [tipo => nombre], por ejemplo [3 => 'Currículum ampliado'].
     * Lista vacía si cumple.
     */
    public function faltantes(Alumno $alumno): array
    {
        $faltantes = [];

        foreach (OpcionCaFl::TIPOS as $tipo => $nombre) {
            if ($alumno->puedeTenerOpcion($tipo) && $alumno->opcionDeTipo($tipo) === null) {
                $faltantes[$tipo] = $nombre;
            }
        }

        return $faltantes;
    }

    // ¿Tiene registradas todas las opciones que le tocan por su semestre?
    public function cumple(Alumno $alumno): bool
    {
        return $this->faltantes($alumno) === [];
    }

    // Mensaje que dice qué falta ("Falta registrar tu currículum ampliado y tu formación laboral."), o null si no falta nada
    public function mensaje(Alumno $alumno): ?string
    {
        $faltantes = array_values(array_map('mb_strtolower', $this->faltantes($alumno)));

        if ($faltantes === []) {
            return null;
        }

        $texto = implode(' y ', array_map(fn ($nombre) => "tu {$nombre}", $faltantes));

        return "No se puede generar la boleta: falta registrar {$texto}. Elígelo en tu sección de currículo si ya te toca, o avisa al administrador.";
    }
}
