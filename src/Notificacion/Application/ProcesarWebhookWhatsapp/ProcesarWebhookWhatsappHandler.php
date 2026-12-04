<?php

declare(strict_types=1);

namespace Courier\Notificacion\Application\ProcesarWebhookWhatsapp;

use Courier\Notificacion\Domain\NotificacionRepositoryInterface;

/**
 * Procesa el webhook de WhatsApp: guarda el estado de entrega (enviado, entregado, leido, fallido)
 * de cada aviso segun su wamid. Los mensajes que escriben los clientes se ignoran por ahora.
 */
final class ProcesarWebhookWhatsappHandler
{
    public function __construct(private readonly NotificacionRepositoryInterface $notificaciones)
    {
    }

    /**
     * @param array<string, mixed> $payload cuerpo JSON ya decodificado
     * @return int estados de entrega aplicados a un aviso conocido
     */
    public function handle(array $payload): int
    {
        $aplicados = 0;

        foreach ((array) ($payload['entry'] ?? []) as $entrada) {
            foreach ((array) ($entrada['changes'] ?? []) as $cambio) {
                foreach ((array) ($cambio['value']['statuses'] ?? []) as $estado) {
                    if (!is_array($estado)) {
                        continue;
                    }

                    $error = null;

                    if (($estado['status'] ?? '') === 'failed') {
                        $primero = $estado['errors'][0] ?? [];
                        $error = trim((string) ($primero['title'] ?? $primero['message'] ?? 'Entrega fallida en WhatsApp.'));
                    }

                    if ($this->notificaciones->registrarEstadoEntrega((string) ($estado['id'] ?? ''), (string) ($estado['status'] ?? ''), $error)) {
                        $aplicados++;
                    }
                }
            }
        }

        return $aplicados;
    }
}
