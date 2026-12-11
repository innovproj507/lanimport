<?php

declare(strict_types=1);

namespace Courier\Lpn\Application\RecibirCargaSinEscaneo;

use Courier\Shared\Application\CommandInterface;

final class RecibirCargaSinEscaneoCommand implements CommandInterface
{
    public function __construct(
        public readonly string $cargaId,
        public readonly string $motivo,
        public readonly string $usuarioId,
    ) {
    }
}
