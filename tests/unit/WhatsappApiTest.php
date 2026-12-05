<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;
use Courier\Configuracion\Domain\ConfiguracionRepositoryInterface;
use Courier\Configuracion\Domain\PreferenciasNotificacion;
use Courier\Notificacion\Application\EnviarAvisoWhatsappApi\EnviarAvisoWhatsappApiHandler;
use Courier\Notificacion\Application\ProcesarWebhookWhatsapp\ProcesarWebhookWhatsappHandler;
use Courier\Notificacion\Domain\FirmaWebhookWhatsapp;
use Courier\Notificacion\Domain\Notificacion;
use Courier\Notificacion\Domain\NotificacionRepositoryInterface;
use Courier\Notificacion\Domain\WhatsappApiInterface;
use Courier\Notificacion\Domain\WhatsappMensajeRepositoryInterface;
use Courier\Notificacion\Application\ResponderWhatsapp\ResponderWhatsappHandler;
use Courier\Shared\Domain\Exception\ValidationException;

/**
 * @internal
 */
final class WhatsappApiTest extends CIUnitTestCase
{
    // --- Firma del webhook ---

    public function testFirmaValidaAceptaLaFirmaCorrecta(): void
    {
        $cuerpo = '{"entry":[]}';
        $firma = 'sha256=' . hash_hmac('sha256', $cuerpo, 'secreto');

        $this->assertTrue(FirmaWebhookWhatsapp::valida($cuerpo, $firma, 'secreto'));
    }

    public function testFirmaInvalidaSeRechaza(): void
    {
        $this->assertFalse(FirmaWebhookWhatsapp::valida('{"a":1}', 'sha256=' . str_repeat('0', 64), 'secreto'));
        $this->assertFalse(FirmaWebhookWhatsapp::valida('{"a":1}', '', 'secreto'));
    }

    public function testSinSecretoNuncaValida(): void
    {
        $cuerpo = '{"a":1}';

        $this->assertFalse(FirmaWebhookWhatsapp::valida($cuerpo, 'sha256=' . hash_hmac('sha256', $cuerpo, ''), ''));
    }

    // --- Aviso por la API ---

    private function handler(
        WhatsappApiInterface $api,
        NotificacionRepositoryInterface $repo,
        PreferenciasNotificacion $preferencias,
    ): EnviarAvisoWhatsappApiHandler {
        $config = $this->createMock(ConfiguracionRepositoryInterface::class);
        $config->method('preferenciasNotificacion')->willReturn($preferencias);

        return new EnviarAvisoWhatsappApiHandler($api, $repo, $config);
    }

    private function api(bool $disponible, array $resultado = ['ok' => true, 'wamid' => 'wamid.X', 'error' => null]): WhatsappApiInterface
    {
        $api = $this->createMock(WhatsappApiInterface::class);
        $api->method('disponible')->willReturn($disponible);
        $api->method('enviarPlantilla')->willReturn($resultado);

        return $api;
    }

    public function testEnviaLaPlantillaConElTelefonoNormalizadoYGuardaElWamid(): void
    {
        $api = $this->createMock(WhatsappApiInterface::class);
        $api->method('disponible')->willReturn(true);
        $api->expects($this->once())->method('enviarPlantilla')
            ->with('50761225813', 'carga_estado', ['Ana Perez', 'LAN-2026-000001', 'Ingreso a bodega'])
            ->willReturn(['ok' => true, 'wamid' => 'wamid.ABC', 'error' => null]);

        $guardada = null;
        $repo = $this->createMock(NotificacionRepositoryInterface::class);
        $repo->expects($this->once())->method('save')->willReturnCallback(function (Notificacion $n) use (&$guardada): void {
            $guardada = $n;
        });

        $resultado = $this->handler($api, $repo, PreferenciasNotificacion::porDefecto())
            ->handle(EnviarAvisoWhatsappApiHandler::INGRESO, 'carga-1', '6122-5813', null, 'Ana Perez', 'LAN-2026-000001');

        $this->assertSame($guardada, $resultado);
        $this->assertSame('whatsapp', $guardada->canal());
        $this->assertSame('enviado', $guardada->estadoEnvio()->value);
        $this->assertSame('wamid.ABC', $guardada->wamid());
    }

    public function testSiMetaRechazaQuedaFallidoConElMotivo(): void
    {
        $repo = $this->createMock(NotificacionRepositoryInterface::class);
        $repo->expects($this->once())->method('save');

        $n = $this->handler($this->api(true, ['ok' => false, 'wamid' => null, 'error' => 'Template not approved (codigo 132001)']), $repo, PreferenciasNotificacion::porDefecto())
            ->handle(EnviarAvisoWhatsappApiHandler::DESPACHO, 'carga-1', '+507 6122 5813', null, 'Ana', 'LAN-2026-000001');

        $this->assertSame('fallido', $n->estadoEnvio()->value);
        $this->assertStringContainsString('Template not approved', (string) $n->errorMensaje());
        $this->assertNull($n->wamid());
    }

