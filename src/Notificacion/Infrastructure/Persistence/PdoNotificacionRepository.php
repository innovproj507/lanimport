<?php

declare(strict_types=1);

namespace Courier\Notificacion\Infrastructure\Persistence;

use Courier\Notificacion\Domain\Notificacion;
use Courier\Notificacion\Domain\NotificacionRepositoryInterface;
use PDO;

final class PdoNotificacionRepository implements NotificacionRepositoryInterface
{
    public function __construct(private readonly PDO $connection)
    {
    }

    public function save(Notificacion $notificacion): void
    {
        $stmt = $this->connection->prepare(
            'INSERT INTO notificaciones (id, carga_id, destinatario_email, canal, asunto, cuerpo, estado_envio, error_mensaje, wamid, created_at)
             VALUES (:id, :carga_id, :email, :canal, :asunto, :cuerpo, :estado, :error, :wamid, :created_at)
             ON DUPLICATE KEY UPDATE estado_envio = VALUES(estado_envio), error_mensaje = VALUES(error_mensaje), wamid = VALUES(wamid)'
        );

        $stmt->execute([
            ':wamid' => $notificacion->wamid(),
            ':id' => $notificacion->id(),
            ':carga_id' => $notificacion->cargaId(),
            ':email' => $notificacion->destinatarioEmail(),
            ':canal' => $notificacion->canal(),
            ':asunto' => $notificacion->asunto(),
            ':cuerpo' => $notificacion->cuerpo(),
            ':estado' => $notificacion->estadoEnvio()->value,
            ':error' => $notificacion->errorMensaje(),
            ':created_at' => $notificacion->createdAt()->format('Y-m-d H:i:s'),
        ]);
    }

    public function registrarEstadoEntrega(string $wamid, string $estado, ?string $error = null): bool
    {
        $orden = ['sent', 'delivered', 'read', 'failed'];

        if ($wamid === '' || !in_array($estado, $orden, true)) {
            return false;
        }

        $fallo = $estado === 'failed';
        $stmt = $this->connection->prepare(
            "UPDATE notificaciones
                SET estado_entrega = :estado,
                    estado_envio = IF(:fallo = 1, 'fallido', estado_envio),
                    error_mensaje = IF(:fallo2 = 1, COALESCE(:error, error_mensaje), error_mensaje)
              WHERE wamid = :wamid
                AND (estado_entrega IS NULL
                     OR FIELD(:estado2, 'sent', 'delivered', 'read', 'failed') >= FIELD(estado_entrega, 'sent', 'delivered', 'read', 'failed'))"
        );
        $stmt->execute([
            ':estado' => $estado,
            ':estado2' => $estado,
            ':fallo' => $fallo ? 1 : 0,
            ':fallo2' => $fallo ? 1 : 0,
            ':error' => $error !== null ? mb_substr($error, 0, 250) : null,
            ':wamid' => $wamid,
        ]);

        // rowCount() cuenta solo filas cambiadas; para saber si existe el mensaje se consulta aparte.
        if ($stmt->rowCount() > 0) {
            return true;
        }

        $existe = $this->connection->prepare('SELECT 1 FROM notificaciones WHERE wamid = :wamid LIMIT 1');
        $existe->execute([':wamid' => $wamid]);

        return $existe->fetchColumn() !== false;
    }

    public function listarPorCarga(string $cargaId): array
    {
        $stmt = $this->connection->prepare(
            'SELECT destinatario_email, canal, asunto, estado_envio, error_mensaje, created_at
             FROM notificaciones WHERE carga_id = :carga_id ORDER BY created_at DESC'
        );
        $stmt->execute([':carga_id' => $cargaId]);

        return array_map(
            static fn (array $row) => [
                'destinatario' => (string) $row['destinatario_email'],
                'canal' => (string) $row['canal'],
                'asunto' => (string) $row['asunto'],
                'estado' => (string) $row['estado_envio'],
                'error' => $row['error_mensaje'] !== null ? (string) $row['error_mensaje'] : null,
                'fecha' => (string) $row['created_at'],
            ],
            $stmt->fetchAll(),
        );
    }
}
