<?php

namespace App\Http\Requests\Concerns;

use App\Models\Administrador;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;

// Revisa que no se repitan datos que deben ser únicos (número de empleado, correo, CURP y RFC) al registrar o modificar un administrador.
// Sustituye a la regla común de "único" porque explica a quién pertenece el dato repetido.
/**
 * Reemplaza a la regla "unique": además de avisar que el dato ya existe,
 * indica si pertenece a un administrador dado de baja (se puede reactivar).
 */
trait ValidaDuplicadosAdministrador
{
    // Agrega un error por cada dato repetido. $idActual es el número del administrador que se está modificando (así no se compara contra sí mismo);
    // vale null al registrar uno nuevo. $incluirUsuario indica si también se revisa el número de empleado (solo al registrar, porque después ya no se cambia).
    protected function validarDuplicados(Validator $validador, ?int $idActual, bool $incluirUsuario): void
    {
        // Esta revisión corre después de las demás reglas, aunque alguna haya fallado. Si un dato ya tiene un error de formato, no se busca si está repetido.
        $validador->after(function (Validator $validador) use ($idActual, $incluirUsuario) {
            $datos = $validador->getData(); // Datos ya limpios (se prepararon antes de validar)
            $errores = $validador->errors(); // Lista de errores, donde se agregan los avisos de datos repetidos

            // Número de empleado: se busca en todas las cuentas del sistema (no puede repetirse entre ningún usuario), por eso el dato repetido podría ser de otro rol.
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
            // CURP: se busca solo entre los administradores.
            if (! $errores->has('curp')) {
                $dueno = $this->buscarAdministrador('curp', $datos['curp'] ?? '', $idActual);
                if ($dueno) {
                    $errores->add('curp', "La CURP {$datos['curp']} ya está registrada" . $this->etiqueta($dueno) . '.');
                }
            }

            // RFC: también se busca solo entre los administradores.
            if (! $errores->has('rfc')) {
                $dueno = $this->buscarAdministrador('rfc', $datos['rfc'] ?? '', $idActual);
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
    // Busca entre los administradores si ya existe ese dato (CURP o RFC) y, si lo encuentra, devuelve su cuenta de usuario para conocer su rol y su estado.
    // Se excluye al propio administrador que se está modificando.
    private function buscarAdministrador(string $columna, string $valor, ?int $idActual): ?User
    {
        $administrador = Administrador::where($columna, $valor)
            ->when($idActual, fn ($consulta) => $consulta->where('id_admin', '!=', $idActual))
            ->first();

        return $administrador?->usuario;
    }
    // Texto que se agrega al mensaje para explicar de quién es el dato repetido: de una cuenta de otro rol,
    // de un administrador dado de baja, o nada si es de uno activo.
    private function etiqueta(User $dueno): string
    {
        if ((int) $dueno->rol !== User::ROL_ADMINISTRADOR) {
            return ' (cuenta de otro rol)';
        }

        return (int) $dueno->estado === User::ESTADO_BAJA ? ' (administrador dado de baja)' : '';
    }
}
