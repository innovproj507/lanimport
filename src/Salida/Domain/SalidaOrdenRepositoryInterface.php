<?php

declare(strict_types=1);

namespace Courier\Salida\Domain;

interface SalidaOrdenRepositoryInterface
{
    public function save(SalidaOrden $orden): void;

    public function findById(string $id): ?SalidaOrden;

    /**
     * Guarda SOLO el escaneo de una linea (escaneado=1 y su fecha), sin reescribir la cabecera ni las
     * demas lineas. Un escaneo no cambia la cabecera de la orden. Un escaneo ya guardado no se desmarca.
     */
    public function guardarEscaneoLinea(string $ordenId, string $lpnId, ?\DateTimeImmutable $escaneadoAt): void;

    /**
     * Nombres de los clientes que van en cada salida (una salida puede ser consolidada).
     *
     * @param array<int, string> $ordenIds
     * @return array<string, array<int, string>> ordenId => nombres
     */
    public function clientesPorOrden(array $ordenIds): array;

    /**
     * Nombres de los aduaneros de las cargas que van en cada salida (incluye las cargas de los
     * bultos que van dentro de cajas de reempaque).
     *
     * @param array<int, string> $ordenIds
     * @return array<string, array<int, string>> ordenId => nombres
     */
    public function aduanerosPorOrden(array $ordenIds): array;

    /** Siguiente consecutivo DO del ano (bloquea las filas del ano: llamar dentro del UnitOfWork). */
    public function siguienteNumeroDo(int $anio): int;

    /** Si otro DO (distinto de $exceptoOrdenId) ya tiene ese numero en ese ano. */
    public function existeNumeroDo(int $anio, int $numero, string $exceptoOrdenId): bool;

    /**
     * Avance de la salida agrupado por carga, para que bodega escanee carga por carga.
     *
     * @return array<int, array{cargaId: string, tracking: string, cliente: string, marca: ?string, factura: ?array{ruta: string, nombre: string}, total: int, escaneadas: int, pendientes: array<int, string>, codigos: array<int, string>}>
     */
    public function avancePorCarga(string $ordenId): array;

    /**
     * Salidas no canceladas que llevan bultos (LPNs) de la carga, la mas reciente primero.
     *
     * @return array<int, array{id: string, etiquetaDo: string}>
     */
    public function ordenesConCarga(string $cargaId): array;

    /**
     * Para la "Orden de carga" que trafico imprime y entrega a bodega: cada bulto de la salida
     * con su carga, n/total de la etiqueta y ubicacion, agrupados por carga (cajas reempacadas aparte).
     *
     * "quedan": los bultos de la carga que NO van en esta salida (carga que sale en parte).
     *
     * @return array<int, array{tracking: string, cliente: string, marca: ?string, totalCarga: int,
     *     bultos: array<int, array{codigo: string, numero: ?int, ubicacion: ?string, escaneado: bool}>,
     *     quedan: array<int, array{codigo: string, numero: ?int, ubicacion: ?string, estado: string, otraSalida: ?string}>}>
     */
    public function detalleCargue(string $ordenId): array;

    /** Ultima salida confirmada que llevo bultos (LPNs) de la carga, o null si aun no sale. */
    public function ultimaConfirmadaConCarga(string $cargaId): ?SalidaOrden;

    /**
     * @param array{estado?: string, clienteId?: string} $filtros
     * @return array<int, SalidaOrden>
     */
    public function search(array $filtros): array;

    /**
     * Filas del manifiesto de la salida: una por carga, con los bultos que salen y sus
     * kilos, m3, pies3 y valor (prorrateados si solo sale parte de la carga). Tambien la usa
     * el reporte de salida (fecha de ingreso, aduanero y descripcion de cada carga).
     *
     * @return array<int, array{cliente: string, marca: string, compania: string, tracking: ?string, bultos: int, bultosCarga: int, kilos: float, m3: float, pies3: float, valor: float, fechaIngreso: ?string, aduanero: string, descripcion: string}>
     */
    public function manifiesto(string $ordenId): array;

    /** Borra la salida con sus lineas y fotos (una salida cancelada o que quedo sin cargas no se guarda). */
    public function eliminar(string $ordenId): void;

    /** Las fotos de las cargas que ya no estan en el origen pasan al destino, junto con sus bultos. */
    public function pasarFotosDeCargasMovidas(string $origenId, string $destinoId): void;

    /**
     * Carga dividida entre dos salidas (parte de sus bultos paso al destino): sus fotos del origen
     * se copian al destino (mismo archivo), para que se vean en las dos.
     */
    public function copiarFotosDeCargasDivididas(string $origenId, string $destinoId): void;
}
