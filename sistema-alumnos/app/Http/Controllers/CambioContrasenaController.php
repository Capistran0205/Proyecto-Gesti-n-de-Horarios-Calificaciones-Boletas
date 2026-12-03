<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

// Cambio obligatorio de la contraseña temporal (primer inicio de sesión)
class CambioContrasenaController extends Controller
{
    // Muestra el formulario solo si la cuenta aún usa la contraseña temporal
    public function mostrar(Request $request)
    {
        // Quien ya la cambió no tiene nada que hacer aquí
        if (! $request->user()->cambio_contrasena_ini) {
            return redirect()->route('panel');
        }

        return view('auth.cambiar-contrasena');
    }

    // Guarda la nueva contraseña y libera el acceso al resto del sistema (no inicia sesión solo devuelve el control para que el usuario vuelva a iniciar sesión)
    public function actualizar(Request $request)
    {
        // Usuario autenticado de esta sesión (la ruta debe estar bajo el middleware 'auth')
        $usuario = $request->user();

        // mínimo 8 caracteres; 'confirmed' exige el campo contrasena_confirmation
        $datos = $request->validate([
            'contrasena' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'contrasena.required' => 'Escribe tu nueva contraseña.',
            'contrasena.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'contrasena.confirmed' => 'Las contraseñas no coinciden. Vuelve a escribirlas.',
        ]);

        // La contraseña guardada aún es la temporal: la nueva no puede ser igual
        if (Hash::check($datos['contrasena'], $usuario->contrasena)) {
            return back()->withErrors(['contrasena' => 'La nueva contraseña debe ser distinta de la contraseña temporal.']);
        }

        // Guarda la nueva contraseña y apaga la bandera del primer ingreso
        $usuario->update([
            'contrasena' => $datos['contrasena'], // el cast 'hashed' la guarda hasheada
            'cambio_contrasena_ini' => false,
        ]);

        // Nuevo ID de sesión tras cambiar la credencial
        $request->session()->regenerate();

        return redirect()->route('panel')->with('exito', 'Tu contraseña se actualizó correctamente.');
    }
}