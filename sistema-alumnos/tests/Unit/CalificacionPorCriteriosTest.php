<?php

namespace Tests\Unit;

use App\Support\Calificacion;
use PHPUnit\Framework\TestCase;

/**
 * Calificación de un bloque a partir de los puntos por criterio (Plan 09, HU-11): suma con decimal, piso de 5 y máximo de 10.
 */
class CalificacionPorCriteriosTest extends TestCase
{
    // Ejemplo del PO: criterios 5 + 4 + 1; 4.5, 3.8 y 1 dan 9.3
    public function test_la_calificacion_es_la_suma_y_conserva_el_decimal(): void
    {
        $r = Calificacion::deCriterios([4.5, 3.8, 1]);

        $this->assertEqualsWithDelta(9.3, $r['suma'], 0.0001);
        $this->assertEqualsWithDelta(9.3, $r['calificacion'], 0.0001);
        $this->assertFalse($r['piso']);
    }

    // Ejemplo del PO: 1.2 + 0.8 + 0 suman 2.0 y se guarda 5
    public function test_una_suma_menor_a_5_se_guarda_como_5(): void
    {
        $r = Calificacion::deCriterios([1.2, 0.8, 0]);

        $this->assertEqualsWithDelta(2.0, $r['suma'], 0.0001);
        $this->assertEqualsWithDelta(5.0, $r['calificacion'], 0.0001);
        $this->assertTrue($r['piso']);
    }

    public function test_el_limite_del_piso_es_exactamente_5(): void
    {
        $justo = Calificacion::deCriterios([2.5, 2.5]);
        $this->assertEqualsWithDelta(5.0, $justo['calificacion'], 0.0001);
        $this->assertFalse($justo['piso'], 'Una suma de 5.0 no necesita piso.');

        $debajo = Calificacion::deCriterios([2.5, 2.4]);
        $this->assertEqualsWithDelta(5.0, $debajo['calificacion'], 0.0001);
        $this->assertTrue($debajo['piso'], 'Una suma de 4.9 sí lo necesita.');
    }

    // 0.1 + 0.2 no debe dar 0.30000000000000004: las cuentas se hacen en décimas enteras
    public function test_los_decimales_se_suman_sin_errores_de_punto_flotante(): void
    {
        $r = Calificacion::deCriterios([0.1, 0.2, 5.7, 1.0]);

        $this->assertEqualsWithDelta(7.0, $r['suma'], 0.0001);
        $this->assertSame(70, (int) round($r['calificacion'] * 10));
    }

    public function test_el_maximo_es_10(): void
    {
        $r = Calificacion::deCriterios([5, 4, 1]);

        $this->assertEqualsWithDelta(10.0, $r['calificacion'], 0.0001);
        $this->assertFalse($r['piso']);
    }

    public function test_acepta_puntos_como_texto_con_un_decimal(): void
    {
        $r = Calificacion::deCriterios(['4.5', '3.8', '1']);

        $this->assertEqualsWithDelta(9.3, $r['calificacion'], 0.0001);
    }

    public function test_6_es_aprobatoria_y_menor_a_6_no(): void
    {
        $this->assertTrue(Calificacion::esAprobatoria(Calificacion::deCriterios([3, 3])['calificacion']));
        $this->assertFalse(Calificacion::esAprobatoria(Calificacion::deCriterios([3, 2.9])['calificacion']));
        $this->assertFalse(Calificacion::esAprobatoria(Calificacion::deCriterios([0, 0])['calificacion']), 'El 5 por piso no aprueba.');
    }
}
