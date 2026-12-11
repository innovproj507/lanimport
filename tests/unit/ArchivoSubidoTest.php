<?php

declare(strict_types=1);

use Courier\Carga\Infrastructure\Storage\CargaDocumentoStorage;
use Courier\Shared\Domain\Exception\ValidationException;
use Courier\Shared\Infrastructure\Storage\ArchivoSubido;
use PHPUnit\Framework\TestCase;

final class ArchivoSubidoTest extends TestCase
{
    /** @var string[] */
    private array $temporales = [];

    protected function tearDown(): void
    {
        foreach ($this->temporales as $t) {
            if (is_file($t)) {
                @unlink($t);
            }
        }
    }

    private function temporal(string $contenido): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'sub');
        file_put_contents($ruta, $contenido);

        return $this->temporales[] = $ruta;
    }

    private function entrada(string $nombre, string $contenido, ?int $size = null): array
    {
        $ruta = $this->temporal($contenido);

        return ['name' => $nombre, 'tmp_name' => $ruta, 'error' => UPLOAD_ERR_OK, 'size' => $size ?? strlen($contenido)];
    }

    private const PNG = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\rIDATx\x9cc\xf8\xff\xff?\x00\x05\xfe\x02\xfe\xa7\x9a\xa0\xa0\x00\x00\x00\x00IEND\xaeB`\x82";

    public function testExtensionPermitidaConTipoRealCorrecto(): void
    {
        $ext = ArchivoSubido::validar($this->entrada('Foto.PNG', self::PNG), ['pdf', 'png'], 1024 * 1024);
        $this->assertSame('png', $ext);
    }

    public function testExtensionProhibidaPhp(): void
    {
        $this->expectException(ValidationException::class);
        ArchivoSubido::validar($this->entrada('shell.php', '<?php echo 1;'), ['pdf', 'php'], 1024);
    }

    public function testSoloCuentaLaUltimaExtension(): void
    {
        $this->expectException(ValidationException::class);
        ArchivoSubido::validar($this->entrada('x.pdf.php', "%PDF-1.4\n"), ['pdf'], 1024);
    }

    public function testTextoPhpRenombradoAPdfSeRechazaPorTipoReal(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('contenido');
        ArchivoSubido::validar($this->entrada('factura.pdf', '<?php echo "hola"; ?>'), ['pdf'], 1024);
    }

    public function testTamanoExcedido(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('pesa mas de');
        ArchivoSubido::validar($this->entrada('a.png', self::PNG, 10 * 1024 * 1024), ['png'], 1024 * 1024);
    }

    public function testGuardaConNombreGeneradoNoElDelUsuario(): void
    {
        $dir = sys_get_temp_dir() . '/sub_' . bin2hex(random_bytes(4));
        $mover = static fn (string $o, string $d): bool => rename($o, $d);
        $storage = new CargaDocumentoStorage($dir, $mover);

        $r = $storage->store($this->entrada('mi factura.png', self::PNG), ['png'], 1024 * 1024);

        $this->assertSame('mi factura.png', $r['nombre_archivo']);
        $this->assertMatchesRegularExpression('#^uploads/cargas/[0-9a-f]{32}\.png$#', $r['ruta_archivo']);
        $this->assertFileExists($dir . '/' . $r['ruta_archivo']);

        @unlink($dir . '/' . $r['ruta_archivo']);
        @rmdir($dir . '/uploads/cargas');
        @rmdir($dir . '/uploads');
        @rmdir($dir);
    }
}
