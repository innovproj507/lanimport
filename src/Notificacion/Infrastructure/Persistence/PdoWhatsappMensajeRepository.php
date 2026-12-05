<?php

declare(strict_types=1);

namespace Courier\Notificacion\Infrastructure\Persistence;

use Courier\Notificacion\Domain\TelefonoWhatsapp;
use Courier\Notificacion\Domain\WhatsappMensajeRepositoryInterface;
use DateTimeImmutable;
use PDO;
use PDOException;
use Ramsey\Uuid\Uuid;

final class PdoWhatsappMensajeRepository implements WhatsappMensajeRepositoryInterface
{
    public function __construct(private readonly PDO $connection)
    {
    }

    public function guardarEntrante(string $telefono, ?string $nombrePerfil, string $tipo, ?string $texto, string $wamid, DateTimeImmutable $fecha): bool
    {
        $cliente = $this->clientePorTelefono($telefono);

        try {
            $stmt = $this->connection->prepare(
                "INSERT INTO whatsapp_mensajes (id, telefono, cliente_id, nombre_perfil, direccion, tipo, texto, wamid, created_at)
                 VALUES (:id, :telefono, :cliente, :perfil, 'entrante', :tipo, :texto, :wamid, :fecha)"
            );
            $stmt->execute([
                ':id' => Uuid::uuid4()->toString(),
                ':telefono' => $telefono,
                ':cliente' => $cliente['id'] ?? null,
                ':perfil' => $nombrePerfil !== null ? mb_substr($nombrePerfil, 0, 150) : null,
                ':tipo' => mb_substr($tipo, 0, 20),
                ':texto' => $texto,
                ':wamid' => $wamid !== '' ? $wamid : null,
                ':fecha' => $fecha->format('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') { // wamid repetido
                return false;
            }

            throw $e;
        }

        return true;
    }

    public function guardarSaliente(string $telefono, string $texto, ?string $wamid, ?string $usuarioId, ?string $error): void
    {
        $cliente = $this->clientePorTelefono($telefono);
        $stmt = $this->connection->prepare(
            "INSERT INTO whatsapp_mensajes (id, telefono, cliente_id, direccion, tipo, texto, wamid, estado_entrega, error_mensaje, usuario_id, created_at)
             VALUES (:id, :telefono, :cliente, 'saliente', 'text', :texto, :wamid, :estado, :error, :usuario, NOW())"
        );
        $stmt->execute([
            ':id' => Uuid::uuid4()->toString(),
            ':telefono' => $telefono,
            ':cliente' => $cliente['id'] ?? null,
            ':texto' => $texto,
            ':wamid' => $wamid,
            ':estado' => $error === null ? 'sent' : 'failed',
            ':error' => $error !== null ? mb_substr($error, 0, 250) : null,
            ':usuario' => $usuarioId,
        ]);
    }

    public function registrarEstadoEntrega(string $wamid, string $estado, ?string $error): bool
    {
        $orden = ['sent', 'delivered', 'read', 'failed'];

        if ($wamid === '' || !in_array($estado, $orden, true)) {
            return false;
        }

        $stmt = $this->connection->prepare(
            "UPDATE whatsapp_mensajes
                SET estado_entrega = :estado,
                    error_mensaje = IF(:fallo = 1, COALESCE(:error, error_mensaje), error_mensaje)
              WHERE wamid = :wamid AND direccion = 'saliente'
                AND (estado_entrega IS NULL
                     OR FIELD(:estado2, 'sent', 'delivered', 'read', 'failed') >= FIELD(estado_entrega, 'sent', 'delivered', 'read', 'failed'))"
        );
        $stmt->execute([
            ':estado' => $estado,
            ':estado2' => $estado,
            ':fallo' => $estado === 'failed' ? 1 : 0,
            ':error' => $error !== null ? mb_substr($error, 0, 250) : null,
            ':wamid' => $wamid,
        ]);

        return $stmt->rowCount() > 0 || $this->existeSaliente($wamid);
    }

    public function conversaciones(int $limite = 100): array
    {
        $filas = $this->connection->query(
            "SELECT m.telefono,
                    MAX(m.created_at) AS ultima_fecha,
                    SUM(m.direccion = 'entrante' AND m.leido_at IS NULL) AS sin_leer,
                    (SELECT m2.texto FROM whatsapp_mensajes m2 WHERE m2.telefono = m.telefono ORDER BY m2.created_at DESC, m2.id DESC LIMIT 1) AS ultimo_texto,
                    (SELECT m2.tipo FROM whatsapp_mensajes m2 WHERE m2.telefono = m.telefono ORDER BY m2.created_at DESC, m2.id DESC LIMIT 1) AS ultimo_tipo,
                    (SELECT m2.direccion FROM whatsapp_mensajes m2 WHERE m2.telefono = m.telefono ORDER BY m2.created_at DESC, m2.id DESC LIMIT 1) AS ultima_direccion,
                    (SELECT m2.nombre_perfil FROM whatsapp_mensajes m2 WHERE m2.telefono = m.telefono AND m2.nombre_perfil IS NOT NULL ORDER BY m2.created_at DESC LIMIT 1) AS nombre_perfil
               FROM whatsapp_mensajes m
              GROUP BY m.telefono
              ORDER BY ultima_fecha DESC
              LIMIT " . max(1, min(500, $limite))
        )->fetchAll(PDO::FETCH_ASSOC);

        $resultado = [];

        foreach ($filas as $fila) {
            $cliente = $this->clientePorTelefono((string) $fila['telefono']);
            $texto = $fila['ultimo_texto'] !== null && $fila['ultimo_texto'] !== ''
                ? (string) $fila['ultimo_texto']
                : '[' . $this->etiquetaTipo((string) $fila['ultimo_tipo']) . ']';

            $resultado[] = [
                'telefono' => (string) $fila['telefono'],
                'legible' => self::legible((string) $fila['telefono']),
                'cliente_id' => $cliente['id'] ?? null,
                'cliente' => $cliente['nombre'] ?? null,
                'nombre_perfil' => $fila['nombre_perfil'] !== null ? (string) $fila['nombre_perfil'] : null,
                'ultimo_texto' => $texto,
                'ultima_direccion' => (string) $fila['ultima_direccion'],
                'ultima_fecha' => (string) $fila['ultima_fecha'],
                'sin_leer' => (int) $fila['sin_leer'],
            ];
        }

        return $resultado;
    }

    public function mensajes(string $telefono, int $limite = 200): array
    {
        $stmt = $this->connection->prepare(
            "SELECT m.id, m.direccion, m.tipo, m.texto, m.estado_entrega, m.error_mensaje, m.created_at,
                    u.nombre AS usuario
               FROM whatsapp_mensajes m
               LEFT JOIN usuarios u ON u.id = m.usuario_id
              WHERE m.telefono = :telefono
              ORDER BY m.created_at DESC, m.id DESC
              LIMIT " . max(1, min(500, $limite))
        );
        $stmt->execute([':telefono' => $telefono]);

        $mensajes = [];

        foreach (array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC)) as $fila) {
            $texto = $fila['texto'] !== null && $fila['texto'] !== ''
                ? (string) $fila['texto']
                : '[' . $this->etiquetaTipo((string) $fila['tipo']) . ': el cliente envio algo que el sistema no muestra, ábralo en el telefono si hace falta]';

            $mensajes[] = [
                'id' => (string) $fila['id'],
                'direccion' => (string) $fila['direccion'],
                'tipo' => (string) $fila['tipo'],
                'texto' => $texto,
                'estado_entrega' => $fila['estado_entrega'] !== null ? (string) $fila['estado_entrega'] : null,
                'error' => $fila['error_mensaje'] !== null ? (string) $fila['error_mensaje'] : null,
                'usuario' => $fila['usuario'] !== null && trim((string) $fila['usuario']) !== '' ? (string) $fila['usuario'] : null,
                'fecha' => (string) $fila['created_at'],
            ];
        }

        return $mensajes;
    }

