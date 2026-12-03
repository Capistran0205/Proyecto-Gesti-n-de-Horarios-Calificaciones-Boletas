<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

// Configuración general que se carga cada vez que arranca el sistema.
// Aquí solo se personaliza el correo de "recuperar contraseña".
class AppServiceProvider extends ServiceProvider
{
    // Aquí se registrarían servicios propios del sistema; este proyecto no necesita ninguno, por eso está vacío.
    public function register(): void
    {
    }

    // Se ejecuta al arrancar el sistema, cuando ya está todo cargado. Aquí se personaliza el correo de recuperación de contraseña.
    public function boot(): void
    {
        // Le indica a Laravel cómo armar el correo de "recuperar contraseña": en lugar del correo estándar de Laravel, se envía el de este proyecto
        // (la vista emails/recuperar). La función recibe al usuario y un código de un solo uso (token).
        ResetPassword::toMailUsing(function ($usuario, string $token) {
            // Enlace que va dentro del correo: lleva al formulario para crear la nueva contraseña, con el código de un solo uso y el usuario.
            $url = route('password.reset', ['token' => $token, 'usuario' => $usuario->usuario]);

            // En desarrollo (entorno local) el enlace también se guarda en storage/logs/laravel.log,
            // para poder probar la recuperación sin tener configurado el envío real de correos (SMTP).
            if (app()->environment('local')) {
                logger("Enlace de recuperación para {$usuario->usuario}: {$url}");
            }

            // Se arma el correo: el asunto es "Recupera tu contraseña" y el diseño es el de la vista emails/recuperar, a la que se le pasan el usuario y el enlace.
            return (new MailMessage)
                ->subject('Recupera tu contraseña')
                ->view('emails.recuperar', ['usuario' => $usuario->usuario, 'url' => $url]);
        });
    }
}