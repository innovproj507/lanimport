<?php

declare(strict_types=1);

namespace Courier\Notificacion\Application\ProcesarWebhookWhatsapp;

use Courier\Notificacion\Domain\NotificacionRepositoryInterface;
use Courier\Notificacion\Domain\WhatsappMensajeRepositoryInterface;
use DateTimeImmutable;
use Throwable;

/**
 * Procesa el webhook de WhatsApp:
 *  - estados de entrega (enviado, entregado, leido, fallido) de cada aviso o respuesta, segun su wamid;
 *  - mensajes que escriben los clientes: se guardan en la bandeja (whatsapp_mensajes).
 */
final class ProcesarWebhookWhatsappHandler
{
    /** Mensajes de clientes guardados por la ultima llamada a handle(). */
    public int $entrantesGuardados = 0;

    public function __construct(
        private readonly NotificacionRepositoryInterface $notificaciones,
        private readonly ?WhatsappMensajeRepositoryInterface $mensajes = null,
    ) {
    }

    /**
     * @param array<string, mixed> $payload cuerpo JSON ya decodificado
     * @return int estados de entrega aplicados a un aviso o respuesta conocidos
     */
    public function handle(array $payload): int
    {
        $aplicados = 0;
        $this->entrantesGuardados = 0;

        foreach ((array) ($payload['entry'] ?? []) as $entrada) {
            foreach ((array) ($entrada['changes'] ?? []) as $cambio) {
                $valor = is_array($cambio['value'] ?? null) ? $cambio['value'] : [];

                foreach ((array) ($valor['statuses'] ?? []) as $estado) {
                    if (is_array($estado) && $this->aplicarEstado($estado)) {
                        $aplicados++;
                    }
                }

                $this->guardarEntrantes($valor);
            }
        }

        return $aplicados;
    }

    /** @param array<string, mixed> $estado */
    private function aplicarEstado(array $estado): bool
    {
        $error = null;

        if (($estado['status'] ?? '') === 'failed') {
            $primero = $estado['errors'][0] ?? [];
            $error = trim((string) ($primero['title'] ?? $primero['message'] ?? 'Entrega fallida en WhatsApp.'));
        }

        $wamid = (string) ($estado['id'] ?? '');
        $nuevo = (string) ($estado['status'] ?? '');

        if ($this->notificaciones->registrarEstadoEntrega($wamid, $nuevo, $error)) {
            return true;
        }

        return $this->mensajes?->registrarEstadoEntrega($wamid, $nuevo, $error) ?? false;
    }

    /** @param array<string, mixed> $valor */
    private function guardarEntrantes(array $valor): void
    {
        if ($this->mensajes === null) {
            return;
        }

        $perfiles = [];

        foreach ((array) ($valor['contacts'] ?? []) as $contacto) {
            if (is_array($contacto) && isset($contacto['wa_id'])) {
                $perfiles[(string) $contacto['wa_id']] = trim((string) ($contacto['profile']['name'] ?? '')) ?: null;
            }
        }

        foreach ((array) ($valor['messages'] ?? []) as $mensaje) {
            if (!is_array($mensaje)) {
                continue;
            }

            $telefono = preg_replace('/\D+/', '', (string) ($mensaje['from'] ?? '')) ?? '';
            $wamid = (string) ($mensaje['id'] ?? '');

            if ($telefono === '' || $wamid === '') {
                continue;
            }

            $tipo = (string) ($mensaje['type'] ?? 'text');
            $marca = (int) ($mensaje['timestamp'] ?? 0);

            try {
                $guardado = $this->mensajes->guardarEntrante(
                    $telefono,
                    $perfiles[$telefono] ?? null,
                    $tipo,
                    self::textoDe($mensaje, $tipo),
                    $wamid,
                    $marca > 0 ? (new DateTimeImmutable('@' . $marca))->setTimezone(new \DateTimeZone(date_default_timezone_get())) : new DateTimeImmutable(),
                );

                if ($guardado) {
                    $this->entrantesGuardados++;
                }
            } catch (Throwable $e) {
                error_log('[whatsapp] no se pudo guardar el mensaje ' . $wamid . ': ' . $e->getMessage());
            }
        }
    }

    /** @param array<string, mixed> $mensaje */
    private static function textoDe(array $mensaje, string $tipo): ?string
    {
        $texto = match ($tipo) {
            'text' => $mensaje['text']['body'] ?? null,
            'button' => $mensaje['button']['text'] ?? null,
            'interactive' => $mensaje['interactive']['button_reply']['title'] ?? $mensaje['interactive']['list_reply']['title'] ?? null,
            'image', 'video', 'document' => $mensaje[$tipo]['caption'] ?? null,
            'reaction' => $mensaje['reaction']['emoji'] ?? null,
            default => null,
        };

        $texto = trim((string) $texto);

        return $texto === '' ? null : mb_substr($texto, 0, 4000);
    }
}
