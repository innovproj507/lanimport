<?php

declare(strict_types=1);

namespace Courier\Shared\Infrastructure\Persistence;

use Courier\Shared\Infrastructure\Config;
use PDO;

final class ConnectionFactory
{
    private static ?PDO $instance = null;

    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $host = Config::get('DB_HOST', '127.0.0.1');
            $port = Config::get('DB_PORT', '3306');
            $database = Config::get('DB_DATABASE', 'courier_db');
            $username = Config::get('DB_USERNAME', 'root');
            $password = Config::get('DB_PASSWORD', '');

            $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

            self::$instance = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            // La sesion de MySQL usa la misma hora que PHP (NOW(), CURDATE() y lo que escribe PHP coinciden).
            self::$instance->exec("SET time_zone = '" . self::offsetZonaHoraria() . "'");
        }

        return self::$instance;
    }

    /** Offset actual de APP_TIMEZONE como '+HH:MM' (no depende de las tablas de zonas de MySQL). */
    public static function offsetZonaHoraria(): string
    {
        $zona = new \DateTimeZone(Config::get('APP_TIMEZONE', 'America/Panama'));

        return (new \DateTimeImmutable('now', $zona))->format('P');
    }
}
