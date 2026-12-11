<?php

declare(strict_types=1);

namespace Courier\Carga\Application\ConsultarTrackingPorContenedor;

use Courier\Shared\Application\QueryInterface;

final class ConsultarTrackingPorContenedorQuery implements QueryInterface
{
    /**
     * @param string|null $soloClienteId si viene, solo las cargas de ese cliente
     * @param string|null $soloAduanero si viene, solo las cargas con ese aduanero (identificador)
     */
    public function __construct(
        public readonly string $numeroContenedor,
        public readonly ?string $soloClienteId = null,
        public readonly ?string $soloAduanero = null,
    ) {
    }
}
