<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La raíz del sitio no muestra una página: manda al panel (routes/web.php: Route::redirect('/', '/panel')),
 * y el panel, que exige sesión, manda al inicio de sesión a quien no la tiene. No usa la base de datos.
 */
class ExampleTest extends TestCase
{
    // La raíz "/" redirige al panel (antes la prueba esperaba una página 200, como en una instalación nueva de Laravel)
    public function test_la_raiz_redirige_al_panel(): void
    {
        $this->get('/')->assertRedirect('/panel');
    }

    // Un visitante sin sesión que entra al panel termina en el inicio de sesión
    public function test_un_visitante_sin_sesion_es_enviado_al_login(): void
    {
        $this->get('/panel')->assertRedirect(route('login'));
    }
}
