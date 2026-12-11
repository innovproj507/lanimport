<?php

declare(strict_types=1);

namespace Courier\Reempaque\Application\EmpacarBultoReempaque;

use Courier\Lpn\Application\ConfirmarRecepcionLpn\ConfirmarRecepcionLpnHandler;
use Courier\Lpn\Domain\LpnRepositoryInterface;
use Courier\Reempaque\Domain\Exception\ReempaqueOrdenNotFoundException;
use Courier\Reempaque\Domain\ReempaqueOrdenRepositoryInterface;
use Courier\Shared\Application\CommandHandlerInterface;
use Courier\Shared\Application\CommandInterface;
use Courier\Shared\Domain\Exception\NotFoundException;
use Courier\Shared\Infrastructure\Persistence\UnitOfWork;

/** Bodega escanea un bulto de la orden y lo mete en la caja abierta (o lo saca si se equivoco). */
final class EmpacarBultoReempaqueHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly ReempaqueOrdenRepositoryInterface $ordenes,
        private readonly LpnRepositoryInterface $lpns,
        private readonly UnitOfWork $unitOfWork,
    ) {
    }

    /** @return array{codigo: string, empacados: int, total: int, enCaja: int, repartidoEn: array<int, string>} */
    public function handle(CommandInterface $command): array
    {
        assert($command instanceof EmpacarBultoReempaqueCommand);

        // Todo en la transaccion con la orden bloqueada: dos PDA sobre la misma orden se hacen una despues de la otra
        // (guardar reescribe la genealogia de la orden y un escaneo concurrente se perderia).
        [$orden, $codigo, $lpn] = $this->unitOfWork->run(function () use ($command): array {
            $orden = $this->ordenes->findByIdParaActualizar($command->reempaqueOrdenId);

            if ($orden === null) {
                throw new ReempaqueOrdenNotFoundException('Orden de reempaque no encontrada.');
            }

            // Mismo ajuste que la recepcion: el lector puede escribir el guion como apostrofo.
            $codigo = ConfirmarRecepcionLpnHandler::normalizarCodigo($command->codigoEscaneado);
            $lpn = $this->lpns->findByCodigo($codigo);

            if ($lpn === null) {
                throw new NotFoundException("No se encontro ningun LPN con el codigo {$codigo}.");
            }

            if ($command->quitar) {
                $orden->quitar($lpn->id());
            } else {
                $this->assertMismoCliente($orden, $lpn);
                $orden->empacar($lpn->id());
            }

            $this->ordenes->save($orden);

            return [$orden, $codigo, $lpn];
        });

        $abierta = $orden->cajaAbierta();
        // Bultos distintos ya metidos en alguna caja (abierta o cerrada).
        $empacados = array_unique(array_merge(...array_values(array_column($orden->cajas(), 'contenido')) ?: [[]]));

        // Bulto repartido: las otras cajas de la orden donde ya iba (para avisar en la PDA).
        $repartidoEn = [];
        if (!$command->quitar) {
            foreach ($orden->cajas() as $destinoId => $caja) {
                if ($destinoId !== $abierta && in_array($lpn->id(), $caja['contenido'], true)) {
                    $repartidoEn[] = (string) ($this->lpns->findById($destinoId)?->codigo() ?? $destinoId);
                }
            }
        }

        return [
            'codigo' => $codigo,
            'empacados' => count($empacados),
            'total' => count($orden->origenLpnIds()),
            'enCaja' => $abierta !== null ? count($orden->cajas()[$abierta]['contenido']) : 0,
            'repartidoEn' => $repartidoEn,
        ];
    }

    /**
     * Reempaque de varios clientes: una caja no mezcla clientes (sale a nombre de uno). Si las
     * cajas van todas a un cliente destino, si se pueden mezclar.
     */
    private function assertMismoCliente(\Courier\Reempaque\Domain\ReempaqueOrden $orden, \Courier\Lpn\Domain\Lpn $lpn): void
    {
        $abierta = $orden->cajaAbierta();
        if ($orden->clienteCajas() !== null || $abierta === null) {
            return;
        }

        foreach ($orden->cajas()[$abierta]['contenido'] as $otroId) {
            $otro = $this->lpns->findById($otroId);
            if ($otro !== null && $otro->clienteId() !== $lpn->clienteId()) {
                throw new \Courier\Shared\Domain\Exception\ValidationException(
                    "{$lpn->codigo()} es de otro cliente que lo que ya va en esta caja ({$otro->codigo()}, marca {$otro->marca()}): cierre esta caja y abra otra para ese cliente."
                );
            }
            break;
        }
    }
}
