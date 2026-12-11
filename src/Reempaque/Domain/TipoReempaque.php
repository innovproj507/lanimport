<?php

declare(strict_types=1);

namespace Courier\Reempaque\Domain;

enum TipoReempaque: string
{
    // Bodega decide: juntar varias cajas en menos, repartir una en varias, o ambas en la misma orden.
    case REEMPACAR = 'repack';
    // Consolidar y Dividir ya no se ofrecen (los cubre Reempacar); se conservan para leer ordenes antiguas.
    case CONSOLIDATION = 'consolidation';
    case SPLIT = 'split';
    case KITTING = 'kitting';
    case REPRESENTATION_CHANGE = 'representation_change';

    public function label(): string
    {
        return match ($this) {
            self::REEMPACAR => 'Reempacar',
            self::CONSOLIDATION => 'Consolidar',
            self::SPLIT => 'Dividir',
            self::KITTING => 'Kitting',
            self::REPRESENTATION_CHANGE => 'Cambiar caja',
        };
    }

    public function descripcion(): string
    {
        return match ($this) {
            self::REEMPACAR => 'Bodega decide en cuantas cajas: juntar varias en menos (10 en 5), repartir una en varias (1 en 2), o ambas.',
            self::CONSOLIDATION => 'Varias cajas en una caja o paleta.',
            self::SPLIT => 'Una caja o paleta en varias (por ejemplo, una paleta que no cabe).',
            self::KITTING => 'Armado de kits.',
            self::REPRESENTATION_CHANGE => 'Cambiar una caja danada por una nueva, una por una.',
        };
    }

    /** Un mismo bulto puede repartirse en varias cajas nuevas al reempacar (y en las ordenes antiguas de dividir). */
    public function permiteBultoEnVariasCajas(): bool
    {
        return $this === self::REEMPACAR || $this === self::SPLIT;
    }

    /** @return array<int, self> los tipos que inventario/trafico pueden ordenar */
    public static function seleccionables(): array
    {
        return [self::REEMPACAR, self::REPRESENTATION_CHANGE];
    }
}
