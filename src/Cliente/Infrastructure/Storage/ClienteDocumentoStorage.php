<?php

declare(strict_types=1);

namespace Courier\Cliente\Infrastructure\Storage;

use Courier\Shared\Infrastructure\Storage\ArchivoSubido;
use RuntimeException;

final class ClienteDocumentoStorage
{
    private const RELATIVE_DIR = 'uploads/clientes';
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const EXTENSIONES = ArchivoSubido::EXTENSIONES_DOCUMENTO;

    /** @param callable(string, string): bool|null $mover solo para pruebas */
    public function __construct(private readonly string $publicPath, private readonly mixed $mover = null)
    {
    }

    /**
     * Valida un archivo sin guardarlo. Lanza ValidationException.
     *
     * @param array{name: string, tmp_name: string, error: int, size: int} $uploadedFile
     */
    public function validar(array $uploadedFile): string
    {
        return ArchivoSubido::validar($uploadedFile, self::EXTENSIONES, self::MAX_BYTES);
    }

    /**
     * @param array{name: string, tmp_name: string, error: int, size: int} $uploadedFile
     * @return array{nombre_archivo: string, ruta_archivo: string, tipo: string}
     */
    public function store(string $clienteId, array $uploadedFile): array
    {
        $extension = $this->validar($uploadedFile);
        $dir = $this->publicPath . '/' . self::RELATIVE_DIR . '/' . $clienteId;

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("No se pudo crear el directorio de documentos: {$dir}");
        }

        $nombre = ArchivoSubido::nombreGenerado($extension);

        if (!ArchivoSubido::mover($uploadedFile['tmp_name'], $dir . '/' . $nombre, $this->mover)) {
            throw new RuntimeException('No se pudo guardar el documento.');
        }

        return [
            'nombre_archivo' => basename($uploadedFile['name']),
            'ruta_archivo' => self::RELATIVE_DIR . '/' . $clienteId . '/' . $nombre,
            'tipo' => ArchivoSubido::MIME_POR_EXTENSION[$extension][0],
        ];
    }

    /** Borra un archivo ya guardado (por ruta relativa), p. ej. si el registro fallo despues. */
    public function eliminar(string $rutaRelativa): void
    {
        $ruta = $this->publicPath . '/' . $rutaRelativa;
        if (str_starts_with($rutaRelativa, self::RELATIVE_DIR . '/') && is_file($ruta)) {
            @unlink($ruta);
        }
    }
}
