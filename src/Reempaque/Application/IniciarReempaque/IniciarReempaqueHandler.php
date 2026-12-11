<?php

declare(strict_types=1);

namespace Courier\Reempaque\Application\IniciarReempaque;

use Courier\Lpn\Domain\EstadoLpn;
use Courier\Lpn\Domain\LpnRepositoryInterface;
use Courier\Reempaque\Domain\ReempaqueOrden;
use Courier\Reempaque\Domain\ReempaqueOrdenRepositoryInterface;
use Courier\Reempaque\Domain\TipoReempaque;
use Courier\Shared\Application\CommandHandlerInterface;
use Courier\Shared\Application\CommandInterface;
use Courier\Shared\Domain\Exception\ValidationException;
use Courier\Shared\Domain\ValueObject\Uuid;
use Courier\Shared\Infrastructure\Persistence\UnitOfWork;
use Courier\Carga\Domain\BitacoraCargaInterface;

final class IniciarReempaqueHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly LpnRepositoryInterface $lpns,
        private readonly ReempaqueOrdenRepositoryInterface $ordenes,
        private readonly UnitOfWork $unitOfWork,
        private readonly ?BitacoraCargaInterface $bitacora = null,
        private readonly ?\Courier\Cliente\Domain\ClienteRepositoryInterface $clientes = null,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof IniciarReempaqueCommand);

        if ($command->origenLpnIds === []) {
            throw new ValidationException('Seleccione al menos una carga con bultos listos para reempacar.');
        }

        $tipo = TipoReempaque::tryFrom($command->tipo);

        if ($tipo === null || !in_array($tipo, TipoReempaque::seleccionables(), true)) {
            throw new ValidationException('Seleccione el tipo de reempaque.');
        }
        $elegidos = array_values(array_unique(array_filter(array_map('strval', $command->clienteIds))));
        if ($elegidos === []) {
            throw new ValidationException('Seleccione el cliente.');
        }
        if ($command->clienteDestinoId !== null && $command->clienteDestinoId !== ''
            && $this->clientes?->findById($command->clienteDestinoId) === null) {
            throw new ValidationException('El cliente a cuyo nombre quedan las cajas no existe.');
        }

        $origenes = [];

        foreach ($command->origenLpnIds as $lpnId) {
            $lpn = $this->lpns->findById($lpnId);

            if ($lpn === null) {
                throw new ValidationException("No se encontro el LPN con id {$lpnId}.");
            }

            if ($lpn->estado() !== EstadoLpn::AVAILABLE) {
                throw new ValidationException("El LPN {$lpn->codigo()} ya no esta disponible (otra orden lo tomo o cambio de estado). Recargue la pagina.");
            }

            if (!in_array($lpn->clienteId(), $elegidos, true)) {
                throw new ValidationException("El LPN {$lpn->codigo()} no pertenece a los clientes seleccionados.");
            }

            $origenes[] = $lpn;
        }

        // Un cliente: la orden es suya. Varios: queda sin cliente (cada caja toma el de su contenido).
        $deLosBultos = array_values(array_unique(array_map(static fn ($lpn) => $lpn->clienteId(), $origenes)));
        $clienteOrden = count($deLosBultos) === 1 ? $deLosBultos[0] : null;
        if ($clienteOrden === null && $command->clienteDestinoId !== null && $command->clienteDestinoId !== '') {
            throw new ValidationException('Con varios clientes cada caja queda a nombre del cliente de lo que lleva: no se puede pasar las cajas a otro cliente.');
        }

        $ordenId = $this->unitOfWork->run(function () use ($command, $tipo, &$origenes, $clienteOrden) {
            // Se bloquean los bultos y se revalida AVAILABLE: otra orden pudo tomarlos desde la primera lectura.
            $frescos = $this->lpns->bloquearDisponibles(array_map(static fn ($lpn) => $lpn->id(), $origenes));
            $origenes = array_map(static fn ($lpn) => $frescos[$lpn->id()], $origenes);

            $orden = ReempaqueOrden::iniciar(
                Uuid::generate(),
                $tipo,
                $clienteOrden,
                array_map(fn ($lpn) => $lpn->id(), $origenes),
                $command->usuarioId,
                $command->instrucciones,
                $command->clienteDestinoId,
            );

            $this->ordenes->save($orden);

            foreach ($origenes as $lpn) {
                $lpn->enviarAReempaque();
                $this->lpns->save($lpn);
            }

            return $orden->id();
        });

        $codigo = $this->ordenes->findById($ordenId)?->codigo() ?? '';
        $this->bitacora?->registrarPorLpns(array_map(static fn ($lpn) => $lpn->id(), $origenes), 'reempaque', "{n} bulto(s) enviados a reempaque {$codigo}");

        return $ordenId;
    }
}
