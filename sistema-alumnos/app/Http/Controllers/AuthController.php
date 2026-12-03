<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    // Constantes para validar acceso y bloqueo de tiempo al exceder
    private const MAX_INTENTOS = 5;
    private const BLOQUEO_SEGUNDOS = 300; // bloqueo de 5 minutos
    // Carga de la interfaz del login (RN-15)
    public function mostrarLogin()
    {
        return view('auth.login');
    }
    // Función para el ingreso de usuarios al sistema
    public function login(Request $request)
    {
        // Lectura de los valores del POST, parseando a minúsculas el valor del nombre del usuario
        $identificador = Str::lower(trim((string) $request->input('identificador')));
        $contrasena = (string) $request->input('contrasena');
        // Validación de entradas vacías
        if ($identificador === '' || $contrasena === '') {
            return back()
                ->withErrors(['login' => 'Ingrese su nombre de usuario y su contraseña para acceder.'])
                ->onlyInput('identificador');
        }
        // Concatenación de la clave de acceso con la ip para validar los intentos fallidos
        $llave = 'login|' . $identificador . '|' . $request->ip();

        // Bloqueo por alcanzar el número de intentos fallidos
        if (RateLimiter::tooManyAttempts($llave, self::MAX_INTENTOS)) {
            $minutos = (int) ceil(RateLimiter::availableIn($llave) / 60);

            return back()
                ->withErrors(['login' => "Demasiados intentos. Intente de nuevo en {$minutos} minuto(s)."])
                ->onlyInput('identificador');
        }

        // se entra con usuario o con correo
        $campo = filter_var($identificador, FILTER_VALIDATE_EMAIL) ? 'correo_electronico' : 'usuario';

        // solo usuarios activos
        $credenciales = [
            $campo => $identificador,
            'password' => $contrasena,
            'estado' => 1,
        ];

        // Busca al usuario, primero considera la coincidencia del usuario, su estado (activo = 1) y posteriormente compara la contraseña
        if (Auth::attempt($credenciales)) {
            $request->session()->regenerate(); // Se cambia el ID de sesión tras autenticar al usuario
            RateLimiter::clear($llave);

            return redirect()->route('panel');
        }

        RateLimiter::hit($llave, self::BLOQUEO_SEGUNDOS); // Reinicio del número de intentos del bloqueo

        // el mensaje no dice cuál dato falló
        return back()
            ->withErrors(['login' => 'Nombre de usuario o contraseña incorrectos. Por favor, inténtelo de nuevo.'])
            ->onlyInput('identificador');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}