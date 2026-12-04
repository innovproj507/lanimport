<?php

declare(strict_types=1);

namespace Courier\Notificacion\Domain;

/**
 * Firma que Meta pone en la cabecera X-Hub-Signature-256 de cada webhook:
 * "sha256=" + HMAC-SHA256 del cuerpo crudo con el secreto de la app.
 */
final class FirmaWebhookWhatsapp
{
    public static function valida(string $cuerpoCrudo, string $cabecera, string $secretoApp): bool
    {
        if ($secretoApp === '' || $cabecera === '') {
            return false;
        }

        return hash_equals('sha256=' . hash_hmac('sha256', $cuerpoCrudo, $secretoApp), $cabecera);
    }
}
