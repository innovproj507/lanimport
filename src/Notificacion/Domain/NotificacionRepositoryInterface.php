<?php

declare(strict_types=1);

namespace Courier\Notificacion\Domain;

interface NotificacionRepositoryInterface
{
    public function save(Notificacion $notificacion): void;

    /**
     * Estado de entrega que Meta informa por el webhook para un mensaje de la API de WhatsApp
     * (sent, delivered, read, failed). Ignora un estado anterior al ya guardado (llegan desordenados).
     *
     * @return bool true si encontro el mensaje por su wamid
     */
    public function registrarEstadoEntrega(string $wamid, string $estado, ?string $error = null): bool;

    /**
     * Historial de avisos al cliente (correo y WhatsApp) de una carga, mas recientes primero.
     *
     * @return array<int, array{destinatario: string, canal: string, asunto: string, estado: string, error: ?string, fecha: string}>
     */
    public function listarPorCarga(string $cargaId): array;
}