    public function marcarLeidos(string $telefono): void
    {
        $stmt = $this->connection->prepare(
            "UPDATE whatsapp_mensajes SET leido_at = NOW() WHERE telefono = :telefono AND direccion = 'entrante' AND leido_at IS NULL"
        );
        $stmt->execute([':telefono' => $telefono]);
    }

    public function conversacionesSinLeer(): int
    {
        return (int) $this->connection->query(
            "SELECT COUNT(DISTINCT telefono) FROM whatsapp_mensajes WHERE direccion = 'entrante' AND leido_at IS NULL"
        )->fetchColumn();
    }

    public function ultimoEntrante(string $telefono): ?DateTimeImmutable
    {
        $stmt = $this->connection->prepare(
            "SELECT MAX(created_at) FROM whatsapp_mensajes WHERE telefono = :telefono AND direccion = 'entrante'"
        );
        $stmt->execute([':telefono' => $telefono]);
        $fecha = $stmt->fetchColumn();

        return is_string($fecha) && $fecha !== '' ? new DateTimeImmutable($fecha) : null;
    }

    public function clientePorTelefono(string $telefono): ?array
    {
        $digitos = preg_replace('/\D+/', '', $telefono) ?? '';

        if (strlen($digitos) < 7) {
            return null;
        }

        // Los clientes guardan el telefono como lo escribieron (con o sin codigo de pais, con guiones...):
        // se preseleccionan por los ultimos 7 digitos y se confirma comparando el numero ya normalizado.
        $stmt = $this->connection->prepare(
            "SELECT id, nombre, apellido, empresa, telefono, pais FROM clientes
              WHERE telefono IS NOT NULL AND telefono <> ''
                AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(telefono, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '') LIKE :cola
              LIMIT 50"
        );
        $stmt->execute([':cola' => '%' . substr($digitos, -7)]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $normalizado = TelefonoWhatsapp::desde((string) $fila['telefono'], $fila['pais'] !== null ? (string) $fila['pais'] : null);

            if ($normalizado !== null && $normalizado->digitos() === $digitos) {
                $nombre = trim(((string) ($fila['nombre'] ?? '')) . ' ' . ((string) ($fila['apellido'] ?? '')));

                return ['id' => (string) $fila['id'], 'nombre' => $nombre !== '' ? $nombre : (string) ($fila['empresa'] ?? $digitos)];
            }
        }

        return null;
    }

    private function existeSaliente(string $wamid): bool
    {
        $stmt = $this->connection->prepare("SELECT 1 FROM whatsapp_mensajes WHERE wamid = :wamid AND direccion = 'saliente' LIMIT 1");
        $stmt->execute([':wamid' => $wamid]);

        return $stmt->fetchColumn() !== false;
    }

    private function etiquetaTipo(string $tipo): string
    {
        return match ($tipo) {
            'image' => 'Imagen',
            'audio' => 'Audio',
            'video' => 'Video',
            'document' => 'Documento',
            'location' => 'Ubicacion',
            'sticker' => 'Sticker',
            'contacts' => 'Contacto',
            'button', 'interactive' => 'Respuesta de boton',
            default => 'Mensaje',
        };
    }

    private static function legible(string $digitos): string
    {
        return TelefonoWhatsapp::desde('+' . $digitos)?->legible() ?? '+' . $digitos;
    }
}
