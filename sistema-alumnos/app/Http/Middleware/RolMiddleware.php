<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RolMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Usuario de la sesión actual; si no hay sesión devuelve null
        $usuario = $request->user();
        // Validación de rol existente acorde a (SuperUsuario = 0, Administrador = 1, Docente = 2, Alumno = 3)
        if (! $usuario || ! in_array((string) $usuario->rol, $roles, true)) {
            abort(403, 'No tienes permiso para ver esta página.');
        }
        // Si el rol existe la petición continúa hacia el controlador
        return $next($request);
    }
}