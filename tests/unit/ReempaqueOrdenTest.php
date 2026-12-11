<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;
use Courier\Reempaque\Domain\ReempaqueOrden;
use Courier\Reempaque\Domain\TipoReempaque;
use Courier\Shared\Domain\Exception\ValidationException;
use Courier\Shared\Domain\ValueObject\Uuid;

/**
 * @internal
 */
final class ReempaqueOrdenTest extends CIUnitTestCase
{
    private function orden(TipoReempaque $tipo): ReempaqueOrden
    {
        return ReempaqueOrden::iniciar(Uuid::generate(), $tipo, 'cliente-1', ['A', 'B', 'C'], 'usuario-1');
    }

    public function testReempacarJuntaYRepartaEnLaMismaOrden(): void
    {
        $orden = $this->orden(TipoReempaque::REEMPACAR);

        // Caja 1: A y B juntos.
        $orden->abrirCaja('caja-1');
        $orden->empacar('A');
        $orden->empacar('B');
        $orden->cerrarCaja();

        // C se reparte en dos cajas.
        $orden->abrirCaja('caja-2');
        $orden->empacar('C');
        $orden->cerrarCaja();
        $orden->abrirCaja('caja-3');
        $orden->empacar('C');
        $orden->cerrarCaja();

        $orden->terminar();

        $this->assertSame(['empacados' => 3, 'total' => 3, 'cajas' => 3], $orden->progreso());
        $this->assertSame(['C'], $orden->cajas()['caja-3']['contenido']);
    }

    public function testConsolidarNoPermiteElMismoBultoEnDosCajas(): void
    {
        $orden = $this->orden(TipoReempaque::CONSOLIDATION);
        $orden->abrirCaja('caja-1');
        $orden->empacar('A');
        $orden->cerrarCaja();
        $orden->abrirCaja('caja-2');

        $this->expectException(ValidationException::class);
        $orden->empacar('A');
    }

    public function testSoloSeOrdenanReempacarYCambiarCaja(): void
    {
        $this->assertSame([TipoReempaque::REEMPACAR, TipoReempaque::REPRESENTATION_CHANGE], TipoReempaque::seleccionables());
        $this->assertTrue(TipoReempaque::REEMPACAR->permiteBultoEnVariasCajas());
        $this->assertFalse(TipoReempaque::REPRESENTATION_CHANGE->permiteBultoEnVariasCajas());
    }
}
