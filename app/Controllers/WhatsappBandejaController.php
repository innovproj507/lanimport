<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Csrf;
use CodeIgniter\HTTP\RedirectResponse;
use Courier\Notificacion\Application\ResponderWhatsapp\ResponderWhatsappHandler;
use Courier\Notificacion\Domain\TelefonoWhatsapp;
use Courier\Notificacion\Domain\WhatsappApiInterface;
use Courier\Notificacion\Domain\WhatsappMensajeRepositoryInterface;
use Courier\Shared\Domain\Exception\ValidationException;

/**
 * Bandeja de WhatsApp: mensajes que escriben los clientes al numero de la API y respuestas del equipo.
 * Solo roles que ya gestionan avisos al cliente (inventario, operaciones, gerente, admin).
 */
final class WhatsappBandejaController extends BaseController
{
    public function index(): string
    {
        $aviso = $_SESSION['whatsapp_aviso'] ?? null;
        unset($_SESSION['whatsapp_aviso']);

        return view('whatsapp/index', [
            'conversaciones' => $this->container()->get(WhatsappMensajeRepositoryInterface::class)->conversaciones(),
            'api' => $this->container()->get(WhatsappApiInterface::class)->disponible(),
            'aviso' => $aviso,
        ]);
    }

    public function conversacion(string $telefono): string|RedirectResponse
    {
        $repo = $this->container()->get(WhatsappMensajeRepositoryInterface::class);
        $mensajes = $repo->mensajes($telefono);

        if ($mensajes === []) {
            return redirect()->to('/whatsapp');
        }

        // Abrir la conversacion la marca como leida (tambien al refrescarse sola mientras esta abierta).
        $repo->marcarLeidos($telefono);

        $aviso = $_SESSION['whatsapp_aviso'] ?? null;
        unset($_SESSION['whatsapp_aviso']);

        $cliente = $repo->clientePorTelefono($telefono);

        return view('whatsapp/conversacion', [
            'telefono' => $telefono,
            'legible' => TelefonoWhatsapp::desde('+' . $telefono)?->legible() ?? '+' . $telefono,
            'cliente' => $cliente,
            'mensajes' => $mensajes,
            'ventanaAbierta' => $this->container()->get(ResponderWhatsappHandler::class)->ventanaAbierta($telefono),
            'aviso' => $aviso,
        ]);
    }

    public function responder(string $telefono): RedirectResponse
    {
        if (!Csrf::verify($this->request->getPost('_csrf'))) {
            $_SESSION['whatsapp_aviso'] = ['tipo' => 'error', 'texto' => 'Sesion expirada. Intente de nuevo.'];

            return redirect()->to('/whatsapp/' . $telefono);
        }

        try {
            $this->container()->get(ResponderWhatsappHandler::class)->handle(
                $telefono,
                (string) $this->request->getPost('texto'),
                isset($_SESSION['usuario_id']) ? (string) $_SESSION['usuario_id'] : null,
            );
            $_SESSION['whatsapp_aviso'] = ['tipo' => 'ok', 'texto' => 'Mensaje enviado.'];
        } catch (ValidationException $e) {
            $_SESSION['whatsapp_aviso'] = ['tipo' => 'error', 'texto' => $e->getMessage()];
        }

        return redirect()->to('/whatsapp/' . $telefono);
    }
}
