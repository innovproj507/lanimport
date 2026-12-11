<?php

declare(strict_types=1);

namespace Courier\Lpn\Application\RecibirCargaSinEscaneo;

use Courier\Carga\Application\SincronizarEstadoCarga\SincronizarEstadoCargaCommand;
use Courier\Carga\Application\SincronizarEstadoCarga\SincronizarEstadoCargaHandler;
use Courier\Carga\Domain\BitacoraCargaInterface;
use Courier\Lpn\Domain\EstadoLpn;
use Courier\Lpn\Domain\LpnRepositoryInterface;
use Courier\Shared\Application\CommandHandlerInterface;
use Courier\Shared\Application\CommandInterface;
use Courier\Shared\Domain\BodegaActivaInterface;
use Courier\Shared\Domain\Exception\ValidationException;
use Courier\Shared\Infrastructure\Persistence\UnitOfWork;

/**
 * Recibe de una vez los bultos de una carga que no se escanean (p.ej. llegan para reempaque:
 * escanearlos y luego volver a escanear las cajas es doble trabajo). Los bultos "En recepcion"
 * pasan a "Disponible" sin ubicacion, el motivo queda en la bitacora y la carga se sincroniza
 * igual que con el escaneo (todos recibidos -> En bodega).
 */
final class RecibirCargaSinEscaneoHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly LpnRepositoryInterface $lpns,
        private readonly SincronizarEstadoCargaHandler $sincronizarCarga,
        private readonly UnitOfWork $unitOfWork,
        private readonly ?BitacoraCargaInterface $bitacora = null,
        private readonly ?BodegaActivaInterface $bodegaActiva = null,
    ) {
    }

    /** @return int bultos recibidos */
    public function handle(CommandInterface $command): int
    {
        assert($command instanceof RecibirCargaSinEscaneoCommand);

        $motivo = trim(preg_replace('/\s+/', ' ', $command->motivo) ?? '');
        if (mb_strlen($motivo) < 5) {
            throw new ValidationException('Escriba el motivo por el que no se escanearon los bultos.');
        }
        $motivo = mb_substr($motivo, 0, 500);

        // Con bodega activa solo se reciben los bultos de esa bodega.
        $bodega = $this->bodegaActiva?->id();
        $pendientes = array_values(array_filter(
            $this->lpns->findByCargaId($command->cargaId),
            static fn ($lpn) => $lpn->estado() === EstadoLpn::RECEIVING && ($bodega === null || $lpn->bodegaId() === $bodega),
        ));

        if ($pendientes === []) {
            throw new ValidationException('Esta carga no tiene bultos pendientes de recibir.');
        }

        $this->unitOfWork->run(function () use ($pendientes) {
            foreach ($pendientes as $lpn) {
                $lpn->confirmarRecepcion(null);
                $this->lpns->save($lpn);
            }
        });

        $n = count($pendientes);
        $this->bitacora?->registrar($command->cargaId, 'recepcion_sin_escaneo', "{$n} bulto(s) recibidos sin escanear. Motivo: {$motivo}");

        $this->sincronizarCarga->handle(new SincronizarEstadoCargaCommand($command->cargaId, $command->usuarioId));

        return $n;
    }
}
