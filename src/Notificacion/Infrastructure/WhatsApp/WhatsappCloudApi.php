<?php

declare(strict_types=1);

namespace Courier\Notificacion\Infrastructure\WhatsApp;

use Courier\Notificacion\Domain\WhatsappApiInterface;
use Courier\Shared\Infrastructure\Config;

/**
 * Cliente de la WhatsApp Cloud API (Meta). Configuracion en .env:
 * WHATSAPP_ACTIVO, WHATSAPP_PHONE_ID, WHATSAPP_TOKEN (token del usuario del sistema),
 * WHATSAPP_API_VERSION (opcional) y WHATSAPP_IDIOMA (opcional, por defecto "es").
 */
final class WhatsappCloudApi implements WhatsappApiInterface
{
    public function disponible(): bool
    {
        return Config::bool('WHATSAPP_ACTIVO')
            && Config::get('WHATSAPP_PHONE_ID') !== null
            && Config::get('WHATSAPP_TOKEN') !== null;
    }

    public function enviarPlantilla(string $telefono, string $plantilla, array $parametros): array
    {
        return $this->publicar([
            'messaging_product' => 'whatsapp',
            'to' => $telefono,
            'type' => 'template',
            'template' => [
                'name' => $plantilla,
                'language' => ['code' => Config::get('WHATSAPP_IDIOMA', 'es')],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(
                        static fn (string $valor): array => ['type' => 'text', 'text' => self::limpiar($valor)],
                        array_values($parametros),
                    ),
                ]],
            ],
        ]);
    }

    public function enviarTexto(string $telefono, string $texto): array
    {
        return $this->publicar([
            'messaging_product' => 'whatsapp',
            'to' => $telefono,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => mb_substr($texto, 0, 4096)],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, wamid: ?string, error: ?string}
     */
    private function publicar(array $payload): array
    {
        if (!$this->disponible()) {
            return ['ok' => false, 'wamid' => null, 'error' => 'El envio por la API de WhatsApp no esta configurado.'];
        }

        $version = Config::get('WHATSAPP_API_VERSION', 'v21.0');
        $url = "https://graph.facebook.com/{$version}/" . Config::get('WHATSAPP_PHONE_ID') . '/messages';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . Config::get('WHATSAPP_TOKEN'),
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);

        $respuesta = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errorCurl = curl_error($ch);
        curl_close($ch);

        if ($respuesta === false) {
            return ['ok' => false, 'wamid' => null, 'error' => 'No se pudo conectar con WhatsApp: ' . $errorCurl];
        }

        $datos = json_decode((string) $respuesta, true);
        $datos = is_array($datos) ? $datos : [];

        if ($http >= 200 && $http < 300 && isset($datos['messages'][0]['id'])) {
            return ['ok' => true, 'wamid' => (string) $datos['messages'][0]['id'], 'error' => null];
        }

        $detalle = (string) ($datos['error']['message'] ?? "HTTP {$http}");
        $codigo = isset($datos['error']['code']) ? ' (codigo ' . $datos['error']['code'] . ')' : '';

        return ['ok' => false, 'wamid' => null, 'error' => $detalle . $codigo];
    }

    /** Meta rechaza parametros con saltos de linea, tabulaciones o 4+ espacios seguidos, y vacios. */
    private static function limpiar(string $valor): string
    {
        $valor = trim((string) preg_replace('/\s+/u', ' ', $valor));

        return $valor === '' ? '-' : mb_substr($valor, 0, 1000);
    }
}
