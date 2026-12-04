<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Courier\Notificacion\Application\ProcesarWebhookWhatsapp\ProcesarWebhookWhatsappHandler;
use Courier\Notificacion\Domain\FirmaWebhookWhatsapp;
use Courier\Shared\Infrastructure\Config;

/**
 * Webhook publico de la API de WhatsApp (Meta): sin sesion ni CSRF; se autentica con el token de
 * verificacion (GET, una vez al configurarlo) y con la firma X-Hub-Signature-256 (POST).
 */
final class WhatsappWebhookController extends BaseController
{
    /** GET: Meta verifica la URL y espera que le devolvamos hub.challenge. */
    public function verificar(): ResponseInterface
    {
        $token = (string) Config::get('WHATSAPP_VERIFY_TOKEN', '');
        $recibido = (string) $this->request->getGet('hub_verify_token');

        if ($token !== '' && $this->request->getGet('hub_mode') === 'subscribe' && hash_equals($token, $recibido)) {
            return $this->response->setContentType('text/plain')->setBody((string) $this->request->getGet('hub_challenge'));
        }

        return $this->response->setStatusCode(403)->setBody('Forbidden');
    }

    /** POST: estados de entrega y mensajes. Responde 200 rapido; Meta reintenta si no. */
    public function recibir(): ResponseInterface
    {
        $crudo = (string) $this->request->getBody();
        $firma = $this->request->getHeaderLine('X-Hub-Signature-256');

        if (!FirmaWebhookWhatsapp::valida($crudo, $firma, (string) Config::get('WHATSAPP_APP_SECRET', ''))) {
            return $this->response->setStatusCode(403)->setBody('Firma invalida');
        }

        $payload = json_decode($crudo, true);

        if (is_array($payload)) {
            try {
                $this->container()->get(ProcesarWebhookWhatsappHandler::class)->handle($payload);
            } catch (\Throwable $e) {
                // Se responde 200 igual: un error nuestro no debe hacer que Meta reintente en bucle.
                log_message('error', '[whatsapp webhook] ' . $e->getMessage());
            }
        }

        return $this->response->setStatusCode(200)->setBody('OK');
    }
}
