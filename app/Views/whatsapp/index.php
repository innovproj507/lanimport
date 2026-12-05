<?php
use App\Libraries\Csrf;
/** @var array<int, array<string, mixed>> $conversaciones */
/** @var bool $api */
/** @var array{tipo: string, texto: string}|null $aviso */
require_once __DIR__ . '/../partials/view_helpers.php';
$pageTitle = 'Mensajes de WhatsApp';
$pageSubtitle = 'Respuestas de los clientes al numero de avisos';
$vivoSegundos = 10;
require __DIR__ . '/../partials/header.php';
?>

<?php if (!$api): ?>
    <div class="bg-amber-500/10 text-amber-700 text-sm rounded-lg px-4 py-3 mb-4 border border-amber-500/30">
        El envio por la API de WhatsApp no esta activo (<code>WHATSAPP_ACTIVO</code>). Se pueden leer los mensajes, pero no responder desde aqui.
    </div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm p-6">
    <?= card_header('chat', 'Conversaciones', 'emerald') ?>
    <p class="text-xs text-zinc-500 mb-4">
        Cuando un cliente responde a un aviso, su mensaje aparece aqui. WhatsApp permite contestarle con texto libre durante las 24 horas siguientes a su ultimo mensaje.
    </p>

    <div id="whatsapp-lista" data-vivo-region="global" data-vivo-url="/whatsapp">
        <?php if ($conversaciones === []): ?>
            <p class="text-sm text-zinc-500">Todavia no hay mensajes de clientes.</p>
        <?php else: ?>
            <ul class="divide-y divide-slate-100">
                <?php foreach ($conversaciones as $c): $sinLeer = (int) $c['sin_leer']; ?>
                    <li>
                        <a href="/whatsapp/<?= htmlspecialchars($c['telefono']) ?>" class="flex items-center justify-between gap-3 py-3 px-2 -mx-2 rounded-lg hover:bg-slate-50">
                            <div class="min-w-0">
                                <p class="text-sm <?= $sinLeer > 0 ? 'font-bold' : 'font-medium' ?> text-black">
                                    <?= htmlspecialchars($c['cliente'] ?? $c['nombre_perfil'] ?? $c['legible']) ?>
                                    <span class="text-xs font-normal text-zinc-500 ml-1"><?= htmlspecialchars($c['legible']) ?></span>
                                    <?php if ($c['cliente'] === null): ?><?= badge('No es cliente registrado', 'amber') ?><?php endif; ?>
                                </p>
                                <p class="text-xs text-zinc-500 truncate max-w-xl">
                                    <?= $c['ultima_direccion'] === 'saliente' ? 'Usted: ' : '' ?><?= htmlspecialchars(mb_substr((string) $c['ultimo_texto'], 0, 120)) ?>
                                </p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="text-xs text-zinc-500"><?= htmlspecialchars((new DateTimeImmutable($c['ultima_fecha']))->format('d/m/Y H:i')) ?></span>
                                <?php if ($sinLeer > 0): ?>
                                    <span class="min-w-[22px] h-[22px] px-1.5 rounded-full bg-emerald-600 text-white text-xs font-bold flex items-center justify-center"><?= $sinLeer ?></span>
                                <?php endif; ?>
                            </div>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>
