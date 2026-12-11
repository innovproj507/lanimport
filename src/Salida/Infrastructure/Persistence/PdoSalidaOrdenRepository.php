<?php

declare(strict_types=1);

namespace Courier\Salida\Infrastructure\Persistence;

use Courier\Salida\Domain\EstadoSalidaOrden;
use Courier\Salida\Domain\SalidaLinea;
use Courier\Salida\Domain\SalidaOrden;
use Courier\Salida\Domain\SalidaOrdenRepositoryInterface;
use Courier\Salida\Domain\ValueObject\DatosEmbarque;
use Courier\Shared\Domain\ValueObject\Uuid;
use DateTimeImmutable;
use Courier\Shared\Domain\BodegaActivaInterface;
use PDO;

final class PdoSalidaOrdenRepository implements SalidaOrdenRepositoryInterface
{
    public function __construct(
        private readonly PDO $connection,
        private readonly ?BodegaActivaInterface $bodegaActiva = null,
    ) {
    }

    public function save(SalidaOrden $orden): void
    {
        if ($this->findHeader($orden->id()) === null) {
            $this->insert($orden);

            return;
        }

        $this->update($orden);
    }

    private function insert(SalidaOrden $orden): void
    {
        // El DO lo trae la orden (trafico la arma con DO, o lo genera despues con asignarDo());
        // una orden de salida de inventario se guarda sin DO (do_anio/do_numero NULL).
        $stmt = $this->connection->prepare(
            'INSERT INTO salida_ordenes (
                id, bodega_id, do_anio, do_numero, cliente_id, aduanero_identificador, estado, creado_por_usuario_id, created_at, confirmed_at,
                numero_contenedor, numero_sello, naviera_id, nombre_barco, fecha_cargue, fecha_salida_etd, destino_final
            ) VALUES (
                :id, :bodega_id, :do_anio, :do_numero, :cliente_id, :aduanero_identificador, :estado, :creado_por_usuario_id, :created_at, :confirmed_at,
                :numero_contenedor, :numero_sello, :naviera_id, :nombre_barco, :fecha_cargue, :fecha_salida_etd, :destino_final
            )'
        );

        $stmt->execute([
            ':id' => $orden->id(),
            ':bodega_id' => $orden->bodegaId(),
            ':do_anio' => $orden->doAnio(),
            ':do_numero' => $orden->doNumero(),
            ':cliente_id' => $orden->clienteId(),
            ':aduanero_identificador' => $orden->aduaneroIdentificador(),
            ':estado' => $orden->estado()->value,
            ':creado_por_usuario_id' => $orden->creadoPorUsuarioId(),
            ':created_at' => $orden->createdAt()->format('Y-m-d H:i:s'),
            ':confirmed_at' => $orden->confirmedAt()?->format('Y-m-d H:i:s'),
        ] + $this->parametrosEmbarque($orden));

        $secuencia = (int) $this->connection->lastInsertId();
        // OS = orden de salida (la arma inventario); el DO lo genera trafico. Las anteriores conservan SAL-.
        $codigo = 'OS-' . str_pad((string) $secuencia, 6, '0', STR_PAD_LEFT);

        $update = $this->connection->prepare('UPDATE salida_ordenes SET codigo = :codigo WHERE id = :id');
        $update->execute([':codigo' => $codigo, ':id' => $orden->id()]);

        $insertLinea = $this->connection->prepare(
            'INSERT INTO salida_lineas (id, salida_orden_id, lpn_id, escaneado, escaneado_at)
             VALUES (:id, :salida_orden_id, :lpn_id, :escaneado, :escaneado_at)'
        );

