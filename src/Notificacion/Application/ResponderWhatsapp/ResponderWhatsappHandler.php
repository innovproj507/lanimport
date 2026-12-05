<?php

declare(strict_types=1);

namespace Courier\Notificacion\Application\ResponderWhatsapp;

use Courier\Notificacion\Domain\TelefonoWhatsapp;
use Courier\Notificacion\Domain\WhatsappApiInterface;
use Courier\Notificacion\Domain\WhatsappMensajeRepositoryInterface;
use Courier\Shared\Domain\Exception\ValidationException;
use DateTimeImmutable;

/**
 * El equipo responde desde la bandeja a un cliente que escribio al numero de la API.
 * WhatsApp solo entrega texto libre durante las 24 h siguientes al ultimo mensaje del cliente.
 */
final class ResponderWhatsappHandler
{
    public const VENTANA_HORAS = 24;

    public function __construct(
        private readonly WhatsappApiInterface $whatsapp,
        private readonly WhatsappMensajeRepositoryInterface $mensajes,
    ) {
    }

    /** @throws ValidationException si no se puede responder (sin texto, API apagada, ventana vencida o rechazo de Meta) */
    public function handle(string $telefono, string $texto, ?string $usuarioId, ?DateTimeImmutable $ahora = null): void
    {
        $texto = trim($texto);
        $digitos = preg_replace('/\D+/', '', $telefono) ?? '';

        if ($texto === '') {
            throw new ValidationException('Escriba el mensaje antes de enviarlo.');
        }

        if (mb_strlen($texto) > 4000) {
            throw new ValidationException('El mensaje es demasiado largo (maximo 4000 caracteres).');
        }

        if (TelefonoWhatsapp::desde('+' . $digitos) === null) {
            throw new ValidationException('El telefono de la conversacion no es valido.');
        }

        if (!$this->whatsapp->disponible()) {
            throw new ValidationException('El envio por la API de WhatsApp no esta configurado.');
        }

        if (!$this->ventanaAbierta($digitos, $ahora ?? new DateTimeImmutable())) {
            throw new ValidationException(
                'Pasaron mas de ' . self::VENTANA_HORAS . ' horas desde el ultimo mensaje del cliente: WhatsApp solo permite plantillas. '
                . 'Cuando el cliente vuelva a escribir podra responderle aqui.'
            );
        }

        $resultado = $this->whatsapp->enviarTexto($digitos, $texto);

        $this->mensajes->guardarSaliente($digitos, $texto, $resultado['wamid'] ?? null, $usuarioId, $resultado['ok'] ? null : ($resultado['error'] ?? 'Error desconocido al enviar por WhatsApp.'));

        if (!$resultado['ok']) {
            throw new ValidationException('WhatsApp no aceptó el mensaje: ' . ($resultado['error'] ?? 'error desconocido'));
        }
    }

    public function ventanaAbierta(string $digitos, ?DateTimeImmutable $ahora = null): bool
    {
        $ultimo = $this->mensajes->ultimoEntrante($digitos);

        return $ultimo !== null && ($ahora ?? new DateTimeImmutable())->getTimestamp() - $ultimo->getTimestamp() < self::VENTANA_HORAS * 3600;
    }
}
