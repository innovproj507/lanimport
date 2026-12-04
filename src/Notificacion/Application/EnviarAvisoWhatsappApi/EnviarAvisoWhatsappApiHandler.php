<?php

declare(strict_types=1);

namespace Courier\Notificacion\Application\EnviarAvisoWhatsappApi;

use Courier\Configuracion\Domain\ConfiguracionRepositoryInterface;
use Courier\Notificacion\Domain\Notificacion;
use Courier\Notificacion\Domain\NotificacionRepositoryInterface;
use Courier\Notificacion\Domain\TelefonoWhatsapp;
use Courier\Notificacion\Domain\WhatsappApiInterface;
use Courier\Shared\Infrastructure\Config;
use Throwable;

/**
 * Avisa al cliente por la API oficial de WhatsApp (plantilla aprobada) cuando su carga ingresa a
 * bodega o se despacha, y deja registro en `notificaciones` (canal whatsapp). Va junto al correo y
 * respeta los mismos interruptores de Configuracion > Notificaciones.
 *
 * Nunca lanza: un fallo de WhatsApp no debe frenar el registro de la carga ni la salida.
 */
final class EnviarAvisoWhatsappApiHandler
{
    public const INGRESO = 'ingreso';
    public const DESPACHO = 'despacho';

    public function __construct(
        private readonly WhatsappApiInterface $whatsapp,
        private readonly NotificacionRepositoryInterface $notificaciones,
        private readonly ConfiguracionRepositoryInterface $configuracion,
    ) {
    }

    /**
     * @param self::INGRESO|self::DESPACHO $tipo
     * @param bool $forzar envia aunque el aviso automatico este desactivado (boton manual en la carga)
     * @return Notificacion|null null si no aplica (API apagada, aviso desactivado o cliente sin telefono)
     */
    public function handle(
        string $tipo,
        string $cargaId,
        ?string $telefono,
        ?string $pais,
        string $clienteNombre,
        string $trackingNumero,
        bool $forzar = false,
    ): ?Notificacion {
        try {
            if (!$this->whatsapp->disponible() || trim((string) $telefono) === '') {
                return null;
            }

            $preferencias = $this->configuracion->preferenciasNotificacion();
            $activo = $tipo === self::DESPACHO ? $preferencias->notificarDespachoCarga : $preferencias->notificarIngresoCarga;

            if (!$forzar && !$activo) {
                return null;
            }

            $estado = $tipo === self::DESPACHO ? 'Salio de bodega y va en camino' : 'Ingreso a bodega';
            $asunto = ($tipo === self::DESPACHO ? 'Su carga fue despachada' : 'Su carga ingreso a bodega') . " - Tracking {$trackingNumero}";
            $cuerpo = "Hola {$clienteNombre}, le informamos que su carga {$trackingNumero} cambio de estado a: {$estado}.";
            $destino = TelefonoWhatsapp::desde($telefono, $pais);

            $notificacion = Notificacion::crear(
                $cargaId,
                $destino?->legible() ?? (string) $telefono,
                $asunto,
                $cuerpo,
                'whatsapp',
            );

            if ($destino === null) {
                $notificacion->marcarFallido("El telefono del cliente ({$telefono}) no tiene un formato valido para WhatsApp.");
            } else {
                $resultado = $this->whatsapp->enviarPlantilla(
                    $destino->digitos(),
                    (string) Config::get('WHATSAPP_PLANTILLA_CARGA', 'carga_estado'),
                    [$clienteNombre, $trackingNumero, $estado],
                );

                if ($resultado['ok']) {
                    $notificacion->marcarEnviado();

                    if ($resultado['wamid'] !== null) {
                        $notificacion->asignarWamid($resultado['wamid']);
                    }
                } else {
                    $notificacion->marcarFallido($resultado['error'] ?? 'Error desconocido al enviar por WhatsApp.');
                }
            }

            $this->notificaciones->save($notificacion);

            return $notificacion;
        } catch (Throwable $e) {
            error_log('[whatsapp] aviso ' . $tipo . ' de la carga ' . $cargaId . ': ' . $e->getMessage());

            return null;
        }
    }
}
