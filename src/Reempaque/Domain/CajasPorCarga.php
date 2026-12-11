<?php

declare(strict_types=1);

namespace Courier\Reempaque\Domain;

use Courier\Lpn\Domain\Lpn;
use Courier\Lpn\Domain\LpnRepositoryInterface;

/**
 * Reparte las cajas de un reempaque por carga de origen: cada caja va con la carga que mas
 * bultos tiene dentro (empate: el primer tracking). Asi cada carga numera sus propias cajas
 * (412208: 1/5...5/5) y lleva su proveedor, aunque el reempaque junte varias cargas.
 */
final class CajasPorCarga
{
    /**
     * @param array<int, Lpn> $cajas
     * @return array<string, array{cajas: array<int, Lpn>, cargas: array<int, string>}> cargaId principal => sus cajas
     *         (orden natural de codigo) y todas las cargas con bultos en ellas; grupos en el orden de su primera caja
     */
    public static function agrupar(array $cajas, LpnRepositoryInterface $lpns): array
    {
        usort($cajas, static fn (Lpn $a, Lpn $b) => strnatcmp((string) $a->codigo(), (string) $b->codigo()));

        $grupos = [];
        foreach ($cajas as $caja) {
            $porCarga = [];
            foreach ($lpns->bultosContenidos($caja->id()) as $b) {
                $porCarga[$b['cargaId']] = ($porCarga[$b['cargaId']] ?? 0) + 1;
            }
            // Una caja sin contenido conocido queda en su propio grupo.
            $principal = '';
            $max = 0;
            foreach ($porCarga as $cargaId => $n) {
                if ($n > $max) {
                    [$principal, $max] = [(string) $cargaId, $n];
                }
            }

            $grupos[$principal]['cajas'][] = $caja;
            foreach (array_keys($porCarga) as $cargaId) {
                $grupos[$principal]['cargas'][(string) $cargaId] = (string) $cargaId;
            }
            $grupos[$principal]['cargas'] ??= [];
        }

        foreach ($grupos as &$g) {
            $g['cargas'] = array_values($g['cargas']);
        }
        unset($g);

        return $grupos;
    }
}
