<?php

declare(strict_types=1);

namespace Courier\Shared\Infrastructure\Storage;

use Courier\Shared\Domain\Exception\ValidationException;

/**
 * Validacion y guardado seguro de archivos subidos. Nunca confia en lo que manda el navegador
 * (`type`, nombre): la extension sale de una lista blanca y el tipo REAL se lee del contenido
 * con finfo. El archivo se guarda con un nombre generado por el sistema, no con el del usuario.
 */
final class ArchivoSubido
{
    /** Extension permitida => tipos MIME reales aceptados para ella. */
    public const MIME_POR_EXTENSION = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'txt' => ['text/plain'],
    ];

    /** Extensiones que jamas se aceptan, aunque alguien las agregue por error a una lista. */
    private const PROHIBIDAS = ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'html', 'htm', 'svg', 'js', 'exe', 'sh', 'bat', 'cmd'];

    /** Documentos de uso general. */
    public const EXTENSIONES_DOCUMENTO = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    /**
     * Valida el archivo y devuelve la extension (minuscula, la ultima) que debe llevar al guardarse.
     *
     * @param array{name?: string, tmp_name?: string, error?: int, size?: int} $archivo entrada de $_FILES
     * @param string[] $extensionesPermitidas
     * @throws ValidationException
     */
    public static function validar(array $archivo, array $extensionesPermitidas, int $maxBytes): string
    {
        $nombre = basename((string) ($archivo['name'] ?? ''));
        $error = (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error !== UPLOAD_ERR_OK) {
            $grande = in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            throw new ValidationException("No se pudo subir {$nombre}" . ($grande ? ': es muy grande.' : '.'));
        }

        $ruta = (string) ($archivo['tmp_name'] ?? '');
        if ($ruta === '' || !is_file($ruta)) {
            throw new ValidationException("No se pudo leer el archivo {$nombre}.");
        }

        $tamano = (int) ($archivo['size'] ?? filesize($ruta));
        if ($tamano <= 0) {
            throw new ValidationException("El archivo {$nombre} esta vacio.");
        }
        if ($tamano > $maxBytes || filesize($ruta) > $maxBytes) {
            $mb = rtrim(rtrim(number_format($maxBytes / 1048576, 1, '.', ''), '0'), '.');
            throw new ValidationException("El archivo {$nombre} pesa mas de {$mb} MB.");
        }

        $extension = mb_strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        $permitidas = array_values(array_diff(array_map('strtolower', $extensionesPermitidas), self::PROHIBIDAS));
        if ($extension === '' || !in_array($extension, $permitidas, true) || !isset(self::MIME_POR_EXTENSION[$extension])) {
            throw new ValidationException("{$nombre}: tipo de archivo no permitido. Use " . mb_strtoupper(implode(', ', $permitidas)) . '.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeReal = (string) @$finfo->file($ruta);
        if (!in_array($mimeReal, self::MIME_POR_EXTENSION[$extension], true)) {
            throw new ValidationException("{$nombre}: el contenido no corresponde a un archivo .{$extension} valido.");
        }

        return $extension;
    }

    /** Nombre generado por el sistema: aleatorio + extension ya validada. */
    public static function nombreGenerado(string $extension): string
    {
        return bin2hex(random_bytes(16)) . '.' . $extension;
    }

    /**
     * Mueve un archivo subido. $mover es inyectable para pruebas (move_uploaded_file solo funciona
     * con subidas HTTP reales).
     *
     * @param callable(string, string): bool|null $mover
     */
    public static function mover(string $origen, string $destino, ?callable $mover = null): bool
    {
        return ($mover ?? 'move_uploaded_file')($origen, $destino);
    }
}
