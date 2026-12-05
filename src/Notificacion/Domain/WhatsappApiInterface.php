<?php

declare(strict_types=1);

namespace Courier\Notificacion\Domain;

/**
 * Envio de mensajes por la API oficial de WhatsApp (plantillas aprobadas por Meta).
 * Distinto de PrepararAvisoWhatsapp, que solo abre wa.me para enviar a mano.
 */
interface WhatsappApiInterface
{
    /** true si el envio por API esta activado y configurado (token y numero en .env). */
    public function disponible(): bool;

    /**
     * @param string       $telefono   solo digitos con codigo de pais (ej. 50761234567)
     * @param list<string> $parametros valores de {{1}}, {{2}}... del cuerpo de la plantilla
     * @return array{ok: bool, wamid: ?string, error: ?string}
     */
    public function enviarPlantilla(string $telefono, string $plantilla, array $parametros): array;

    /**
     * Texto libre: WhatsApp solo lo entrega si el cliente escribio en las ultimas 24 h.
     *
     * @return array{ok: bool, wamid: ?string, error: ?string}
     */
    public function enviarTexto(string $telefono, string $texto): array;
}
