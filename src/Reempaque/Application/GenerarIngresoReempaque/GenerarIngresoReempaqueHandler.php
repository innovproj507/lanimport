<?php

declare(strict_types=1);

namespace Courier\Reempaque\Application\GenerarIngresoReempaque;

use Courier\Carga\Application\RegistrarCarga\RegistrarCargaCommand;
use Courier\Carga\Application\RegistrarCarga\RegistrarCargaHandler;
use Courier\Carga\Domain\BitacoraCargaInterface;
use Courier\Carga\Domain\CargaRepositoryInterface;
use Courier\Carga\Domain\TipoEnvio;
use Courier\Carga\Infrastructure\Persistence\PdoHistorialEstadoRepository;
use Courier\Lpn\Application\GenerarLpnsParaCarga\GenerarLpnsParaCargaCommand;
use Courier\Lpn\Application\GenerarLpnsParaCarga\GenerarLpnsParaCargaHandler;
use Courier\Lpn\Domain\EstadoLpn;
use Courier\Lpn\Domain\LpnRepositoryInterface;
use Courier\Reempaque\Domain\EstadoReempaqueOrden;
use Courier\Reempaque\Domain\ReempaqueOrdenRepositoryInterface;
use Courier\Shared\Domain\Exception\NotFoundException;
use Courier\Shared\Domain\Exception\ValidationException;
use Courier\Shared\Infrastructure\Persistence\UnitOfWork;

/**
 * Nuevo ingreso de un reempaque terminado: las cajas armadas pasan a cargas nuevas (tracking
 * nuevo) con sus propias medidas (W, H, L, P3, peso), una linea por caja, p.ej. para aereo.
 *
 *  - Una carga nueva por cada carga de origen (CajasPorCarga): 412208 en 5 cajas -> su carga
 *    nueva con etiquetas 1/5...5/5, su proveedor y su aduanero. Son del cliente de las cajas.
 *  - Se generan sus etiquetas (una por caja): se imprimen, se pegan y bodega las escanea en
 *    Recepcion como cualquier ingreso. Cada caja queda enlazada a su bulto nuevo (genealogia).
 *  - Las cargas originales cuyos bultos quedaron todos en las cajas pasan a "Reempacada": sus
 *    kilos y bultos ya no se cuentan aparte (van en la carga nueva).
 */
final class GenerarIngresoReempaqueHandler
{
    private const PIE3_CM = 28_316.846592;

    public function __construct(
        private readonly ReempaqueOrdenRepositoryInterface $ordenes,
        private readonly LpnRepositoryInterface $lpns,
        private readonly CargaRepositoryInterface $cargas,
        private readonly RegistrarCargaHandler $registrarCarga,
        private readonly GenerarLpnsParaCargaHandler $generarLpns,
        private readonly PdoHistorialEstadoRepository $historial,
        private readonly UnitOfWork $unitOfWork,
        private readonly ?BitacoraCargaInterface $bitacora = null,
    ) {
    }

