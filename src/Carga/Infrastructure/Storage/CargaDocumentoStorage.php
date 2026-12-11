<?php

declare(strict_types=1);

namespace Courier\Carga\Infrastructure\Storage;

use Courier\Shared\Infrastructure\Storage\ArchivoSubido;
use RuntimeException;

final class CargaDocumentoStorage
{
    private const RELATIVE_DIR = 'uploads/cargas';

    /** @param callable(string, string): bool|null $mover solo para pruebas */
    public function __construct(private readonly string $publicPath, private readonly mixed $mover = null)
    {
    }

    /**
     * Valida y guarda con nombre generado. El nombre original solo se devuelve como dato.
     *
     * @param array{name: string, tmp_name: string, error: int, size: int} $uploadedFile
     * @param string[] $extensiones lista blanca de extensiones
     * @return array{nombre_archivo: string, ruta_archivo: string}
     */
    public function store(array $uploadedFile, array $extensiones = ArchivoSubido::EXTENSIONES_DOCUMENTO, int $maxBytes = 5 * 1024 * 1024): array
    {
        $extension = ArchivoSubido::validar($uploadedFile, $extensiones, $maxBytes);
        $dir = $this->publicPath . '/' . self::RELATIVE_DIR;

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("No se pudo crear el directorio de documentos: {$dir}");
        }

        $nombre = ArchivoSubido::nombreGenerado($extension);

        if (!ArchivoSubido::mover($uploadedFile['tmp_name'], $dir . '/' . $nombre, $this->mover)) {
            throw new RuntimeException('No se pudo guardar el documento.');
        }

        return [
            'nombre_archivo' => basename($uploadedFile['name']),
            'ruta_archivo' => self::RELATIVE_DIR . '/' . $nombre,
        ];
    }
}
