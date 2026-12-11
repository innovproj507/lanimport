<?php

declare(strict_types=1);

namespace Courier\Reempaque\Application\CerrarCajaReempaque;

use Courier\Carga\Infrastructure\Persistence\PdoEtiquetaRepository;
use Courier\Lpn\Domain\LpnBarcodeGeneratorInterface;
use Courier\Lpn\Domain\LpnRepositoryInterface;
use Courier\Reempaque\Domain\Exception\ReempaqueOrdenNotFoundException;
use Courier\Reempaque\Domain\ReempaqueOrdenRepositoryInterface;
use Courier\Shared\Application\CommandHandlerInterface;
use Courier\Shared\Application\CommandInterface;
use Courier\Shared\Infrastructure\Persistence\UnitOfWork;

/**
 * Cierra la caja abierta y genera su etiqueta: marca, "REEMPAQUE" y cuantos bultos lleva.
 * La etiqueta se imprime desde la PC (pantalla de la orden en Reempaque).
 */
final class CerrarCajaReempaqueHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly ReempaqueOrdenRepositoryInterface $ordenes,
        private readonly LpnRepositoryInterface $lpns,
        private readonly LpnBarcodeGeneratorInterface $etiquetas,
        private readonly PdoEtiquetaRepository $etiquetaRepositorio,
        private readonly UnitOfWork $unitOfWork,
    ) {
    }

    /** @return array{codigo: string, bultos: int, descartada: bool} */
    public function handle(CommandInterface $command): array
    {
        assert($command instanceof CerrarCajaReempaqueCommand);

        // Todo en la transaccion con la orden bloqueada: dos PDA sobre la misma orden se hacen una despues de la otra.
        return $this->unitOfWork->run(function () use ($command): array {
            $orden = $this->ordenes->findByIdParaActualizar($command->reempaqueOrdenId);

            if ($orden === null) {
                throw new ReempaqueOrdenNotFoundException('Orden de reempaque no encontrada.');
            }

            if ($command->descartarVacia) {
                $lpnId = $orden->descartarCajaVacia();
                $codigo = (string) $this->lpns->findById($lpnId)?->codigo();

                $this->ordenes->save($orden);
                $this->lpns->deleteById($lpnId);

                return ['codigo' => $codigo, 'bultos' => 0, 'descartada' => true];
            }

            $lpnId = $orden->cerrarCaja();
            $caja = $this->lpns->findById($lpnId);
            $contenido = $orden->cajas()[$lpnId]['contenido'];
            $bultos = count($contenido);

            // Cliente y marca de la caja: los de lo que lleva (la marca mas repetida). Asi en un
            // reempaque de varios clientes o marcas cada caja sale con los suyos.
            $marcas = [];
            $clienteContenido = null;
            foreach ($contenido as $origenId) {
                $origen = $this->lpns->findById($origenId);
                if ($origen === null) {
                    continue;
                }
                $clienteContenido ??= $origen->clienteId();
                if (($origen->marca() ?? '') !== '') {
                    $marcas[$origen->marca()] = ($marcas[$origen->marca()] ?? 0) + 1;
                }
            }
            arsort($marcas);
            $marca = $marcas !== [] ? (string) array_key_first($marcas) : $caja?->marca();
            $cliente = $orden->clienteCajas() ?? $clienteContenido ?? $caja?->clienteId();

            $this->ordenes->save($orden);

            if ($caja !== null) {
                if ($cliente !== null) {
                    $this->ordenes->rotularCaja($caja->id(), $cliente, $marca);
                }
                // Solo la marca: el numero de caja (1/4, 2/4...) se pone al terminar el reempaque,
                // cuando se sabe cuantas cajas son (TerminarReempaqueHandler).
                $ruta = $this->etiquetas->generate((string) $caja->codigo(), $marca);
                $this->etiquetaRepositorio->saveParaLpn($caja->id(), $ruta);
            }

            return ['codigo' => (string) $caja?->codigo(), 'bultos' => $bultos, 'descartada' => false];
        });
    }
}
