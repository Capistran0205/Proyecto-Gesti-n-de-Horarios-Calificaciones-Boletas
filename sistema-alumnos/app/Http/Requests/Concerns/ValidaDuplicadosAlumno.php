<?php

namespace App\Http\Requests\Concerns;

use App\Models\Alumno;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;

// Revisa que no se repitan datos que deben ser únicos. Sustituye a la regla común de "único" porque, además de avisar que el dato ya existe,
// explica a quién pertenece: a un alumno dado de baja (que se puede reactivar) o a una cuenta de otro rol.
/**
 * Reemplaza a la regla "unique": además de avisar que el dato ya existe, indica si pertenece
 * a un alumno dado de baja (se puede reactivar) o a una cuenta de otro rol.
 */
trait ValidaDuplicadosAlumno
{
    // Agrega un error por cada dato repetido. $idActual es el número del alumno que se está modificando (así no se compara contra sí mismo);
    // vale null al registrar uno nuevo. $incluirMatricula indica si también se revisa la matrícula (solo al registrar, porque después ya no se cambia).
    protected function validarDuplicados(Validator $validador, ?int $idActual, bool $incluirMatricula): void
    {
        // Esta revisión corre después de las demás reglas. Si un dato ya tiene un error de formato, no se busca si está repetido.
        $validador->after(function (Validator $validador) use ($idActual, $incluirMatricula) {
            // Los datos ya limpios que se están validando.
            $datos = $validador->getData();
            // Lista de errores, donde se van agregando los avisos de datos repetidos.
            $errores = $validador->errors();

            // La matrícula: se busca en todas las cuentas del sistema, porque no puede repetirse entre ningún usuario.
            if ($incluirMatricula && ! $errores->has('usuario')) {
                $dueno = $this->buscarUsuario('usuario', $datos['usuario'] ?? '', $idActual);
                if ($dueno) {
                    $errores->add('usuario', "La matrícula {$datos['usuario']} ya está registrada" . $this->etiqueta($dueno) . '.');
                }
            }

            // Correo: tampoco puede repetirse en ninguna cuenta del sistema.
            if (! $errores->has('correo_electronico')) {
                $dueno = $this->buscarUsuario('correo_electronico', $datos['correo_electronico'] ?? '', $idActual);
                if ($dueno) {
                    $errores->add('correo_electronico', "El correo {$datos['correo_electronico']} ya está registrado" . $this->etiqueta($dueno) . '.');
                }
            }

            // CURP: se busca entre los alumnos.
            if (! $errores->has('curp')) {
                $dueno = $this->buscarAlumno('curp', $datos['curp'] ?? '', $idActual);
                if ($dueno) {
                    $errores->add('curp', "La CURP {$datos['curp']} ya está registrada" . $this->etiqueta($dueno) . '.');
                }
            }

            // El NSS es opcional: solo se revisa si se capturó
            if (! $errores->has('nss') && ! empty($datos['nss'])) {
                $dueno = $this->buscarAlumno('nss', $datos['nss'], $idActual);
                if ($dueno) {
                    $errores->add('nss', "El NSS {$datos['nss']} ya está registrado" . $this->etiqueta($dueno) . '.');
                }
            }
        });
    }

    // Busca en las cuentas de usuario si ya existe ese dato (usuario o correo). Si se está modificando a alguien, se excluye su propia cuenta.
    private function buscarUsuario(string $columna, string $valor, ?int $idActual): ?User
    {
        return User::where($columna, $valor)
            ->when($idActual, fn ($consulta) => $consulta->where('id', '!=', $idActual))
            ->first();
    }

    // Busca entre los alumnos si ya existe ese dato y, si lo encuentra, devuelve la cuenta de usuario para conocer su rol y su estado.
    // Se excluye al propio alumno que se está modificando.
    private function buscarAlumno(string $columna, string $valor, ?int $idActual): ?User
    {
        $alumno = Alumno::where($columna, $valor)
            ->when($idActual, fn ($consulta) => $consulta->where('id_alumno', '!=', $idActual))
            ->first();

        return $alumno?->usuario;
    }

    // Texto que se agrega al mensaje para explicar de quién es el dato repetido: de una cuenta de otro rol,
    // de un alumno dado de baja, o nada si es de uno activo.
    private function etiqueta(User $dueno): string
    {
        if ((int) $dueno->rol !== User::ROL_ALUMNO) {
            return ' (cuenta de otro rol)';
        }

        return (int) $dueno->estado === User::ESTADO_BAJA ? ' (alumno dado de baja)' : '';
    }
}
