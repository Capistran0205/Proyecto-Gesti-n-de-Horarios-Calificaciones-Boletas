<?php

namespace Tests\Unit;

use App\Models\CriterioEvaluacion;
use App\Services\CapturaCalificacionesService;
use App\Services\CriteriosEvaluacionService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Revisión y cálculo de los puntos capturados por alumno (Plan 09, HU-11), sin tocar la base de datos.
 * Criterios de prueba: Examen 5, Actividades 4, Asistencia 1 (suman 10), con ids 1, 2 y 3.
 */
class CapturaPuntosPorCriterioTest extends TestCase
{
    private function criterios(): Collection
    {
        return collect([[1, 'Examen', 5], [2, 'Actividades', 4], [3, 'Asistencia', 1]])
            ->map(fn ($c) => (new CriterioEvaluacion())->forceFill(['id' => $c[0], 'nombre' => $c[1], 'puntaje' => $c[2]]))
            ->keyBy('id');
    }

    private function servicio(): CapturaCalificacionesService
    {
        return new CapturaCalificacionesService(new CriteriosEvaluacionService());
    }

    // Alumnos 10 y 20 pueden calificarse; $matriz es [id_alumno => [id_criterio => punto]]
    private function calcular(array $matriz): array
    {
        return $this->servicio()->validarYCalcular($this->criterios(), [10, 20], $matriz);
    }

    private function errores(array $matriz): array
    {
        try {
            $this->calcular($matriz);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }

    public function test_calcula_la_suma_del_ejemplo_del_po(): void
    {
        $r = $this->calcular([10 => [1 => '4.5', 2 => '3.8', 3 => '1']]);

        $this->assertEqualsWithDelta(9.3, $r[10]['suma'], 0.0001);
        $this->assertEqualsWithDelta(9.3, $r[10]['calificacion'], 0.0001);
        $this->assertFalse($r[10]['piso']);
        $this->assertEquals([1 => 4.5, 2 => 3.8, 3 => 1.0], $r[10]['puntos']);
    }

    public function test_una_suma_menor_a_5_da_calificacion_5(): void
    {
        $r = $this->calcular([10 => [1 => '1.2', 2 => '0.8', 3 => '0']]);

        $this->assertEqualsWithDelta(2.0, $r[10]['suma'], 0.0001);
        $this->assertEqualsWithDelta(5.0, $r[10]['calificacion'], 0.0001);
        $this->assertTrue($r[10]['piso']);
    }

    public function test_cero_es_un_valor_valido(): void
    {
        $r = $this->calcular([10 => [1 => '0', 2 => '0', 3 => '0']]);

        $this->assertEqualsWithDelta(0.0, $r[10]['suma'], 0.0001);
        $this->assertEqualsWithDelta(5.0, $r[10]['calificacion'], 0.0001);
    }

    public function test_el_maximo_de_cada_criterio_es_valido_y_pasarse_no(): void
    {
        $this->assertEqualsWithDelta(10.0, $this->calcular([10 => [1 => '5', 2 => '4', 3 => '1']])[10]['calificacion'], 0.0001);

        $errores = $this->errores([10 => [1 => '5.1', 2 => '4', 3 => '1']]);
        $this->assertStringContainsString('El máximo de «Examen» es 5.', $errores['calificaciones.10'][0]);
    }

    public function test_una_fila_totalmente_vacia_se_ignora(): void
    {
        $r = $this->calcular([10 => [1 => '', 2 => '', 3 => ''], 20 => [1 => '3', 2 => '2', 3 => '1']]);

        $this->assertArrayNotHasKey(10, $r);
        $this->assertArrayHasKey(20, $r);
    }

    public function test_una_fila_a_medias_pide_escribir_cero(): void
    {
        $errores = $this->errores([10 => [1 => '4', 2 => '', 3 => '1']]);

        $this->assertStringContainsString('Falta «Actividades»: escribe 0 si no obtuvo puntos.', $errores['calificaciones.10'][0]);
    }

    public function test_mas_de_un_decimal_se_rechaza(): void
    {
        $errores = $this->errores([10 => [1 => '4.55', 2 => '3', 3 => '1']]);

        $this->assertArrayHasKey('calificaciones.10', $errores);
        $this->assertStringContainsString('un solo decimal', $errores['calificaciones.10'][0]);
    }

    public function test_texto_o_numeros_negativos_se_rechazan(): void
    {
        $this->assertArrayHasKey('calificaciones.10', $this->errores([10 => [1 => 'NP', 2 => '3', 3 => '1']]));
        $this->assertArrayHasKey('calificaciones.10', $this->errores([10 => [1 => '-1', 2 => '3', 3 => '1']]));
        $this->assertArrayHasKey('calificaciones.10', $this->errores([10 => [1 => '4,5', 2 => '3', 3 => '1']]));
    }

    public function test_los_errores_se_reunen_por_alumno(): void
    {
        $errores = $this->errores([
            10 => [1 => '9', 2 => '3', 3 => '1'],
            20 => [1 => '3', 2 => '', 3 => '1'],
        ]);

        $this->assertArrayHasKey('calificaciones.10', $errores);
        $this->assertArrayHasKey('calificaciones.20', $errores);
    }

    public function test_un_alumno_que_no_corresponde_a_la_captura_se_rechaza(): void
    {
        $errores = $this->errores([99 => [1 => '3', 2 => '2', 3 => '1']]);

        $this->assertArrayHasKey('calificaciones', $errores);
    }

    public function test_un_criterio_que_no_es_del_bloque_se_rechaza(): void
    {
        $errores = $this->errores([10 => [1 => '3', 2 => '2', 3 => '1', 77 => '5']]);

        $this->assertArrayHasKey('calificaciones.10', $errores);
    }
}