    /** @return array{cargaId: string, tracking: string, generadas: array<int, array{cargaId: string, tracking: string, cajas: int, origen: array<int, string>}>, reempacadas: array<int, string>} */
    public function handle(GenerarIngresoReempaqueCommand $command): array
    {
        $orden = $this->ordenes->findById($command->ordenId) ?? throw new NotFoundException('Orden de reempaque no encontrada.');

        if ($orden->estado() !== EstadoReempaqueOrden::COMPLETADO) {
            throw new ValidationException('El reempaque debe estar terminado (todas las cajas cerradas) para generar el nuevo ingreso.');
        }

        if ($this->ordenes->cargaGenerada($orden->id()) !== null) {
            throw new ValidationException('Este reempaque ya tiene su nuevo ingreso.');
        }

        $tipoEnvio = TipoEnvio::desdeFormulario($command->tipoEnvio);
        $descripcion = trim($command->descripcion);
        if ($descripcion === '') {
            throw new ValidationException('Escriba la descripcion de la mercancia.');
        }
        if ($command->valorTotal < 0) {
            throw new ValidationException('El valor no puede ser negativo.');
        }

        // Cajas: todas deben estar disponibles (no en una OS) y con sus medidas.
        $cajas = [];
        foreach ($orden->destinoLpnIds() as $i => $cajaId) {
            $caja = $this->lpns->findById($cajaId) ?? throw new ValidationException('Una caja del reempaque ya no existe.');

            if ($caja->estado() !== EstadoLpn::AVAILABLE) {
                throw new ValidationException("La caja {$caja->codigo()} esta " . mb_strtolower($caja->estado()->label()) . ': sáquela de la orden de salida antes de generar el nuevo ingreso.');
            }

            $m = $command->medidas[$cajaId] ?? null;
            if ($m === null || $m['ancho'] <= 0 || $m['alto'] <= 0 || $m['largo'] <= 0 || $m['peso'] <= 0) {
                throw new ValidationException("Escriba ancho, alto, largo y peso de la caja {$caja->codigo()}.");
            }

            $cajas[] = ['lpn' => $caja, 'medidas' => $m];
        }

        if ($cajas === []) {
            throw new ValidationException('El reempaque no tiene cajas.');
        }

        // Cargas originales (de los bultos que entraron al reempaque).
        $originales = [];
        foreach ($orden->origenLpnIds() as $origenId) {
            $cargaId = $this->lpns->findById($origenId)?->cargaId();
            if ($cargaId !== null && !isset($originales[$cargaId])) {
                $originales[$cargaId] = $this->cargas->findById($cargaId);
            }
        }
        $originales = array_filter($originales);

        // Valor de cada caja: el total repartido parejo; la ultima se lleva el redondeo.
        $n = count($cajas);
        $valorCaja = round($command->valorTotal / $n, 2);
        $valorDe = [];
        foreach (array_values($cajas) as $i => $c) {
            $valorDe[$c['lpn']->id()] = $i === $n - 1 ? round($command->valorTotal - $valorCaja * ($n - 1), 2) : $valorCaja;
        }
        $medidasDe = [];
        foreach ($cajas as $c) {
            $medidasDe[$c['lpn']->id()] = $c['medidas'];
        }

        // Una carga nueva por cada carga de origen, con sus cajas: asi cada una numera sus
        // etiquetas (1/5...) y lleva su proveedor y su marca.
        $grupos = \Courier\Reempaque\Domain\CajasPorCarga::agrupar(array_map(static fn ($c) => $c['lpn'], $cajas), $this->lpns);
        $generadas = [];
        $cajaABulto = [];
        foreach ($grupos as $grupo) {
            $deGrupo = array_values(array_filter(array_map(static fn ($id) => $originales[$id] ?? null, $grupo['cargas'])));
            $proveedores = array_values(array_unique(array_filter(array_map(static fn ($c) => trim($c->proveedor()), $deGrupo))));
            $aduanero = null;
            foreach ($deGrupo as $c) {
                $aduanero ??= $c->aduanero();
            }
            $trackings = array_map(static fn ($c) => (string) $c->trackingNumero(), $deGrupo);
            $primera = $deGrupo[0] ?? null;

            $lineas = [];
            foreach ($grupo['cajas'] as $caja) {
                $m = $medidasDe[$caja->id()];
                $lineas[] = [
                    'descripcion' => mb_substr($descripcion, 0, 190),
                    'unidadMedida' => 'caja',
                    'cantidad' => 1,
                    'ancho' => (float) $m['ancho'],
                    'alto' => (float) $m['alto'],
                    'largo' => (float) $m['largo'],
                    'peso' => (float) $m['peso'],
                    'valor' => $valorDe[$caja->id()],
                    'marca' => $caja->marca(),
                    'cubicajePies' => $m['p3'] !== null && $m['p3'] > 0 ? (float) $m['p3'] : round($m['ancho'] * $m['alto'] * $m['largo'] / self::PIE3_CM, 4),
                ];
            }
            $nCajas = count($grupo['cajas']);

            $notas = trim("Nuevo ingreso del reempaque {$orden->codigo()}: " . $nCajas . ' caja(s) con los bultos de ' . implode(', ', $trackings) . '.'
                . ($command->notas !== null && trim($command->notas) !== '' ? "\n" . trim($command->notas) : ''));

            $registro = $this->registrarCarga->handle(new RegistrarCargaCommand(
                $orden->clienteCajas() ?? $grupo['cajas'][0]->clienteId(), // varios clientes: el de sus cajas
                $proveedores !== [] ? mb_substr(implode(' / ', $proveedores), 0, 190) : 'REEMPAQUE ' . $orden->codigo(),
                count($proveedores) === 1 && $primera !== null ? $primera->proveedorIdentificador() : null,
                $aduanero?->identificador(),
                $aduanero?->nombre(),
                null,
                null,
                [],
                $command->usuarioId,
                date('Y-m-d'),
                $lineas,
                $notas,
                null,
                null,
                false, // aviso interno: no se le escribe al cliente por el reingreso
                null,
                $grupo['cajas'][0]->bodegaId(),
                $tipoEnvio->value,
            ));

            // Una etiqueta por caja (lineas en el mismo orden que las cajas).
            $this->generarLpns->handle(new GenerarLpnsParaCargaCommand($registro->cargaId, $command->usuarioId));
            $nuevos = array_values($this->lpns->findByCargaId($registro->cargaId));
            foreach ($grupo['cajas'] as $i => $caja) {
                if (isset($nuevos[$i])) {
                    $cajaABulto[$caja->id()] = $nuevos[$i]->id();
                }
            }

            $generadas[] = ['cargaId' => $registro->cargaId, 'tracking' => $registro->trackingNumero, 'cajas' => $nCajas, 'origen' => $trackings];
        }

        $primeraGenerada = $generadas[0];
        $listaTrackings = implode(', ', array_map(static fn ($g) => $g['tracking'], $generadas));

        $reempacadas = $this->unitOfWork->run(function () use ($cajas, $orden, $primeraGenerada, $listaTrackings, $cajaABulto, $originales, $command): array {
            // Las cajas dejan de existir por si mismas: ahora son los bultos de las cargas nuevas.
            foreach ($cajas as $c) {
                $c['lpn']->consumirPorReempaque();
                $this->lpns->save($c['lpn']);
            }
            $this->ordenes->registrarIngresoGenerado($orden->id(), $primeraGenerada['cargaId'], $cajaABulto);

            // Originales que ya no tienen bultos propios en bodega: pasan a "Reempacada".
            $reempacadas = [];
            foreach ($originales as $carga) {
                $quedan = array_filter($this->lpns->findByCargaId($carga->id()), static fn ($l) => $l->estado() !== EstadoLpn::CONSUMED);
                if ($quedan !== [] || !$carga->estado()->canTransitionTo(\Courier\Carga\Domain\CargaStatus::REEMPACADA)) {
                    continue;
                }
                $antes = count($carga->historial());
                $carga->marcarReempacada($command->usuarioId, "Reempacada en el nuevo ingreso {$listaTrackings} ({$orden->codigo()})");
                $this->cargas->save($carga);
                foreach (array_slice($carga->historial(), $antes) as $entrada) {
                    $this->historial->append($carga->id(), $entrada);
                }
                $reempacadas[] = (string) $carga->trackingNumero();
            }

            return $reempacadas;
        });

        $this->bitacora?->registrarPorLpns($orden->origenLpnIds(), 'reempaque', "{n} bulto(s) reempacados pasan al nuevo ingreso {$listaTrackings} ({$orden->codigo()})");
        foreach ($generadas as $g) {
            $this->bitacora?->registrar($g['cargaId'], 'reempaque', "Nuevo ingreso del reempaque {$orden->codigo()}: {$g['cajas']} caja(s) con los bultos de " . implode(', ', $g['origen']));
        }

        return ['cargaId' => $primeraGenerada['cargaId'], 'tracking' => $primeraGenerada['tracking'], 'generadas' => $generadas, 'reempacadas' => $reempacadas];
    }
}
