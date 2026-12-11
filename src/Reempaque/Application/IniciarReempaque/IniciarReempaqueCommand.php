<?php

declare(strict_types=1);

namespace Courier\Reempaque\Application\IniciarReempaque;

use Courier\Shared\Application\CommandInterface;

final class IniciarReempaqueCommand implements CommandInterface
{
    /**
     * @param array<int, string> $clienteIds clientes elegidos (uno o varios); los bultos deben ser de ellos
     * @param array<int, string> $origenLpnIds
     */
    public function __construct(
        public readonly string $tipo,
        public readonly array $clienteIds,
        public readonly array $origenLpnIds,
        public readonly string $usuarioId,
        // Lo que trafico le indica a bodega, ej. "1 paleta con todo".
        public readonly ?string $instrucciones = null,
        // Las cajas nuevas quedan a nombre de este cliente (null = el mismo de las cargas).
        public readonly ?string $clienteDestinoId = null,
    ) {
    }
}
