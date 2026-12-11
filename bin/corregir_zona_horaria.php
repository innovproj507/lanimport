<?php

declare(strict_types=1);

/**
 * Corrige fechas historicas escritas por SQL (NOW(), CURRENT_TIMESTAMP) cuando la sesion de MySQL
 * estaba en UTC y PHP en APP_TIMEZONE: les resta el offset de APP_TIMEZONE para dejarlas en hora local.
 *
 *   php bin/corregir_zona_horaria.php --hasta="YYYY-mm-dd HH:ii:ss" [--simular]   filas con fecha <  hasta
 *   php bin/corregir_zona_horaria.php --desde="YYYY-mm-dd HH:ii:ss" [--simular]   filas con fecha >= desde
 *
 * Se exige exactamente UNA de las dos opciones (instantes en UTC). --simular solo cuenta filas.
 *
 * Procedimiento de despliegue (evita la ventana de 5 h en que las filas nuevas, ya en hora local,
 * tienen valores menores que el instante del despliegue):
 *   1. T0 = ahora en UTC.
 *   2. Pasada 1, ANTES del deploy (el codigo viejo sigue escribiendo en UTC):  --hasta=T0
 *   3. Deploy del arreglo de zona horaria.
 *   4. Pasada 2, INMEDIATAMENTE despues:  --desde=T0
 *      Corrige solo lo que el codigo viejo escribio en UTC entre la pasada 1 y el deploy; las filas
 *      nuevas (hora local, menores que T0) no se tocan.
 * No es idempotente: cada pasada una sola vez. Una transaccion por tabla.
 * Solo columnas escritas exclusivamente por SQL; las mixtas (lpns.updated_at, whatsapp_mensajes.created_at,
 * navieras/bodegas/ubicaciones/... con filas semilla) y las tecnicas (sesiones, intentos de login, tokens) no se tocan.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Courier\Shared\Infrastructure\Config;
use Courier\Shared\Infrastructure\Persistence\ConnectionFactory;

$basePath = dirname(__DIR__);
Config::load($basePath);

$simular = in_array('--simular', $argv, true);
$opciones = [];

foreach ($argv as $arg) {
    foreach (['hasta', 'desde'] as $nombre) {
        if (str_starts_with($arg, "--{$nombre}=")) {
            $opciones[$nombre] = trim(substr($arg, strlen($nombre) + 3), "\"' ");
        }
    }
}

$uso = static function (): never {
    fwrite(STDERR, "Uso: php bin/corregir_zona_horaria.php (--hasta=\"YYYY-mm-dd HH:ii:ss\" | --desde=\"YYYY-mm-dd HH:ii:ss\") [--simular]\n");
    exit(1);
};

if (count($opciones) !== 1) {
    $uso();
}

$modo = (string) array_key_first($opciones);
$limite = $opciones[$modo];
$fecha = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $limite);

if ($fecha === false || $fecha->format('Y-m-d H:i:s') !== $limite) {
    $uso();
}

$operador = $modo === 'hasta' ? '<' : '>=';

date_default_timezone_set(Config::get('APP_TIMEZONE', 'America/Panama'));
$offset = ConnectionFactory::offsetZonaHoraria();   // p.ej. -05:00
$signo = $offset[0] === '-' ? -1 : 1;
$segundos = $signo * ((int) substr($offset, 1, 2) * 3600 + (int) substr($offset, 4, 2) * 60);

if ($segundos === 0) {
    echo "APP_TIMEZONE tiene offset 0: no hay nada que corregir.\n";
    exit(0);
}

$pdo = ConnectionFactory::getInstance();

// tabla => columnas escritas solo por SQL
$columnas = [
    'carga_movimientos' => ['created_at'],
    'cargas_eliminadas' => ['eliminada_at'],
    'configuracion' => ['updated_at'],
    'devolucion_proveedor_documentos' => ['created_at'],
    'etiquetas' => ['created_at'],
    'lpn_etiqueta_config' => ['updated_at'],
    'lpn_genealogia' => ['created_at'],
    'usuarios' => ['updated_at'],
    'whatsapp_mensajes' => ['leido_at'],
];

echo ($simular ? '[SIMULACION] ' : '') . "offset {$offset} ({$segundos} s), filas con fecha {$operador} {$limite}\n";

$existentes = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$total = 0;

foreach ($columnas as $tabla => $cols) {
    if (!in_array($tabla, $existentes, true)) {
        echo sprintf("%-34s (no existe)\n", $tabla);
        continue;
    }

    foreach ($cols as $col) {
        $cuenta = $pdo->prepare("SELECT COUNT(*) FROM `{$tabla}` WHERE `{$col}` IS NOT NULL AND `{$col}` {$operador} :limite");
        $cuenta->execute([':limite' => $limite]);
        $n = (int) $cuenta->fetchColumn();
        $total += $n;
        echo sprintf("%-34s %-14s %d filas\n", $tabla, $col, $n);
    }

    if ($simular) {
        continue;
    }

    $pdo->beginTransaction();

    try {
        foreach ($cols as $col) {
            // Nota: updated_at/otras columnas con ON UPDATE no existen aqui (se fija el valor explicitamente).
            $upd = $pdo->prepare(
                "UPDATE `{$tabla}` SET `{$col}` = DATE_ADD(`{$col}`, INTERVAL :seg SECOND)
                 WHERE `{$col}` IS NOT NULL AND `{$col}` {$operador} :limite"
            );
            $upd->execute([':seg' => $segundos, ':limite' => $limite]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "ERROR en {$tabla}: {$e->getMessage()} (revertida)\n");
        exit(1);
    }
}

echo ($simular ? '[SIMULACION] ' : '') . "total: {$total} valores " . ($simular ? 'a corregir' : 'corregidos') . "\n";
