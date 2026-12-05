<?php
use App\Libraries\Csrf;
/** @var string $telefono */
/** @var string $legible */
/** @var array{id: string, nombre: string}|null $cliente */
/** @var array<int, array<string, mixed>> $mensajes */
/** @var bool $ventanaAbierta */
/** @var array{tipo: string, texto: string}|null $aviso */
require_once __DIR__ . '/../partials/view_helpers.php';
$pageTitle = 'WhatsApp';
$pageSubtitle = $cliente['nombre'] ?? $legible;
$backHref = '/whatsapp';
$vivoSegundos = 8;
$headerActions = $cliente !== null ? header_button('/tracking?cliente=' . $cliente['id'], 'search', 'Ver sus cargas', 'blue') : '';
require __DIR__ . '/../partials/header.php';

$titulo = $cliente['nombre'] ?? $legible;
$hoy = new DateTimeImmutable('today');
$etiquetaDia = static function (DateTimeImmutable $d) use ($hoy): string {
    return match (true) {
        $d >= $hoy => 'Hoy',
        $d >= $hoy->modify('-1 day') => 'Ayer',
        default => $d->format('d/m/Y'),
    };
};
$tic = static function (array $m): string {
    return match ($m['estado_entrega']) {
        'failed' => '<span class="wa-tic fallido">!</span>',
        'read' => '<span class="wa-tic leido">✓✓</span>',
        'delivered' => '<span class="wa-tic">✓✓</span>',
        default => '<span class="wa-tic">✓</span>',
    };
};
?>
<link rel="stylesheet" href="/assets/css/whatsapp.css?v=<?= filemtime(FCPATH . 'assets/css/whatsapp.css') ?>">

<div class="wa-app wa-pagina" style="max-width:48rem">
    <div class="wa-cabecera">
        <a href="/whatsapp" title="Volver">←</a>
        <div class="wa-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', $titulo) ?: '#', 0, 1))) ?></div>
        <h3 style="flex:1;min-width:0"><?= htmlspecialchars($titulo) ?><small><?= htmlspecialchars($legible) ?><?= $cliente === null ? ' · no esta registrado como cliente' : '' ?></small></h3>
    </div>

    <?php if (!empty($aviso) && $aviso['tipo'] === 'error'): ?>
        <div class="wa-aviso-error"><?= htmlspecialchars($aviso['texto']) ?></div>
    <?php endif; ?>

    <div id="whatsapp-chat" class="wa-chat" data-vivo-region="global">
        <?php $diaPrevio = ''; $dirPrevia = ''; foreach ($mensajes as $m):
            $f = new DateTimeImmutable($m['fecha']);
            $dia = $f->format('Y-m-d');
            if ($dia !== $diaPrevio): $diaPrevio = $dia; $dirPrevia = ''; ?>
                <div class="wa-dia"><?= htmlspecialchars($etiquetaDia($f)) ?></div>
            <?php endif; $saliente = $m['direccion'] === 'saliente'; ?>
            <div class="wa-msg <?= $m['direccion'] ?><?= $m['direccion'] !== $dirPrevia ? ' wa-cola' : '' ?>">
                <?php $dirPrevia = $m['direccion']; ?>
                <?php if ($saliente && $m['usuario']): ?><span class="wa-autor"><?= htmlspecialchars($m['usuario']) ?></span><?php endif; ?>
                <span class="wa-texto"><?= htmlspecialchars((string) $m['texto']) ?></span>
                <span class="wa-pie"><?= $f->format('H:i') ?><?= $saliente ? $tic($m) : '' ?></span>
                <?php if ($saliente && $m['error']): ?><span class="wa-error"><?= htmlspecialchars($m['error']) ?></span><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($ventanaAbierta): ?>
        <form method="post" action="/whatsapp/<?= htmlspecialchars($telefono) ?>/responder" class="wa-barra">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
            <textarea name="texto" rows="1" required maxlength="4000" placeholder="Escribe un mensaje" id="wa-texto"></textarea>
            <button type="submit" title="Enviar"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><path d="M2 21 23 12 2 3v7l15 2-15 2z"/></svg></button>
        </form>
    <?php else: ?>
        <div class="wa-aviso-ventana">Pasaron mas de 24 horas desde el ultimo mensaje del cliente: WhatsApp solo permite plantillas. Podra responderle aqui cuando vuelva a escribir.</div>
    <?php endif; ?>
</div>

<script>
    (function () {
        var c = document.getElementById('whatsapp-chat');
        if (c) { c.scrollTop = c.scrollHeight; }
        var t = document.getElementById('wa-texto');
        if (t) {
            // Enter envia, Shift+Enter hace salto de linea.
            t.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); t.form.submit(); } });
            document.addEventListener('vivo:actualizado', function () { var z = document.getElementById('whatsapp-chat'); if (z) { z.scrollTop = z.scrollHeight; } });
        }
    })();
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