        foreach ($orden->lineas() as $linea) {
            $insertLinea->execute([
                ':id' => (string) Uuid::generate(),
                ':salida_orden_id' => $orden->id(),
                ':lpn_id' => $linea->lpnId(),
                ':escaneado' => $linea->escaneado() ? 1 : 0,
                ':escaneado_at' => $linea->escaneadoAt()?->format('Y-m-d H:i:s'),
            ]);
        }
    }

    private function update(SalidaOrden $orden): void
    {
        $stmt = $this->connection->prepare(
            'UPDATE salida_ordenes SET estado = :estado, nota = :nota, comentario_cierre = :comentario_cierre, confirmado_por_usuario_id = :confirmado_por, confirmed_at = :confirmed_at, cliente_id = :cliente_id, do_anio = :do_anio, do_numero = :do_numero,
                numero_contenedor = :numero_contenedor, numero_sello = :numero_sello, naviera_id = :naviera_id,
                nombre_barco = :nombre_barco, fecha_cargue = :fecha_cargue, fecha_salida_etd = :fecha_salida_etd,
                destino_final = :destino_final
             WHERE id = :id'
        );

        $stmt->execute([
            ':id' => $orden->id(),
            ':estado' => $orden->estado()->value,
            ':nota' => $orden->nota(),
            ':comentario_cierre' => $orden->comentarioCierre(),
            ':confirmado_por' => $orden->confirmadoPorUsuarioId(),
            ':confirmed_at' => $orden->confirmedAt()?->format('Y-m-d H:i:s'),
            ':cliente_id' => $orden->clienteId(),
            ':do_anio' => $orden->doAnio(),
            ':do_numero' => $orden->doNumero(),
        ] + $this->parametrosEmbarque($orden));

        // Solo se borran las lineas que esta operacion saco (pasaron a otro DO o volvieron a bodega).
        // Antes se borraba "todo lo que no estaba en memoria", y un escaneo que leyo la orden justo
        // antes de que otro usuario agregara cargas borraba esas lineas: los bultos quedaban
        // reservados sin orden.
        $sacados = $orden->lpnIdsSacados();
        if ($sacados !== []) {
            $marcas = implode(',', array_fill(0, count($sacados), '?'));
            $borrar = $this->connection->prepare(
                "DELETE FROM salida_lineas WHERE salida_orden_id = ? AND lpn_id IN ({$marcas})"
            );
            $borrar->execute(array_merge([$orden->id()], $sacados));
        }

        // Lineas nuevas (cargas agregadas a una salida pendiente) se insertan; las demas se actualizan.
        // Un escaneo ya guardado no se desmarca (dos PDA escaneando la misma orden a la vez).
        $upsertLinea = $this->connection->prepare(
            'INSERT INTO salida_lineas (id, salida_orden_id, lpn_id, escaneado, escaneado_at)
             VALUES (:id, :salida_orden_id, :lpn_id, :escaneado, :escaneado_at)
             ON DUPLICATE KEY UPDATE escaneado_at = IF(escaneado = 1, escaneado_at, VALUES(escaneado_at)),
                escaneado = GREATEST(escaneado, VALUES(escaneado))'
        );

        foreach ($orden->lineas() as $linea) {
            $upsertLinea->execute([
                ':id' => (string) Uuid::generate(),
                ':escaneado' => $linea->escaneado() ? 1 : 0,
                ':escaneado_at' => $linea->escaneadoAt()?->format('Y-m-d H:i:s'),
                ':salida_orden_id' => $orden->id(),
                ':lpn_id' => $linea->lpnId(),
            ]);
        }
    }

    public function guardarEscaneoLinea(string $ordenId, string $lpnId, ?DateTimeImmutable $escaneadoAt): void
    {
        $stmt = $this->connection->prepare(
            'UPDATE salida_lineas SET escaneado = 1, escaneado_at = :at
             WHERE salida_orden_id = :orden AND lpn_id = :lpn AND escaneado = 0'
        );
        $stmt->execute([
            ':at' => ($escaneadoAt ?? new DateTimeImmutable())->format('Y-m-d H:i:s'),
            ':orden' => $ordenId,
            ':lpn' => $lpnId,
        ]);
    }

    public function findById(string $id): ?SalidaOrden
    {
        $row = $this->findHeader($id);

        if ($row === null) {
            return null;
        }

        return $this->hydrate($row, $this->hydrarLineas($id));
    }

    public function clientesPorOrden(array $ordenIds): array
    {
        if ($ordenIds === []) {
            return [];
        }

        $marcas = implode(',', array_fill(0, count($ordenIds), '?'));
        $stmt = $this->connection->prepare(
            "SELECT DISTINCT sl.salida_orden_id, TRIM(CONCAT(c.nombre, ' ', COALESCE(c.apellido, ''))) AS nombre
             FROM salida_lineas sl
             JOIN lpns l ON l.id = sl.lpn_id
             JOIN clientes c ON c.id = l.cliente_id
             WHERE sl.salida_orden_id IN ({$marcas})
             ORDER BY nombre"
        );
        $stmt->execute(array_values($ordenIds));

        $resultado = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $resultado[(string) $fila['salida_orden_id']][] = (string) $fila['nombre'];
        }

        return $resultado;
    }

    public function aduanerosPorOrden(array $ordenIds): array
    {
        if ($ordenIds === []) {
            return [];
        }

        // La caja de reempaque no tiene carga: se toma la de los bultos que contiene.
        $marcas = implode(',', array_fill(0, count($ordenIds), '?'));
        $stmt = $this->connection->prepare(
            "SELECT DISTINCT sl.salida_orden_id, a.nombre
             FROM salida_lineas sl
             JOIN lpns l ON l.id = sl.lpn_id
             LEFT JOIN lpn_genealogia g ON l.carga_id IS NULL AND g.lpn_destino_id = l.id
             LEFT JOIN lpns o ON o.id = g.lpn_origen_id
             JOIN cargas ca ON ca.id = COALESCE(l.carga_id, o.carga_id)
             JOIN aduaneros a ON a.identificador = ca.aduanero_identificador
             WHERE sl.salida_orden_id IN ({$marcas})
             ORDER BY a.nombre"
        );
        $stmt->execute(array_values($ordenIds));

        $resultado = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $resultado[(string) $fila['salida_orden_id']][] = (string) $fila['nombre'];
        }

        return $resultado;
    }

    /**
     * Siguiente consecutivo DO del ano. Bloquea las filas del ano (FOR UPDATE) para que dos DO
     * generados al mismo tiempo no tomen el mismo numero: llamar dentro del UnitOfWork.
     */
    public function siguienteNumeroDo(int $anio): int
    {
        $stmt = $this->connection->prepare(
            'SELECT COALESCE(MAX(do_numero), 0) + 1 FROM salida_ordenes WHERE do_anio = :anio FOR UPDATE'
        );
        $stmt->execute([':anio' => $anio]);

        return (int) $stmt->fetchColumn();
    }

    public function existeNumeroDo(int $anio, int $numero, string $exceptoOrdenId): bool
    {
        $stmt = $this->connection->prepare(
            'SELECT COUNT(*) FROM salida_ordenes WHERE do_anio = :anio AND do_numero = :numero AND id <> :id'
        );
        $stmt->execute([':anio' => $anio, ':numero' => $numero, ':id' => $exceptoOrdenId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function eliminar(string $ordenId): void
    {
        // salida_lineas y fotos_evidencia se borran en cascada.
        $this->connection->prepare('DELETE FROM salida_ordenes WHERE id = :id')->execute([':id' => $ordenId]);
    }

    public function pasarFotosDeCargasMovidas(string $origenId, string $destinoId): void
    {
        // Una foto que el destino ya tiene (copia de una carga dividida) no se duplica: sobra la del origen.
        $this->connection->prepare(
            'DELETE f FROM fotos_evidencia f
             JOIN fotos_evidencia d ON d.salida_orden_id = :destino AND d.ruta_archivo = f.ruta_archivo
             WHERE f.salida_orden_id = :origen
               AND NOT EXISTS (
                   SELECT 1 FROM salida_lineas sl JOIN lpns l ON l.id = sl.lpn_id
                   WHERE sl.salida_orden_id = :origen_lineas AND l.carga_id = f.carga_id
               )'
        )->execute([':destino' => $destinoId, ':origen' => $origenId, ':origen_lineas' => $origenId]);

        $stmt = $this->connection->prepare(
            'UPDATE fotos_evidencia f SET f.salida_orden_id = :destino
             WHERE f.salida_orden_id = :origen
               AND NOT EXISTS (
                   SELECT 1 FROM salida_lineas sl JOIN lpns l ON l.id = sl.lpn_id
                   WHERE sl.salida_orden_id = :origen_lineas AND l.carga_id = f.carga_id
               )'
        );
        $stmt->execute([':destino' => $destinoId, ':origen' => $origenId, ':origen_lineas' => $origenId]);
    }

    public function copiarFotosDeCargasDivididas(string $origenId, string $destinoId): void
    {
        // Cargas con bultos en las dos salidas; no se duplica una foto que el destino ya tiene.
        $stmt = $this->connection->prepare(
            "INSERT INTO fotos_evidencia (id, tipo, carga_id, salida_orden_id, ruta_archivo, usuario_id, created_at)
             SELECT UUID(), f.tipo, f.carga_id, :destino, f.ruta_archivo, f.usuario_id, f.created_at
             FROM fotos_evidencia f
             WHERE f.salida_orden_id = :origen AND f.tipo = 'salida'
               AND EXISTS (SELECT 1 FROM salida_lineas sl JOIN lpns l ON l.id = sl.lpn_id
                           WHERE sl.salida_orden_id = :origen2 AND l.carga_id = f.carga_id)
               AND EXISTS (SELECT 1 FROM salida_lineas sl JOIN lpns l ON l.id = sl.lpn_id
                           WHERE sl.salida_orden_id = :destino2 AND l.carga_id = f.carga_id)
               AND NOT EXISTS (SELECT 1 FROM fotos_evidencia d
                               WHERE d.salida_orden_id = :destino3 AND d.ruta_archivo = f.ruta_archivo)"
        );
        $stmt->execute([':destino' => $destinoId, ':origen' => $origenId, ':origen2' => $origenId, ':destino2' => $destinoId, ':destino3' => $destinoId]);
    }

    public function avancePorCarga(string $ordenId): array
    {
        $stmt = $this->connection->prepare(
            "SELECT ca.id AS carga_id, ca.tracking_numero, TRIM(CONCAT(c.nombre, ' ', COALESCE(c.apellido, ''))) AS cliente,
                    l.id AS lpn_id, l.marca, l.codigo, sl.escaneado, l.bodega_id, b.nombre AS bodega,
                    ca.factura_proveedor_ruta, ca.factura_proveedor_nombre
             FROM salida_lineas sl
             JOIN lpns l ON l.id = sl.lpn_id
             LEFT JOIN bodegas b ON b.id = l.bodega_id
             LEFT JOIN cargas ca ON ca.id = l.carga_id
             LEFT JOIN clientes c ON c.id = l.cliente_id
             WHERE sl.salida_orden_id = :orden" . (($fija = $this->bodegaActiva?->fija()) !== null ? ' AND l.bodega_id = :fija' : '') . "
             ORDER BY ca.tracking_numero, l.orden_en_carga, l.codigo"
        );
        $stmt->execute([':orden' => $ordenId] + ($fija !== null ? [':fija' => $fija] : []));

        $porCarga = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            // Una caja reempacada no tiene carga propia: va como grupo propio.
            $clave = $fila['carga_id'] !== null ? (string) $fila['carga_id'] : 'caja-' . $fila['lpn_id'];
            $porCarga[$clave] ??= [
                'cargaId' => $clave,
                'tracking' => $fila['tracking_numero'] !== null ? (string) $fila['tracking_numero'] : 'Caja reempacada',
                'cliente' => (string) ($fila['cliente'] ?? ''),
                'marca' => $fila['marca'] !== null ? (string) $fila['marca'] : null,
                'bodegaId' => (string) $fila['bodega_id'],
                'bodega' => (string) ($fila['bodega'] ?? ''),
                // Factura del proveedor que se subio con la carga (PDF o imagen).
                'factura' => $fila['factura_proveedor_ruta'] !== null
                    ? ['ruta' => (string) $fila['factura_proveedor_ruta'], 'nombre' => (string) ($fila['factura_proveedor_nombre'] ?? 'Factura')]
                    : null,
                'total' => 0,
                'escaneadas' => 0,
                'pendientes' => [],
                'codigos' => [],
            ];
            $porCarga[$clave]['total']++;
            $porCarga[$clave]['codigos'][] = (string) $fila['codigo'];

            if ((bool) $fila['escaneado']) {
                $porCarga[$clave]['escaneadas']++;
            } else {
                $porCarga[$clave]['pendientes'][] = (string) $fila['codigo'];
            }
        }

        // Las que faltan por escanear primero.
        usort($porCarga, static fn (array $a, array $b) => [$a['escaneadas'] >= $a['total'], $a['tracking']] <=> [$b['escaneadas'] >= $b['total'], $b['tracking']]);

        return $porCarga;
    }

    public function detalleCargue(string $ordenId): array
    {
        $stmt = $this->connection->prepare(
            "SELECT l.carga_id, l.id AS lpn_id, l.codigo, l.orden_en_carga, l.marca, sl.escaneado,
                    ca.tracking_numero, TRIM(CONCAT(c.nombre, ' ', COALESCE(c.apellido, ''))) AS cliente,
                    u.codigo AS ubicacion,
                    (SELECT COUNT(*) FROM lpns t WHERE t.carga_id = l.carga_id) AS total_carga
             FROM salida_lineas sl
             JOIN lpns l ON l.id = sl.lpn_id
             LEFT JOIN cargas ca ON ca.id = l.carga_id
             LEFT JOIN clientes c ON c.id = l.cliente_id
             LEFT JOIN ubicaciones u ON u.id = l.ubicacion_id
             WHERE sl.salida_orden_id = :orden
             ORDER BY ca.tracking_numero, l.orden_en_carga, l.codigo"
        );
        $stmt->execute([':orden' => $ordenId]);

        $grupos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            // Una caja reempacada no tiene carga propia: va como grupo propio.
            $clave = $f['carga_id'] !== null ? (string) $f['carga_id'] : 'caja-' . $f['lpn_id'];
            $grupos[$clave] ??= [
                'cargaId' => $clave,
                'tracking' => $f['tracking_numero'] !== null ? (string) $f['tracking_numero'] : 'Caja reempacada',
                'cliente' => (string) ($f['cliente'] ?? ''),
                'marca' => $f['marca'] !== null ? (string) $f['marca'] : null,
                'totalCarga' => (int) $f['total_carga'],
                'bultos' => [],
            ];
            $grupos[$clave]['bultos'][] = [
                'codigo' => (string) $f['codigo'],
                'numero' => $f['orden_en_carga'] !== null ? (int) $f['orden_en_carga'] : null,
                'ubicacion' => $f['ubicacion'] !== null ? (string) $f['ubicacion'] : null,
                'escaneado' => (bool) $f['escaneado'],
            ];
        }

        // Carga que sale en parte: los bultos que NO van en esta salida (se quedan en bodega o van en
        // otra), para que trafico y bodega sepan cuales no se suben.
        $quedan = $this->connection->prepare(
            "SELECT l.codigo, l.orden_en_carga, l.estado, u.codigo AS ubicacion,
                    (SELECT COALESCE(CONCAT('DO.', s.do_numero), s.codigo) FROM salida_lineas x JOIN salida_ordenes s ON s.id = x.salida_orden_id
                     WHERE x.lpn_id = l.id AND s.estado <> 'cancelada' ORDER BY s.created_at DESC LIMIT 1) AS otra_salida
             FROM lpns l
             LEFT JOIN ubicaciones u ON u.id = l.ubicacion_id
             WHERE l.carga_id = :carga AND l.estado NOT IN ('consumed', 'returned')
               AND NOT EXISTS (SELECT 1 FROM salida_lineas sl WHERE sl.lpn_id = l.id AND sl.salida_orden_id = :orden)
             ORDER BY l.orden_en_carga, l.codigo"
        );

        foreach ($grupos as $clave => $g) {
            $grupos[$clave]['quedan'] = [];

            if (str_starts_with((string) $clave, 'caja-')) {
                continue;
            }

            $quedan->execute([':carga' => $clave, ':orden' => $ordenId]);
            $grupos[$clave]['quedan'] = array_map(static fn (array $f) => [
                'codigo' => (string) $f['codigo'],
                'numero' => $f['orden_en_carga'] !== null ? (int) $f['orden_en_carga'] : null,
                'ubicacion' => $f['ubicacion'] !== null ? (string) $f['ubicacion'] : null,
                'estado' => (string) $f['estado'],
                'otraSalida' => $f['otra_salida'] !== null ? (string) $f['otra_salida'] : null,
            ], $quedan->fetchAll(PDO::FETCH_ASSOC));
        }

        return array_values($grupos);
    }

    public function ordenesConCarga(string $cargaId): array
    {
        $stmt = $this->connection->prepare(
            "SELECT DISTINCT so.id, so.do_numero, so.do_anio, so.codigo, so.created_at
             FROM salida_ordenes so
             JOIN salida_lineas sl ON sl.salida_orden_id = so.id
             JOIN lpns l ON l.id = sl.lpn_id
             WHERE l.carga_id = :carga_id AND so.estado <> 'cancelada'
             ORDER BY so.created_at DESC"
        );
        $stmt->execute([':carga_id' => $cargaId]);

        return array_map(static fn (array $r) => [
            'id' => (string) $r['id'],
            'etiquetaDo' => $r['do_numero'] !== null ? "DO.{$r['do_numero']} / {$r['do_anio']}" : (string) $r['codigo'],
        ], $stmt->fetchAll());
    }

    public function ultimaConfirmadaConCarga(string $cargaId): ?SalidaOrden
    {
        $stmt = $this->connection->prepare(
            "SELECT so.id
             FROM salida_ordenes so
             JOIN salida_lineas sl ON sl.salida_orden_id = so.id
             JOIN lpns l ON l.id = sl.lpn_id
             WHERE l.carga_id = :carga_id AND so.estado = 'confirmada'
             ORDER BY so.confirmed_at DESC
             LIMIT 1"
        );
        $stmt->execute([':carga_id' => $cargaId]);
        $id = $stmt->fetchColumn();

        return $id !== false ? $this->findById((string) $id) : null;
    }

    public function search(array $filtros): array
    {
        $where = [];
        $params = [];

        if (!empty($filtros['estado'])) {
            $where[] = 's.estado = :estado';
            $params[':estado'] = $filtros['estado'];
        }

        if (!empty($filtros['clienteId'])) {
            // Tambien las salidas consolidadas que llevan cargas del cliente.
            $where[] = '(s.cliente_id = :cliente_id OR EXISTS (SELECT 1 FROM salida_lineas fl JOIN lpns fp ON fp.id = fl.lpn_id WHERE fl.salida_orden_id = s.id AND fp.cliente_id = :cliente_id_lpn))';
            $params[':cliente_id_lpn'] = $filtros['clienteId'];
            $params[':cliente_id'] = $filtros['clienteId'];
        }

        // Bodega activa: OS/DO armadas ahi o que llevan algun bulto de ahi (un DO puede juntar dos bodegas).
        if (($bodega = $this->bodegaActiva?->id()) !== null) {
            $where[] = '(s.bodega_id = :bodega1 OR EXISTS (SELECT 1 FROM salida_lineas bl JOIN lpns bp ON bp.id = bl.lpn_id WHERE bl.salida_orden_id = s.id AND bp.bodega_id = :bodega2))';
            $params[':bodega1'] = $bodega;
            $params[':bodega2'] = $bodega;
        }

        $sql = 'SELECT s.*, n.nombre AS naviera_nombre FROM salida_ordenes s LEFT JOIN navieras n ON n.id = s.naviera_id';

        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY s.secuencia DESC';

        $stmt = $this->connection->prepare($sql);
        $stmt->execute($params);

        return array_map(
            fn (array $row) => $this->hydrate($row, $this->hydrarLineas((string) $row['id'])),
            $stmt->fetchAll(),
        );
    }

    /** @return array<string, ?string> */
    private function parametrosEmbarque(SalidaOrden $orden): array
    {
        $e = $orden->embarque();

        return [
            ':numero_contenedor' => $e->numeroContenedor,
            ':numero_sello' => $e->numeroSello,
            ':naviera_id' => $e->navieraId,
            ':nombre_barco' => $e->nombreBarco,
            ':fecha_cargue' => $e->fechaCargue?->format('Y-m-d'),
            ':fecha_salida_etd' => $e->fechaSalidaEtd?->format('Y-m-d'),
            ':destino_final' => $e->destinoFinal,
        ];
    }

    public function manifiesto(string $ordenId): array
    {
        // Una fila por carga (y cliente de lo que sale). Kilos, p3 y valor salen de las lineas de la
        // carga (en las lineas son totales de la linea), prorrateados por la parte de la carga que sube.
        // Las cajas reempacadas se abren (genealogia) hasta sus bultos originales, que son los que tienen carga:
        // - un bulto original repartido en N cajas aporta 1/N por cada caja suya que sube (no se cuenta doble);
        // - "bultos" son las unidades fisicas que suben (cajas): cada caja cuenta una vez, en la carga que
        //   mas contenido tiene en ella. Si 10 bultos se reempacaron en 4 cajas, el manifiesto dice 4.
        $stmt = $this->connection->prepare(
            "WITH RECURSIVE contenido (raiz_id, lpn_id) AS (
                 SELECT sl.lpn_id, sl.lpn_id FROM salida_lineas sl WHERE sl.salida_orden_id = :orden
                 UNION
                 SELECT x.raiz_id, g.lpn_origen_id FROM contenido x
                 JOIN lpns p ON p.id = x.lpn_id AND p.carga_id IS NULL
                 JOIN lpn_genealogia g ON g.lpn_destino_id = x.lpn_id
             ),
             originales AS (
                 SELECT DISTINCT x.lpn_id FROM contenido x JOIN lpns o ON o.id = x.lpn_id AND o.carga_id IS NOT NULL
             ),
             -- Hacia abajo: en cuantas cajas finales quedo cada bulto original (1 si no se reempaco).
             arbol (origen, nodo) AS (
                 SELECT o.lpn_id, o.lpn_id FROM originales o
                 UNION
                 SELECT a.origen, g.lpn_destino_id FROM arbol a JOIN lpn_genealogia g ON g.lpn_origen_id = a.nodo
             ),
             partes AS (
                 SELECT a.origen, COUNT(*) AS n FROM arbol a
                 WHERE NOT EXISTS (SELECT 1 FROM lpn_genealogia g WHERE g.lpn_origen_id = a.nodo)
                 GROUP BY a.origen
             )
             SELECT x.raiz_id, ca.id AS carga_id, ca.tracking_numero, ca.proveedor, ca.fecha_ingreso, ca.aduanero_nombre,
                    c.nombre AS cliente_nombre, l.marca, COALESCE(pa.n, 1) AS partes,
                    (SELECT COUNT(*) FROM lpns l2 WHERE l2.carga_id = ca.id) AS bultos_carga,
                    t.kilos, t.valor, t.pies3, t.descripciones
             FROM contenido x
             JOIN lpns l ON l.id = x.lpn_id AND l.carga_id IS NOT NULL
             JOIN cargas ca ON ca.id = l.carga_id
             -- Cliente de lo que sale: la caja reempacada (puede estar a nombre de otro cliente) o el bulto mismo.
             JOIN lpns raiz ON raiz.id = x.raiz_id
             JOIN clientes c ON c.id = raiz.cliente_id
             LEFT JOIN partes pa ON pa.origen = l.id
             LEFT JOIN (
                 SELECT carga_id, SUM(peso) AS kilos, SUM(valor) AS valor,
                        SUM(COALESCE(cubicaje_p3, ancho * alto * largo * cantidad / 28316.846592)) AS pies3,
                        GROUP_CONCAT(DISTINCT NULLIF(descripcion, '') ORDER BY orden SEPARATOR ', ') AS descripciones
                 FROM carga_lineas GROUP BY carga_id
             ) t ON t.carga_id = ca.id
             ORDER BY ca.proveedor, ca.tracking_numero, l.orden_en_carga"
        );
        $stmt->execute([':orden' => $ordenId]);

        $grupos = [];
        $porCaja = []; // raiz => clave de grupo => parte de la carga que lleva esa caja
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $clave = $r['carga_id'] . '|' . $r['cliente_nombre'];
            $parte = 1 / max(1, (int) $r['partes']);
            $grupos[$clave] ??= ['fila' => $r, 'fraccion' => 0.0, 'marcas' => [], 'bultos' => 0];
            $grupos[$clave]['fraccion'] += $parte;
            if ($r['marca'] !== null && $r['marca'] !== '') {
                $grupos[$clave]['marcas'][(string) $r['marca']] = true;
            }
            $porCaja[(string) $r['raiz_id']][$clave] = ($porCaja[(string) $r['raiz_id']][$clave] ?? 0) + $parte;
        }

        // Cada unidad fisica (caja o bulto) cuenta una vez: en la carga con mas contenido en ella
        // (empate: la primera en el orden del manifiesto).
        foreach ($porCaja as $partes) {
            $elegida = null;
            foreach ($partes as $clave => $parte) {
                if ($elegida === null || $parte > $partes[$elegida] + 1e-9) {
                    $elegida = $clave;
                }
            }
            $grupos[$elegida]['bultos']++;
        }

        return array_values(array_map(static function (array $g): array {
            $r = $g['fila'];
            $factor = (int) $r['bultos_carga'] > 0 ? $g['fraccion'] / (int) $r['bultos_carga'] : 1.0;
            $marcas = array_keys($g['marcas']);
            sort($marcas);

            return [
                'cliente' => (string) $r['cliente_nombre'],
                'marca' => implode(', ', $marcas),
                'compania' => $r['proveedor'] !== null ? (string) $r['proveedor'] : 'Reempaque',
                'tracking' => $r['tracking_numero'] !== null ? (string) $r['tracking_numero'] : null,
                'bultos' => $g['bultos'],
                // Total de bultos originales de la carga.
                'bultosCarga' => (int) $r['bultos_carga'],
                'kilos' => round((float) $r['kilos'] * $factor, 2),
                'm3' => round((float) $r['pies3'] * 0.028316846592 * $factor, 3),
                'pies3' => round((float) $r['pies3'] * $factor, 2),
                'valor' => round((float) $r['valor'] * $factor, 2),
                'fechaIngreso' => $r['fecha_ingreso'] !== null ? (string) $r['fecha_ingreso'] : null,
                'aduanero' => (string) ($r['aduanero_nombre'] ?? ''),
                'descripcion' => (string) ($r['descripciones'] ?? ''),
            ];
        }, $grupos));
    }

    /** @return array<string, mixed>|null */
    private function findHeader(string $id): ?array
    {
        $stmt = $this->connection->prepare(
            'SELECT s.*, n.nombre AS naviera_nombre FROM salida_ordenes s
             LEFT JOIN navieras n ON n.id = s.naviera_id WHERE s.id = :id LIMIT 1'
            // Dentro de una transaccion se bloquea la orden hasta el commit: dos operaciones sobre
            // la misma orden (escaneo + agregar cargas) se hacen una despues de la otra.
            . ($this->connection->inTransaction() ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array<int, SalidaLinea> */
    private function hydrarLineas(string $ordenId): array
    {
        $stmt = $this->connection->prepare(
            'SELECT sl.lpn_id, sl.escaneado, sl.escaneado_at, l.codigo
             FROM salida_lineas sl
             INNER JOIN lpns l ON l.id = sl.lpn_id
             WHERE sl.salida_orden_id = :salida_orden_id'
        );
        $stmt->execute([':salida_orden_id' => $ordenId]);

        return array_map(
            fn (array $row) => new SalidaLinea(
                (string) $row['lpn_id'],
                (string) $row['codigo'],
                ((int) $row['escaneado']) === 1,
                $row['escaneado_at'] !== null ? new DateTimeImmutable((string) $row['escaneado_at']) : null,
            ),
            $stmt->fetchAll(),
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, SalidaLinea> $lineas
     */
    private function hydrate(array $row, array $lineas): SalidaOrden
    {
        $orden = new SalidaOrden(
            new Uuid((string) $row['id']),
            $row['cliente_id'] !== null ? (string) $row['cliente_id'] : null,
            $row['aduanero_identificador'] !== null ? (string) $row['aduanero_identificador'] : null,
            EstadoSalidaOrden::from((string) $row['estado']),
            (string) $row['creado_por_usuario_id'],
            new DateTimeImmutable((string) $row['created_at']),
            $row['confirmed_at'] !== null ? new DateTimeImmutable((string) $row['confirmed_at']) : null,
            $lineas,
            $row['codigo'] !== null ? (string) $row['codigo'] : null,
            $row['secuencia'] !== null ? (int) $row['secuencia'] : null,
            isset($row['do_anio']) ? (int) $row['do_anio'] : null,
            isset($row['do_numero']) ? (int) $row['do_numero'] : null,
            DatosEmbarque::desdeArreglo([
                'numeroContenedor' => $row['numero_contenedor'] ?? null,
                'numeroSello' => $row['numero_sello'] ?? null,
                'navieraId' => $row['naviera_id'] ?? null,
                'navieraNombre' => $row['naviera_nombre'] ?? null,
                'nombreBarco' => $row['nombre_barco'] ?? null,
                'fechaCargue' => $row['fecha_cargue'] ?? null,
                'fechaSalidaEtd' => $row['fecha_salida_etd'] ?? null,
                'destinoFinal' => $row['destino_final'] ?? null,
            ]),
            isset($row['nota']) && $row['nota'] !== null ? (string) $row['nota'] : null,
        );
        $orden->asignarBodega((string) ($row['bodega_id'] ?? '00000000-0000-0000-0000-000000000001'));
        $orden->restaurarCierre($row['comentario_cierre'] ?? null, $row['confirmado_por_usuario_id'] ?? null);

        return $orden;
    }
}
