<?php

namespace Tests\Unit;

use App\Services\CriteriosEvaluacionService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Validación del conjunto de criterios de un bloque (Plan 09, HU-11), sin tocar la base de datos:
 * suma exactamente 10, puntajes enteros de 1 a 10, nombre obligatorio de máximo 60 y sin repetirse (sin importar mayúsculas).
 * Las reglas que dependen de la base (bloqueo, copiar del bloque 1, captura habilitada) se prueban con la base de PostgreSQL.
 */
class CriteriosEvaluacionValidacionTest extends TestCase
{
    private function servicio(): CriteriosEvaluacionService
    {
        return new CriteriosEvaluacionService();
    }

    // Devuelve los errores que lanza validar(), o [] si el conjunto es válido
    private function errores(array $criterios): array
    {
        try {
            $this->servicio()->validar($criterios);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }

    public function test_un_conjunto_que_suma_10_es_valido_y_se_limpia(): void
    {
        $limpios = $this->servicio()->validar([
            ['nombre' => '  Examen ', 'puntaje' => '5'],
            ['nombre' => 'Actividades   de clase', 'puntaje' => 4],
            ['nombre' => 'Asistencia', 'puntaje' => '1'],
        ]);

        $this->assertSame([
            ['nombre' => 'Examen', 'puntaje' => 5],
            ['nombre' => 'Actividades de clase', 'puntaje' => 4],
            ['nombre' => 'Asistencia', 'puntaje' => 1],
        ], $limpios);
    }

    public function test_un_solo_criterio_de_10_es_valido(): void
    {
        $this->assertSame([], $this->errores([['nombre' => 'Proyecto final', 'puntaje' => 10]]));
    }

    public function test_si_se_pasa_de_10_dice_por_cuanto(): void
    {
        $errores = $this->errores([['nombre' => 'Examen', 'puntaje' => 6], ['nombre' => 'Tareas', 'puntaje' => 5]]);

        $this->assertStringContainsString('Te pasas por 1 punto.', $errores['criterios'][0]);
    }

    public function test_si_falta_para_10_dice_cuantos_puntos(): void
    {
        $errores = $this->errores([['nombre' => 'Examen', 'puntaje' => 3], ['nombre' => 'Tareas', 'puntaje' => 2]]);

        $this->assertStringContainsString('Faltan 5 puntos.', $errores['criterios'][0]);
    }

    public function test_admite_hasta_5_criterios_y_no_mas(): void
    {
        $cinco = [
            ['nombre' => 'Examen', 'puntaje' => 4],
            ['nombre' => 'Tareas', 'puntaje' => 2],
            ['nombre' => 'Proyecto', 'puntaje' => 2],
            ['nombre' => 'Participación', 'puntaje' => 1],
            ['nombre' => 'Asistencia', 'puntaje' => 1],
        ];
        $this->assertSame([], $this->errores($cinco));

        // Seis criterios que suman 10 también se rechazan
        $seis = [
            ['nombre' => 'Examen', 'puntaje' => 2],
            ['nombre' => 'Tareas', 'puntaje' => 2],
            ['nombre' => 'Proyecto', 'puntaje' => 2],
            ['nombre' => 'Participación', 'puntaje' => 2],
            ['nombre' => 'Libreta', 'puntaje' => 1],
            ['nombre' => 'Asistencia', 'puntaje' => 1],
        ];
        $errores = $this->errores($seis);
        $this->assertStringContainsString('máximo 5 criterios', $errores['criterios'][0]);
    }

    public function test_sin_criterios_no_es_valido(): void
    {
        $this->assertArrayHasKey('criterios', $this->errores([]));
    }

    public function test_el_nombre_es_obligatorio(): void
    {
        $errores = $this->errores([['nombre' => '   ', 'puntaje' => 10]]);

        $this->assertArrayHasKey('criterios.0.nombre', $errores);
    }

    public function test_el_nombre_admite_maximo_60_caracteres(): void
    {
        $this->assertSame([], $this->errores([['nombre' => str_repeat('a', 60), 'puntaje' => 10]]));
        $this->assertArrayHasKey('criterios.0.nombre', $this->errores([['nombre' => str_repeat('a', 61), 'puntaje' => 10]]));
    }

    // Decisión pendiente resuelta en la aplicación: "Examen" y "examen" son el mismo nombre
    public function test_un_nombre_repetido_se_rechaza_sin_importar_mayusculas(): void
    {
        $errores = $this->errores([['nombre' => 'Examen', 'puntaje' => 5], ['nombre' => 'examen', 'puntaje' => 5]]);

        $this->assertArrayHasKey('criterios.1.nombre', $errores);
        $this->assertArrayNotHasKey('criterios.0.nombre', $errores);
    }

    public function test_el_puntaje_no_admite_decimales(): void
    {
        $errores = $this->errores([['nombre' => 'Examen', 'puntaje' => '2.5'], ['nombre' => 'Tareas', 'puntaje' => 7]]);

        $this->assertArrayHasKey('criterios.0.puntaje', $errores);
    }

    public function test_el_puntaje_debe_estar_entre_1_y_10(): void
    {
        $this->assertArrayHasKey('criterios.0.puntaje', $this->errores([['nombre' => 'Examen', 'puntaje' => 0]]));
        $this->assertArrayHasKey('criterios.0.puntaje', $this->errores([['nombre' => 'Examen', 'puntaje' => 11]]));
        $this->assertArrayHasKey('criterios.0.puntaje', $this->errores([['nombre' => 'Examen', 'puntaje' => '-3']]));
    }

    public function test_el_puntaje_vacio_o_con_letras_se_rechaza(): void
    {
        $this->assertArrayHasKey('criterios.0.puntaje', $this->errores([['nombre' => 'Examen', 'puntaje' => '']]));
        $this->assertArrayHasKey('criterios.0.puntaje', $this->errores([['nombre' => 'Examen', 'puntaje' => 'cinco']]));
    }

    // Los errores de campo y de suma no se dan juntos: primero se corrigen los campos
    public function test_con_errores_de_campo_no_se_reporta_la_suma(): void
    {
        $errores = $this->errores([['nombre' => '', 'puntaje' => 3]]);

        $this->assertArrayHasKey('criterios.0.nombre', $errores);
        $this->assertArrayNotHasKey('criterios', $errores);
    }
}
