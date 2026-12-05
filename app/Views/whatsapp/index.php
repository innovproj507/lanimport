<?php
/** @var array<int, array<string, mixed>> $conversaciones */
/** @var bool $api */
/** @var array{tipo: string, texto: string}|null $aviso */
require_once __DIR__ . '/../partials/view_helpers.php';
$pageTitle = 'WhatsApp';
$pageSubtitle = 'Mensajes de los clientes';
$vivoSegundos = 10;
require __DIR__ . '/../partials/header.php';

$hoy = new DateTimeImmutable('today');
$etiquetaHora = static function (string $fecha) use ($hoy): string {
    $d = new DateTimeImmutable($fecha);

    return match (true) {
        $d >= $hoy => $d->format('H:i'),
        $d >= $hoy->modify('-1 day') => 'Ayer',
        default => $d->format('d/m/y'),
    };
};
?>
<link rel="stylesheet" href="/assets/css/whatsapp.css?v=<?= filemtime(FCPATH . 'assets/css/whatsapp.css') ?>">

<?php if (!$api): ?>
    <div class="bg-amber-500/10 text-amber-700 text-sm rounded-lg px-4 py-3 mb-4 border border-amber-500/30">
        El envio por la API de WhatsApp no esta activo (<code>WHATSAPP_ACTIVO</code>). Se pueden leer los mensajes, pero no responder desde aqui.
    </div>
<?php endif; ?>

<div class="wa-app wa-pagina" style="max-width:48rem">
    <div class="wa-cabecera">
        <h3 style="flex:1">WhatsApp<small>Cuando un cliente responde a un aviso, su mensaje aparece aqui</small></h3>
    </div>
    <div id="whatsapp-lista" class="wa-lista" data-vivo-region="global" data-vivo-url="/whatsapp">
        <?php if ($conversaciones === []): ?>
            <div class="wa-vacio">Todavia no hay mensajes de clientes.</div>
        <?php else: ?>
            <?php foreach ($conversaciones as $c): $sinLeer = (int) $c['sin_leer']; $titulo = (string) ($c['cliente'] ?? $c['nombre_perfil'] ?? $c['legible']); ?>
                <a href="/whatsapp/<?= htmlspecialchars($c['telefono']) ?>" class="wa-conv<?= $sinLeer > 0 ? ' wa-nueva' : '' ?>">
                    <div class="wa-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', $titulo) ?: '#', 0, 1))) ?></div>
                    <div class="wa-info">
                        <div class="wa-fila">
                            <span class="wa-nombre"><?= htmlspecialchars($titulo) ?><?= $c['cliente'] === null ? ' · ' . htmlspecialchars($c['legible']) : '' ?></span>
                            <span class="wa-hora-lista"><?= htmlspecialchars($etiquetaHora((string) $c['ultima_fecha'])) ?></span>
                        </div>
                        <div class="wa-fila">
                            <span class="wa-previa"><?= $c['ultima_direccion'] === 'saliente' ? 'Tu: ' : '' ?><?= htmlspecialchars(mb_substr((string) $c['ultimo_texto'], 0, 90)) ?></span>
                            <?php if ($sinLeer > 0): ?><span class="wa-contador"><?= $sinLeer ?></span><?php endif; ?>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