    public function testNoHaceNadaConLaApiApagadaElAvisoDesactivadoOSinTelefono(): void
    {
        $repo = $this->createMock(NotificacionRepositoryInterface::class);
        $repo->expects($this->never())->method('save');

        $ingreso = EnviarAvisoWhatsappApiHandler::INGRESO;

        $this->assertNull($this->handler($this->api(false), $repo, PreferenciasNotificacion::porDefecto())->handle($ingreso, 'c', '61225813', null, 'Ana', 'T'));
        $this->assertNull($this->handler($this->api(true), $repo, new PreferenciasNotificacion(false, true, true))->handle($ingreso, 'c', '61225813', null, 'Ana', 'T'));
        $this->assertNull($this->handler($this->api(true), $repo, new PreferenciasNotificacion(true, false, true))->handle(EnviarAvisoWhatsappApiHandler::DESPACHO, 'c', '61225813', null, 'Ana', 'T'));
        $this->assertNull($this->handler($this->api(true), $repo, PreferenciasNotificacion::porDefecto())->handle($ingreso, 'c', '  ', null, 'Ana', 'T'));
    }

    public function testElBotonManualEnviaAunqueElAvisoAutomaticoEsteDesactivado(): void
    {
        $repo = $this->createMock(NotificacionRepositoryInterface::class);
        $repo->expects($this->once())->method('save');

        $n = $this->handler($this->api(true), $repo, new PreferenciasNotificacion(false, false, true))
            ->handle(EnviarAvisoWhatsappApiHandler::INGRESO, 'carga-1', '61225813', null, 'Ana', 'LAN-2026-000001', true);

        $this->assertSame('enviado', $n?->estadoEnvio()->value);
    }

    public function testTelefonoInvalidoQuedaRegistradoComoFallidoSinLlamarALaApi(): void
    {
        $api = $this->createMock(WhatsappApiInterface::class);
        $api->method('disponible')->willReturn(true);
        $api->expects($this->never())->method('enviarPlantilla');

        $repo = $this->createMock(NotificacionRepositoryInterface::class);
        $repo->expects($this->once())->method('save');

        $n = $this->handler($api, $repo, PreferenciasNotificacion::porDefecto())
            ->handle(EnviarAvisoWhatsappApiHandler::INGRESO, 'carga-1', '123', null, 'Ana', 'T');

        $this->assertSame('fallido', $n->estadoEnvio()->value);
    }

    public function testUnErrorInesperadoNuncaSePropaga(): void
    {
        $api = $this->createMock(WhatsappApiInterface::class);
        $api->method('disponible')->willThrowException(new RuntimeException('boom'));

        $repo = $this->createMock(NotificacionRepositoryInterface::class);

        $this->assertNull(
            $this->handler($api, $repo, PreferenciasNotificacion::porDefecto())
                ->handle(EnviarAvisoWhatsappApiHandler::INGRESO, 'c', '61225813', null, 'Ana', 'T'),
        );
    }

    // --- Webhook de estados ---

    public function testElWebhookRegistraCadaEstadoDeEntrega(): void
    {
        $llamadas = [];
        $repo = $this->createMock(NotificacionRepositoryInterface::class);
        $repo->method('registrarEstadoEntrega')->willReturnCallback(function (string $wamid, string $estado, ?string $error) use (&$llamadas): bool {
            $llamadas[] = [$wamid, $estado, $error];

            return $wamid !== 'desconocido';
        });

        $payload = ['entry' => [['changes' => [['value' => ['statuses' => [
            ['id' => 'wamid.1', 'status' => 'delivered'],
            ['id' => 'wamid.2', 'status' => 'failed', 'errors' => [['title' => 'Numero sin WhatsApp']]],
            ['id' => 'desconocido', 'status' => 'read'],
        ]]]]]]];

        $aplicados = (new ProcesarWebhookWhatsappHandler($repo))->handle($payload);

        $this->assertSame(2, $aplicados);
        $this->assertSame([
            ['wamid.1', 'delivered', null],
            ['wamid.2', 'failed', 'Numero sin WhatsApp'],
            ['desconocido', 'read', null],
        ], $llamadas);
    }

    public function testElWebhookIgnoraMensajesEntrantesYCuerposRaros(): void
    {
        $repo = $this->createMock(NotificacionRepositoryInterface::class);
        $repo->expects($this->never())->method('registrarEstadoEntrega');

        $handler = new ProcesarWebhookWhatsappHandler($repo);

        $this->assertSame(0, $handler->handle(['entry' => [['changes' => [['value' => ['messages' => [['from' => '507', 'text' => ['body' => 'hola']]]]]]]]]));
        $this->assertSame(0, $handler->handle([]));
        $this->assertSame(0, $handler->handle(['entry' => 'x']));
    }

    // --- Bandeja: mensajes de clientes ---

