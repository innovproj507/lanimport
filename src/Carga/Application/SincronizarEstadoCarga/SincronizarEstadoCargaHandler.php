<?php

declare(strict_types=1);

namespace Courier\Carga\Application\SincronizarEstadoCarga;

use Courier\Carga\Domain\CargaRepositoryInterface;
use Courier\Carga\Domain\CargaStatus;
use Courier\Carga\Domain\ConteoBultosCargaInterface;
use Courier\Carga\Domain\ImagenesEtiquetasCargaInterface;
use Courier\Carga\Infrastructure\Persistence\PdoHistorialEstadoRepository;
use Courier\Cliente\Domain\ClienteRepositoryInterface;
use Courier\Notificacion\Application\EnviarAvisoWhatsappApi\EnviarAvisoWhatsappApiHandler;
use Courier\Notificacion\Application\NotificarDespachoCarga\NotificarDespachoCargaHandler;
use Courier\Shared\Application\CommandHandlerInterface;
use Courier\Shared\Application\CommandInterface;
use Courier\Shared\Infrastructure\Persistence\UnitOfWork;

/**
 * Mueve el estado de la carga segun sus bultos fisicos (ver Carga::sincronizarConBultos):
 * lo llaman la recepcion de LPNs (escaneo en bodega) y la confirmacion de salidas.
 * Si la carga quedo despachada, avisa al cliente por correo.
 */
final class SincronizarEstadoCargaHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CargaRepositoryInterface $cargas,
        private readonly ConteoBultosCargaInterface $conteo,
        private readonly PdoHistorialEstadoRepository $historial,
        private readonly ClienteRepositoryInterface $clientes,
        private readonly NotificarDespachoCargaHandler $notificarDespacho,
        private readonly UnitOfWork $unitOfWork,
        private readonly ImagenesEtiquetasCargaInterface $imagenesEtiquetas,
        private readonly ?EnviarAvisoWhatsappApiHandler $avisoWhatsapp = null,
    ) {
    }

    /** @return array<int, CargaStatus> estados nuevos alcanzados (vacio si no cambio) */
    public function handle(CommandInterface $command): array
    {
        assert($command instanceof SincronizarEstadoCargaCommand);

        $carga = $this->cargas->findById($command->cargaId);

        if ($carga === null) {
            return [];
        }

        $c = $this->conteo->contar($carga->id());
        $antes = count($carga->historial());
        $alcanzados = $carga->sincronizarConBultos($c['total'], $c['recibidos'], $c['despachados'], $command->usuarioId, $command->detalleDespacho, $c['devueltos'] ?? 0);

        if ($alcanzados === []) {
            return [];
        }

        $this->unitOfWork->run(function () use ($carga, $antes) {
            $this->cargas->save($carga);

            foreach (array_slice($carga->historial(), $antes) as $entrada) {
                $this->historial->append($carga->id(), $entrada);
            }
        });

        if (in_array(CargaStatus::DEVUELTO_PROVEEDOR, $alcanzados, true)) {
            // Ya no esta en bodega: sus imagenes de etiqueta no hacen falta. El aviso al cliente lo manda la devolucion.
            $this->imagenesEtiquetas->liberar($carga->id());
        }

        if (in_array(CargaStatus::EN_TRANSITO, $alcanzados, true)) {
            // Ya salio toda: sus imagenes de etiqueta no hacen falta (se regeneran si se piden).
            $this->imagenesEtiquetas->liberar($carga->id());

            $cliente = $this->clientes->findById($carga->clienteId());

            if ($cliente !== null) {
                $this->notificarDespacho->handle(
                    $carga->id(),
                    (string) $cliente->email(),
                    $cliente->nombreCompleto(),
                    (string) $carga->trackingNumero(),
                    $c['total'],
                    $command->datosEmbarque,
                );

                // Aviso por la API de WhatsApp (solo si esta activada en .env); nunca interrumpe la salida.
                $this->avisoWhatsapp?->handle(
                    EnviarAvisoWhatsappApiHandler::DESPACHO,
                    $carga->id(),
                    $cliente->telefono(),
                    $cliente->pais(),
                    $cliente->nombreCompleto(),
                    (string) $carga->trackingNumero(),
                );
            }
        }

        return $alcanzados;
    }
}
