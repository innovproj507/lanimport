<?php
use App\Libraries\Csrf;
/** @var string $telefono */
/** @var string $legible */
/** @var array{id: string, nombre: string}|null $cliente */
/** @var array<int, array<string, mixed>> $mensajes */
/** @var bool $ventanaAbierta */
/** @var array{tipo: string, texto: string}|null $aviso */
require_once __DIR__ . '/../partials/view_helpers.php';
$pageTitle = $cliente['nombre'] ?? $legible;
$pageSubtitle = $legible . ($cliente !== null ? ' · cliente registrado' : ' · no esta registrado como cliente');
$backHref = '/whatsapp';
$vivoSegundos = 8;
$headerActions = $cliente !== null ? header_button('/tracking?cliente=' . $cliente['id'], 'search', 'Ver sus cargas', 'blue') : '';
require __DIR__ . '/../partials/header.php';

$estadosEntrega = ['sent' => 'Enviado', 'delivered' => 'Entregado', 'read' => 'Leido', 'failed' => 'Fallido'];
?>

<?php if (!empty($aviso)): ?>
    <div class="<?= $aviso['tipo'] === 'ok' ? 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' : 'bg-red-500/10 text-red-600 border-red-500/30' ?> text-sm rounded-lg px-4 py-3 mb-4 border">
        <?= htmlspecialchars($aviso['texto']) ?>
    </div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm p-6">
    <div id="whatsapp-chat" data-vivo-region="global" class="space-y-2 max-h-[60vh] overflow-y-auto">
        <?php foreach ($mensajes as $m): $mio = $m['direccion'] === 'saliente'; ?>
            <div class="flex <?= $mio ? 'justify-end' : 'justify-start' ?>">
                <div class="max-w-[80%] rounded-lg px-3 py-2 text-sm <?= $mio ? 'bg-emerald-100' : 'bg-slate-100' ?>">
                    <p class="whitespace-pre-wrap break-words text-black"><?= htmlspecialchars((string) $m['texto']) ?></p>
                    <p class="text-[11px] text-zinc-500 mt-1 text-right">
                        <?php if ($mio && $m['usuario']): ?><?= htmlspecialchars($m['usuario']) ?> · <?php endif; ?>
                        <?= htmlspecialchars((new DateTimeImmutable($m['fecha']))->format('d/m/Y H:i')) ?>
                        <?php if ($mio && $m['estado_entrega']): ?> · <?= htmlspecialchars($estadosEntrega[$m['estado_entrega']] ?? $m['estado_entrega']) ?><?php endif; ?>
                    </p>
                    <?php if ($mio && $m['error']): ?><p class="text-[11px] text-red-600 mt-1"><?= htmlspecialchars($m['error']) ?></p><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($ventanaAbierta): ?>
        <form method="post" action="/whatsapp/<?= htmlspecialchars($telefono) ?>/responder" class="mt-4 flex items-end gap-2">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
            <textarea name="texto" rows="2" required maxlength="4000" placeholder="Escriba su respuesta..."
                      class="flex-1 rounded-lg border border-zinc-300 bg-white text-black placeholder-zinc-500 px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-400 focus:outline-none"></textarea>
            <button type="submit" class="inline-flex items-center gap-2 bg-emerald-600 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-emerald-500 transition">
                <?= icon_small('chat') ?><span>Enviar</span>
            </button>
        </form>
    <?php else: ?>
        <p class="mt-4 text-xs text-zinc-500">
            Pasaron mas de 24 horas desde el ultimo mensaje del cliente: WhatsApp solo permite plantillas. Podra responderle aqui cuando vuelva a escribir.
        </p>
    <?php endif; ?>
</div>

<script>
    // Abre la conversacion mostrando lo mas reciente.
    (function () { var c = document.getElementById('whatsapp-chat'); if (c) { c.scrollTop = c.scrollHeight; } })();
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
