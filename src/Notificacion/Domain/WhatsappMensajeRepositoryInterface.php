<?php

declare(strict_types=1);

namespace Courier\Notificacion\Domain;

use DateTimeImmutable;

/**
 * Bandeja de WhatsApp: lo que escriben los clientes al numero de la API y lo que responde el equipo.
 * Una conversacion es el telefono del cliente (solo digitos, con codigo de pais).
 */
interface WhatsappMensajeRepositoryInterface
{
    /** @return bool false si el mensaje ya estaba guardado (Meta puede entregar el mismo evento dos veces) */
    public function guardarEntrante(string $telefono, ?string $nombrePerfil, string $tipo, ?string $texto, string $wamid, DateTimeImmutable $fecha): bool;

    public function guardarSaliente(string $telefono, string $texto, ?string $wamid, ?string $usuarioId, ?string $error): void;

    /** Actualiza el estado de entrega de un mensaje saliente. @return bool true si el wamid era de un mensaje saliente */
    public function registrarEstadoEntrega(string $wamid, string $estado, ?string $error): bool;

    /**
     * @return array<int, array{telefono: string, legible: string, cliente_id: ?string, cliente: ?string, nombre_perfil: ?string, ultimo_texto: ?string, ultima_direccion: string, ultima_fecha: string, sin_leer: int}>
     */
    public function conversaciones(int $limite = 100): array;

    /** @return array<int, array{id: string, direccion: string, tipo: string, texto: ?string, estado_entrega: ?string, error: ?string, usuario: ?string, fecha: string}> */
    public function mensajes(string $telefono, int $limite = 200): array;

    public function marcarLeidos(string $telefono): void;

    /** Conversaciones con mensajes del cliente sin leer (para la campana). */
    public function conversacionesSinLeer(): int;

    /** Fecha del ultimo mensaje del cliente: WhatsApp solo deja escribir texto libre en las 24 h siguientes. */
    public function ultimoEntrante(string $telefono): ?DateTimeImmutable;

    /** Cliente registrado con ese telefono (id y nombre), o null. @return array{id: string, nombre: string}|null */
    public function clientePorTelefono(string $telefono): ?array;
}