    public function testElWebhookGuardaLosMensajesDeLosClientes(): void
    {
        $guardados = [];
        $mensajes = $this->createMock(WhatsappMensajeRepositoryInterface::class);
        $mensajes->method('guardarEntrante')->willReturnCallback(function (string $tel, ?string $perfil, string $tipo, ?string $texto, string $wamid) use (&$guardados): bool {
            $guardados[] = [$tel, $perfil, $tipo, $texto, $wamid];

            return true;
        });

        $payload = ['entry' => [['changes' => [['value' => [
            'contacts' => [['wa_id' => '50766303262', 'profile' => ['name' => 'Ana']]],
            'messages' => [
                ['from' => '50766303262', 'id' => 'wamid.A', 'timestamp' => '1767600000', 'type' => 'text', 'text' => ['body' => 'Recibido, gracias']],
                ['from' => '50766303262', 'id' => 'wamid.B', 'timestamp' => '1767600010', 'type' => 'image', 'image' => ['caption' => 'foto']],
                ['from' => '50766303262', 'id' => 'wamid.C', 'timestamp' => '1767600020', 'type' => 'audio', 'audio' => ['id' => 'x']],
                ['from' => '', 'id' => 'wamid.D', 'type' => 'text', 'text' => ['body' => 'sin telefono']],
            ],
        ]]]]]];

        $handler = new ProcesarWebhookWhatsappHandler($this->createMock(NotificacionRepositoryInterface::class), $mensajes);
        $handler->handle($payload);

        $this->assertSame(3, $handler->entrantesGuardados);
        $this->assertSame(['50766303262', 'Ana', 'text', 'Recibido, gracias', 'wamid.A'], $guardados[0]);
        $this->assertSame('foto', $guardados[1][3]);
        $this->assertNull($guardados[2][3]);
    }

    public function testElEstadoDeUnaRespuestaDelEquipoSeRegistraEnLaBandeja(): void
    {
        $notificaciones = $this->createMock(NotificacionRepositoryInterface::class);
        $notificaciones->method('registrarEstadoEntrega')->willReturn(false);

        $mensajes = $this->createMock(WhatsappMensajeRepositoryInterface::class);
        $mensajes->expects($this->once())->method('registrarEstadoEntrega')->with('wamid.R', 'read', null)->willReturn(true);

        $aplicados = (new ProcesarWebhookWhatsappHandler($notificaciones, $mensajes))
            ->handle(['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.R', 'status' => 'read']]]]]]]]);

        $this->assertSame(1, $aplicados);
    }

    // --- Bandeja: responder ---

    private function responder(bool $api, ?DateTimeImmutable $ultimoEntrante, array $resultado = ['ok' => true, 'wamid' => 'wamid.OUT', 'error' => null], ?WhatsappMensajeRepositoryInterface &$repo = null, ?WhatsappApiInterface &$apiMock = null): ResponderWhatsappHandler
    {
        $apiMock = $this->createMock(WhatsappApiInterface::class);
        $apiMock->method('disponible')->willReturn($api);
        $apiMock->method('enviarTexto')->willReturn($resultado);

        $repo = $this->createMock(WhatsappMensajeRepositoryInterface::class);
        $repo->method('ultimoEntrante')->willReturn($ultimoEntrante);

        return new ResponderWhatsappHandler($apiMock, $repo);
    }

    public function testResponderDentroDeLas24HorasEnviaYGuardaLaRespuesta(): void
    {
        $ahora = new DateTimeImmutable('2026-12-05 12:00:00');
        $handler = $this->responder(true, $ahora->modify('-3 hours'), ['ok' => true, 'wamid' => 'wamid.OUT', 'error' => null], $repo, $api);
        $repo->expects($this->once())->method('guardarSaliente')->with('50766303262', 'Ya salio su carga', 'wamid.OUT', 'u-1', null);

        $handler->handle('50766303262', '  Ya salio su carga ', 'u-1', $ahora);
    }

    public function testResponderConLaVentanaVencidaSeRechazaSinLlamarALaApi(): void
    {
        $ahora = new DateTimeImmutable('2026-12-05 12:00:00');
        $handler = $this->responder(true, $ahora->modify('-25 hours'), ['ok' => true, 'wamid' => 'x', 'error' => null], $repo, $api);
        $api->expects($this->never())->method('enviarTexto');
        $repo->expects($this->never())->method('guardarSaliente');

        $this->expectException(ValidationException::class);
        $handler->handle('50766303262', 'hola', null, $ahora);
    }

    public function testResponderSinMensajeDelClienteOSinApiSeRechaza(): void
    {
        $ahora = new DateTimeImmutable('2026-12-05 12:00:00');

        foreach ([[true, null, 'hola'], [false, $ahora, 'hola'], [true, $ahora, '   ']] as [$api, $ultimo, $texto]) {
            try {
                $this->responder($api, $ultimo)->handle('50766303262', $texto, null, $ahora);
                $this->fail('Debio rechazarse');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSiMetaRechazaLaRespuestaSeGuardaConElErrorYSeAvisa(): void
    {
        $ahora = new DateTimeImmutable('2026-12-05 12:00:00');
        $handler = $this->responder(true, $ahora, ['ok' => false, 'wamid' => null, 'error' => 'Re-engagement message (codigo 131047)'], $repo, $api);
        $repo->expects($this->once())->method('guardarSaliente')->with('50766303262', 'hola', null, null, 'Re-engagement message (codigo 131047)');

        $this->expectException(ValidationException::class);
        $handler->handle('50766303262', 'hola', null, $ahora);
    }
}
