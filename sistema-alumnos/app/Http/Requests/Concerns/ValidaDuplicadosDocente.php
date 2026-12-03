<?php

namespace App\Http\Requests\Concerns;

use App\Models\Docente;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;

// Revisa que no se repitan datos que deben ser únicos. Sustituye a la regla común de "único" porque, además de avisar que el dato ya existe,
// explica a quién pertenece: a un docente dado de baja (que se puede reactivar) o a una cuenta de otro rol.
/**
 * Reemplaza a la regla "unique": además de avisar que el dato ya existe, indica si pertenece
 * a un docente dado de baja (se puede reactivar) o a una cuenta de otro rol.
 */
trait ValidaDuplicadosDocente
{
    // Agrega un error por cada dato repetido. $idActual es el número del docente que se está modificando (así no se compara contra sí mismo);
    // vale null al registrar uno nuevo. $incluirUsuario indica si también se revisa el número de empleado (solo al registrar, porque después ya no se cambia).
    protected function validarDuplicados(Validator $validador, ?int $idActual, bool $incluirUsuario): void
    {
        // Esta revisión corre después de las demás reglas. Si un dato ya tiene un error de formato, no se busca si está repetido.
        $validador->after(function (Validator $validador) use ($idActual, $incluirUsuario) {
            // Los datos ya limpios que se están validando.
            $datos = $validador->getData();
            // Lista de errores, donde se van agregando los avisos de datos repetidos.
            $errores = $validador->errors();

            // El número de empleado: se busca en todas las cuentas del sistema, porque no puede repetirse entre ningún usuario.
            if ($incluirUsuario && ! $errores->has('usuario')) {
                $dueno = $this->buscarUsuario('usuario', $datos['usuario'] ?? '', $idActual);
                if ($dueno) {
                    $errores->add('usuario', "El número de empleado {$datos['usuario']} ya está registrado" . $this->etiqueta($dueno) . '.');
                }
            }

            // Correo: tampoco puede repetirse en ninguna cuenta del sistema.
            if (! $errores->has('correo_electronico')) {
                $dueno = $this->buscarUsuario('correo_electronico', $datos['correo_electronico'] ?? '', $idActual);
                if ($dueno) {
                    $errores->add('correo_electronico', "El correo {$datos['correo_electronico']} ya está registrado" . $this->etiqueta($dueno) . '.');
                }
            }

            // CURP: se busca entre los docentes.
            if (! $errores->has('curp')) {
                $dueno = $this->buscarDocente('curp', $datos['curp'] ?? '', $idActual);
                if ($dueno) {
                    $errores->add('curp', "La CURP {$datos['curp']} ya está registrada" . $this->etiqueta($dueno) . '.');
                }
            }

            // RFC: se busca entre los docentes.
            if (! $errores->has('rfc')) {
                $dueno = $this->buscarDocente('rfc', $datos['rfc'] ?? '', $idActual);
                if ($dueno) {
                    $errores->add('rfc', "El RFC {$datos['rfc']} ya está registrado" . $this->etiqueta($dueno) . '.');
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

    // Busca entre los docentes si ya existe ese dato y, si lo encuentra, devuelve la cuenta de usuario para conocer su rol y su estado.
    // Se excluye al propio docente que se está modificando.
    private function buscarDocente(string $columna, string $valor, ?int $idActual): ?User
    {
        $docente = Docente::where($columna, $valor)
            ->when($idActual, fn ($consulta) => $consulta->where('id_docente', '!=', $idActual))
            ->first();

        return $docente?->usuario;
    }

    // Texto que se agrega al mensaje para explicar de quién es el dato repetido: de una cuenta de otro rol,
    // de un docente dado de baja, o nada si es de uno activo.
    private function etiqueta(User $dueno): string
    {
        if ((int) $dueno->rol !== User::ROL_DOCENTE) {
            return ' (cuenta de otro rol)';
        }

        return (int) $dueno->estado === User::ESTADO_BAJA ? ' (docente dado de baja)' : '';
    }
}
