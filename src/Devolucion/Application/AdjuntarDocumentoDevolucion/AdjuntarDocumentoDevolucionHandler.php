<?php

declare(strict_types=1);

namespace Courier\Devolucion\Application\AdjuntarDocumentoDevolucion;

use Courier\Carga\Infrastructure\Storage\CargaDocumentoStorage;
use Courier\Devolucion\Domain\OrdenDevolucionRepositoryInterface;
use Courier\Shared\Domain\Exception\NotFoundException;
use Courier\Shared\Domain\Exception\ValidationException;
use Courier\Shared\Infrastructure\Storage\ArchivoSubido;

/**
 * Adjunta documentos a una orden de devolucion (factura, nota de credito, guia, fotos...), abierta
 * o ya despachada. Solo tipos de documento conocidos, para que nada ejecutable quede en public/uploads.
 */
final class AdjuntarDocumentoDevolucionHandler
{
    public const EXTENSIONES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];
    public const MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly OrdenDevolucionRepositoryInterface $ordenes,
        private readonly CargaDocumentoStorage $storage,
    ) {
    }

    /**
     * Valida todos antes de guardar ninguno.
     *
     * @param array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}> $archivos
     */
    public static function validar(array $archivos): void
    {
        foreach ($archivos as $archivo) {
            ArchivoSubido::validar($archivo, self::EXTENSIONES, self::MAX_BYTES);
        }
    }

    /**
     * @param array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}> $archivos
     * @return int documentos guardados
     */
    public function handle(string $ordenId, array $archivos, ?string $usuarioId): int
    {
        if ($this->ordenes->findById($ordenId) === null) {
            throw new NotFoundException('Orden de devolucion no encontrada.');
        }

        if ($archivos === []) {
            throw new ValidationException('Elija al menos un documento.');
        }

        self::validar($archivos);

        foreach ($archivos as $archivo) {
            $guardado = $this->storage->store($archivo, self::EXTENSIONES, self::MAX_BYTES);
            $this->ordenes->agregarDocumento($ordenId, $guardado['nombre_archivo'], $guardado['ruta_archivo'], $usuarioId);
        }

        return count($archivos);
    }
}
