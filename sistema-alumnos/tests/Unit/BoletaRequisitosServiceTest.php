<?php

namespace Tests\Unit;

use App\Models\Alumno;
use App\Models\OpcionCaFl;
use App\Services\BoletaRequisitosService;
use Tests\TestCase;

/**
 * Requisitos de la boleta (Plan 13, RN-CAFL-12, confirmada por el PO), sin tocar la base de datos:
 * 1.º y 2.º semestre necesitan la CA; de 3.º en adelante, la CA y la FL.
 */
class BoletaRequisitosServiceTest extends TestCase
{
    private function alumno(int $semestre, bool $conCa, bool $conFl): Alumno
    {
        $alumno = (new Alumno())->forceFill(['semestre' => $semestre]);
        $alumno->setRelation('opcionCa', $conCa ? (new OpcionCaFl())->forceFill(['id' => 1, 'tipo' => OpcionCaFl::TIPO_CA, 'nombre' => 'Música']) : null);
        $alumno->setRelation('opcionFl', $conFl ? (new OpcionCaFl())->forceFill(['id' => 2, 'tipo' => OpcionCaFl::TIPO_FL, 'nombre' => 'Turismo']) : null);

        return $alumno;
    }

    public function test_en_primero_sin_ca_se_bloquea(): void
    {
        $servicio = new BoletaRequisitosService();
        $alumno = $this->alumno(1, false, false);

        $this->assertSame([OpcionCaFl::TIPO_CA => 'Currículum ampliado'], $servicio->faltantes($alumno));
        $this->assertFalse($servicio->cumple($alumno));
        $this->assertStringContainsString('tu currículum ampliado', $servicio->mensaje($alumno));
    }

    public function test_en_primero_y_segundo_con_ca_cumple_aunque_no_tenga_fl(): void
    {
        $servicio = new BoletaRequisitosService();

        $this->assertTrue($servicio->cumple($this->alumno(1, true, false)));
        $this->assertTrue($servicio->cumple($this->alumno(2, true, false)));
        $this->assertNull($servicio->mensaje($this->alumno(2, true, false)));
    }

    public function test_en_tercero_con_ca_pero_sin_fl_se_bloquea_y_dice_cual_falta(): void
    {
        $servicio = new BoletaRequisitosService();
        $alumno = $this->alumno(3, true, false);

        $this->assertSame([OpcionCaFl::TIPO_FL => 'Formación laboral'], $servicio->faltantes($alumno));
        $this->assertStringContainsString('tu formación laboral', $servicio->mensaje($alumno));
        $this->assertStringNotContainsString('currículum ampliado', $servicio->mensaje($alumno));
    }

    public function test_en_tercero_sin_ninguna_dice_que_faltan_las_dos(): void
    {
        $servicio = new BoletaRequisitosService();
        $mensaje = $servicio->mensaje($this->alumno(3, false, false));

        $this->assertStringContainsString('tu currículum ampliado y tu formación laboral', $mensaje);
    }

    public function test_de_tercero_a_sexto_con_las_dos_cumple(): void
    {
        $servicio = new BoletaRequisitosService();

        foreach ([3, 4, 5, 6] as $semestre) {
            $this->assertTrue($servicio->cumple($this->alumno($semestre, true, true)), "Semestre {$semestre}");
        }
    }

    public function test_de_cuarto_a_sexto_sin_fl_se_bloquea(): void
    {
        $servicio = new BoletaRequisitosService();

        foreach ([4, 5, 6] as $semestre) {
            $this->assertFalse($servicio->cumple($this->alumno($semestre, true, false)), "Semestre {$semestre}");
        }
    }
}
