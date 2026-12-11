<?php

declare(strict_types=1);

use Courier\Salida\Application\RegistrarEscaneoSalida\RegistrarEscaneoSalidaCommand;
use Courier\Salida\Application\RegistrarEscaneoSalida\RegistrarEscaneoSalidaHandler;
use Courier\Salida\Domain\SalidaLinea;
use Courier\Salida\Domain\SalidaOrden;
use Courier\Salida\Domain\SalidaOrdenRepositoryInterface;
use PHPUnit\Framework\TestCase;

/** Un escaneo escribe solo su linea: nunca el save() completo de la orden. */
final class EscaneoSalidaTest extends TestCase
{
    public function testEscaneoGuardaSoloLaLineaYRepetidoNoEscribe(): void
    {
        $id = \Courier\Shared\Domain\ValueObject\Uuid::generate();
        $orden = SalidaOrden::crear($id, null, null, [new SalidaLinea('l1', 'LPN-A-1'), new SalidaLinea('l2', 'LPN-A-2')], 'u1');

        $repo = $this->createMock(SalidaOrdenRepositoryInterface::class);
        $repo->method('findById')->willReturn($orden);
        $repo->expects($this->never())->method('save');
        $repo->expects($this->once())->method('guardarEscaneoLinea')->with($orden->id(), 'l1', $this->anything());

        $h = new RegistrarEscaneoSalidaHandler($repo);
        $this->assertSame(['escaneadas' => 1, 'total' => 2], $h->handle(new RegistrarEscaneoSalidaCommand($orden->id(), 'LPN-A-1')));
        // El mismo bulto leido otra vez no escribe nada.
        $this->assertSame(['escaneadas' => 1, 'total' => 2], $h->handle(new RegistrarEscaneoSalidaCommand($orden->id(), 'LPN-A-1')));
    }
}
