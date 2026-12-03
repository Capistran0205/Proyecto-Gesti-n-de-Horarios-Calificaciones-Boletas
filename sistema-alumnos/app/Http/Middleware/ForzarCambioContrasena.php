<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Mientras el usuario conserve la contraseña temporal solo puede cambiarla
class ForzarCambioContrasena
{
    public function handle(Request $request, Closure $next): Response
    {
        // Usuario de la sesión; es null si no hay sesión (esos casos los resuelve el middleware 'auth')
        $usuario = $request->user();

        // Validar si el usuario cuenta con contraseña temporal
        if ($usuario && $usuario->cambio_contrasena_ini) {
            return redirect()->route('contrasena.cambiar'); // Abrir la interfaz para forzar el cambio de contraseña temporal
        }
        // En caso de no haya cambio: la petición continúa hacia el controlador
        return $next($request);
    }
}
