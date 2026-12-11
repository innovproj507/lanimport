<?php
use App\Libraries\Csrf;
/** @var \Courier\Carga\Domain\Carga $carga */
/** @var array<int, \Courier\Lpn\Domain\Lpn> $lpns */
/** @var array<int, \Courier\Lpn\Domain\Ubicacion> $ubicaciones */
/** @var int $imagenesFaltan etiquetas cuya imagen aun no se dibuja (cargas grandes: se terminan aqui por tandas) */
$imagenesFaltan ??= 0;
/** @var array<int, array{fecha: string, detalle: ?string, usuario: ?string}> $sinEscaneo recepciones sin escaneo anteriores */
$sinEscaneo ??= [];
$aviso ??= null;
$puedeRecibirSinEscaneo ??= false;
$pendientesRecibir = count(array_filter($lpns, static fn ($l) => $l->estado()->value === 'receiving'));
$pageTitle = 'Recepcion de LPNs';
$pageSubtitle = 'Tracking: ' . (string) $carga->trackingNumero();
$backHref = '/cargas/' . $carga->id();
$mapaUbicaciones = [];
foreach ($ubicaciones as $ubicacion) {
    $mapaUbicaciones[$ubicacion->id()] = $ubicacion->codigo();
}
require __DIR__ . '/../partials/header.php';

$estadoColores = [
    'receiving' => 'amber',
    'available' => 'emerald',
    'in_repack' => 'indigo',
    'reserved' => 'blue',
    'quarantine' => 'red',
    'consumed' => 'slate',
    'returned' => 'emerald',
    'in_return' => 'orange',
];
?>

<?php if ($imagenesFaltan > 0): ?>
<div id="lpn-imagenes-progreso" class="bg-amber-50 border border-amber-300 rounded-xl p-4 mb-6"
     data-url="/cargas/<?= htmlspecialchars($carga->id()) ?>/lpns/imagenes" data-total="<?= count($lpns) ?>" data-faltan="<?= $imagenesFaltan ?>">
    <p class="text-sm font-medium text-amber-900">
        Preparando las etiquetas: <span id="lpn-imagenes-listas"><?= count($lpns) - $imagenesFaltan ?></span> de <?= count($lpns) ?> listas.
        No cierre esta pantalla; al terminar se actualiza sola y ya se pueden imprimir.
    </p>
    <div class="mt-2 h-2 rounded-full bg-amber-100 overflow-hidden">
        <div id="lpn-imagenes-barra" class="h-full bg-amber-500 transition-all" style="width: <?= (int) round((count($lpns) - $imagenesFaltan) * 100 / max(1, count($lpns))) ?>%"></div>
    </div>
    <p id="lpn-imagenes-error" class="hidden mt-2 text-sm text-red-700"></p>
</div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm p-6 mb-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <?= card_header('search', 'Escaneo de recepcion', 'amber') ?>
        <?php if (puede_imprimir()): ?>
        <a href="/impresoras" id="estado-agente" class="hidden self-center text-xs font-medium rounded-full px-3 py-1"></a>
        <?php if ($imagenesFaltan > 0): ?>
            <span title="Espere a que termine de preparar las etiquetas"
                  class="inline-flex items-center gap-2 bg-slate-100 border border-zinc-200 text-zinc-400 rounded-lg px-4 py-2 text-sm font-medium cursor-not-allowed">
                <?= icon_small('printer') ?><span>Imprimir todas las etiquetas (preparando...)</span>
            </span>
        <?php else: ?>
            <a href="?print=1" target="_blank" class="inline-flex items-center gap-2 bg-white border border-zinc-300 text-zinc-700 rounded-lg px-4 py-2 text-sm font-medium hover:bg-slate-100 transition">
                <?= icon_small('printer') ?><span>Imprimir todas las etiquetas (<?= count($lpns) ?>)</span>
            </a>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <div class="flex items-end gap-4 flex-wrap">
        <div>
            <label class="block text-sm font-medium text-zinc-700 mb-1">Escanear codigo de LPN</label>
            <input type="text" id="lpn-scan-input" autocomplete="off" autofocus autocapitalize="characters"
                   data-url="/cargas/<?= htmlspecialchars($carga->id()) ?>/recepcion/confirmar"
                   placeholder="Escanea o escribe el codigo y presiona Enter"
                   class="w-80 rounded-lg border border-zinc-300 bg-white text-black px-3 py-2 focus:ring-2 focus:ring-amber-400 focus:outline-none">
        </div>
        <div>
            <label class="block text-sm font-medium text-zinc-700 mb-1">Ubicacion (opcional)</label>
            <select id="lpn-ubicacion-select" class="rounded-lg border border-zinc-300 bg-white text-black px-3 py-2 focus:ring-2 focus:ring-amber-400 focus:outline-none">
                <option value="">Sin ubicacion (bodega general)</option>
                <?php foreach ($ubicaciones as $ubicacion): ?>
                    <option value="<?= htmlspecialchars($ubicacion->id()) ?>"><?= htmlspecialchars($ubicacion->codigo()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <p class="text-sm text-zinc-700 pb-2">
            Recibidos: <span id="lpn-recibidos-carga" class="font-semibold"><?= count(array_filter($lpns, static fn ($l) => $l->estado()->value !== 'receiving')) ?></span> de <?= count($lpns) ?>
        </p>
    </div>
    <?php if ($aviso !== null): ?>
        <p class="mt-4 rounded-lg px-4 py-3 text-sm font-medium <?= $aviso['tipo'] === 'ok' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200' ?>">
            <?= htmlspecialchars($aviso['texto']) ?>
        </p>
    <?php endif; ?>

    <?php foreach ($sinEscaneo as $m): ?>
        <div class="mt-4 rounded-lg px-4 py-3 text-sm bg-sky-50 border border-sky-200 text-sky-900">
            <span class="font-semibold">Recibida sin escanear</span>
            · <?= htmlspecialchars(date('d/m/Y H:i', strtotime($m['fecha']))) ?>
            <?= !empty($m['usuario']) ? '· ' . htmlspecialchars((string) $m['usuario']) : '' ?>
            <div class="mt-1"><?= htmlspecialchars((string) $m['detalle']) ?></div>
        </div>
    <?php endforeach; ?>

    <?php if ($puedeRecibirSinEscaneo && $pendientesRecibir > 0): ?>
        <details class="mt-4 rounded-lg border border-zinc-200 bg-slate-50">
            <summary class="cursor-pointer select-none px-4 py-2 text-sm font-medium text-zinc-700">
                Recibir sin escanear (<?= $pendientesRecibir ?> bulto<?= $pendientesRecibir === 1 ? '' : 's' ?> pendiente<?= $pendientesRecibir === 1 ? '' : 's' ?>)
            </summary>
            <form method="post" action="/cargas/<?= htmlspecialchars($carga->id()) ?>/recepcion/sin-escaneo" class="px-4 pb-4 pt-2"
                  onsubmit="return confirm('Se marcaran <?= $pendientesRecibir ?> bulto(s) como recibidos (Disponible) sin escanearlos. ¿Continuar?');">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
                <p class="text-sm text-zinc-600 mb-2">
                    Todos los bultos pendientes pasan a <strong>Disponible</strong> (sin ubicacion) como si se hubieran escaneado.
                    Use esto solo cuando la carga no se pistolea, por ejemplo si llega para reempaque.
                </p>
                <label class="block text-sm font-medium text-zinc-700 mb-1">Motivo por el que no se escaneo (obligatorio)</label>
                <textarea name="motivo" required minlength="5" maxlength="500" rows="2"
                          placeholder="Ej.: llega para reempaque, se escanean las cajas nuevas"
                          class="w-full rounded-lg border border-zinc-300 bg-white text-black px-3 py-2 focus:ring-2 focus:ring-amber-400 focus:outline-none"></textarea>
                <div class="flex justify-end mt-2">
                    <button type="submit" class="inline-flex items-center gap-2 bg-amber-500 text-white rounded-lg px-4 py-2 text-sm font-medium hover:bg-amber-600 transition">
                        Recibir <?= $pendientesRecibir ?> bulto<?= $pendientesRecibir === 1 ? '' : 's' ?> sin escanear
                    </button>
                </div>
            </form>
        </details>
    <?php endif; ?>

    <p id="lpn-scan-mensaje" class="hidden mt-4 rounded-lg px-4 py-3 text-base font-medium"></p>
    <ul id="lpn-scan-historial" class="mt-3 space-y-1 text-sm text-zinc-600"></ul>
    <input type="hidden" id="lpn-csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
</div>

<div class="bg-white rounded-xl shadow-sm p-6">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-xs text-zinc-500 uppercase border-b border-slate-200">
                <th class="py-2 pr-4">Codigo</th>
                <th class="py-2 pr-4">Estado</th>
                <th class="py-2 pr-4">Ubicacion</th>
                <th class="py-2">Etiqueta</th>
                <th class="py-2"></th>
            </tr>
        </thead>
        <tbody id="lpn-tbody">
            <?php foreach ($lpns as $lpn): ?>
                <tr class="border-b border-slate-200" data-codigo="<?= htmlspecialchars((string) $lpn->codigo()) ?>">
                    <td class="py-2 pr-4 font-mono font-medium text-black"><?= htmlspecialchars((string) $lpn->codigo()) ?></td>
                    <td class="py-2 pr-4 lpn-estado-cell"><?= badge($lpn->estado()->label(), $estadoColores[$lpn->estado()->value] ?? 'slate') ?></td>
                    <td class="py-2 pr-4 lpn-ubicacion-cell text-zinc-700">
                        <?= htmlspecialchars($lpn->ubicacionId() !== null ? ($mapaUbicaciones[$lpn->ubicacionId()] ?? '—') : '—') ?>
                    </td>
                    <td class="py-2">
                        <button type="button" class="lpn-ver-etiqueta-btn inline-block bg-white rounded p-1 border border-transparent hover:border-amber-400 transition"
                                data-etiqueta="<?= htmlspecialchars(url_archivo_publico('uploads/lpns/' . $lpn->codigo() . '.png')) ?>"
                                data-codigo="<?= htmlspecialchars((string) $lpn->codigo()) ?>" title="Ver etiqueta completa">
                            <img src="<?= htmlspecialchars(url_archivo_publico('uploads/lpns/' . $lpn->codigo() . '.png')) ?>" alt="Etiqueta LPN" class="h-10">
                        </button>
                    </td>
                    <td class="py-2 text-right">
                        <?php if (puede_imprimir()): ?>
                        <button type="button" class="lpn-imprimir-btn inline-flex items-center justify-center w-8 h-8 rounded-lg bg-white border border-zinc-300 text-zinc-700 hover:bg-slate-100 transition"
                                data-etiqueta="<?= htmlspecialchars(url_archivo_publico('uploads/lpns/' . $lpn->codigo() . '.png')) ?>" title="Imprimir etiqueta">
                            <?= icon_small('printer') ?>
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div id="etiqueta-modal" class="hidden fixed inset-0 bg-black/70 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-lg max-w-sm w-full p-4 relative">
        <button type="button" id="etiqueta-modal-cerrar" title="Cerrar"
                class="absolute top-2 right-2 w-8 h-8 rounded-lg flex items-center justify-center text-zinc-500 hover:bg-slate-100 hover:text-black transition">
            <?= icon_small('x') ?>
        </button>
        <p id="etiqueta-modal-codigo" class="text-sm font-mono font-medium text-black mb-2 pr-8"></p>
        <img id="etiqueta-modal-img" src="" alt="Etiqueta LPN" class="w-full rounded-lg border border-zinc-200">
        <?php if (puede_imprimir()): ?>
        <div class="flex justify-end mt-3">
            <button type="button" id="etiqueta-modal-imprimir"
                    class="inline-flex items-center gap-2 bg-white border border-zinc-300 text-zinc-700 rounded-lg px-4 py-2 text-sm font-medium hover:bg-slate-100 transition">
                <?= icon_small('printer') ?><span>Imprimir</span>
            </button>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="/assets/js/local-print.js?v=<?= @filemtime(FCPATH . 'assets/js/local-print.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var tbody = document.getElementById('lpn-tbody');

    // Carga grande: se piden tandas de imagenes hasta que no falte ninguna y se recarga la pagina.
    var progreso = document.getElementById('lpn-imagenes-progreso');
    if (progreso) {
        var total = parseInt(progreso.getAttribute('data-total'), 10);
        var errores = 0;
        var tanda = function () {
            var datos = new FormData();
            datos.append('_csrf', document.getElementById('lpn-csrf').value);
            fetch(progreso.getAttribute('data-url'), { method: 'POST', body: datos, headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (!json.success) {
                        throw new Error(json.message || 'No se pudieron preparar las etiquetas.');
                    }
                    errores = 0;
                    document.getElementById('lpn-imagenes-listas').textContent = total - json.faltan;
                    document.getElementById('lpn-imagenes-barra').style.width = Math.round((total - json.faltan) * 100 / Math.max(1, total)) + '%';
                    if (json.faltan > 0) {
                        tanda();
                    } else {
                        window.location.reload();
                    }
                })
                .catch(function (err) {
                    // Un corte de red no detiene el proceso: se reintenta unas veces antes de avisar.
                    if (++errores <= 3) {
                        setTimeout(tanda, 3000);
                        return;
                    }
                    var aviso = document.getElementById('lpn-imagenes-error');
                    aviso.textContent = (err && err.message ? err.message : String(err)) + ' Recargue la pagina para continuar.';
                    aviso.classList.remove('hidden');
                });
        };
        tanda();
    }

    // Estado del Agente de Impresion de este equipo, para saber antes de imprimir si responde.
    (function () {
        var chip = document.getElementById('estado-agente');

        if (!chip || !LocalPrint.getImpresoraEtiquetas()) {
            return;
        }

        function revisar() {
            LocalPrint.estado().then(function () {
                chip.textContent = 'Impresora lista';
                chip.className = 'self-center text-xs font-medium rounded-full px-3 py-1 bg-emerald-100 text-emerald-700';
                chip.title = LocalPrint.getImpresoraEtiquetas();
            }).catch(function () {
                chip.textContent = 'Agente de impresion sin conexion';
                chip.className = 'self-center text-xs font-medium rounded-full px-3 py-1 bg-red-100 text-red-700';
                chip.title = 'Espere un minuto (se vuelve a abrir solo) o revise Impresoras';
            });
        }

        revisar();
        setInterval(function () { if (!document.hidden) { revisar(); } }, 30000);
    })();

    function imprimirEtiqueta(rutaEtiqueta) {
        var printerName = LocalPrint.getImpresoraEtiquetas();

        if (!printerName) {
            alert('Configura una impresora de etiquetas en Impresoras.');
            return;
        }

        LocalPrint.imprimirImagen(printerName, window.location.origin + rutaEtiqueta)
            .catch(function (err) {
                alert(err && err.message ? err.message : String(err));
            });
    }

    tbody.addEventListener('click', function (event) {
        var btn = event.target.closest('.lpn-imprimir-btn');

        if (!btn) {
            return;
        }

        imprimirEtiqueta(btn.getAttribute('data-etiqueta'));
    });

    var modal = document.getElementById('etiqueta-modal');
    var modalImg = document.getElementById('etiqueta-modal-img');
    var modalCodigo = document.getElementById('etiqueta-modal-codigo');
    var modalImprimir = document.getElementById('etiqueta-modal-imprimir');
    var modalCerrar = document.getElementById('etiqueta-modal-cerrar');

    function abrirModal(rutaEtiqueta, codigo) {
        modalImg.setAttribute('src', rutaEtiqueta);
        modalCodigo.textContent = codigo;
        if (modalImprimir) {
            modalImprimir.setAttribute('data-etiqueta', rutaEtiqueta);
        }
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function cerrarModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        modalImg.setAttribute('src', '');
    }

    tbody.addEventListener('click', function (event) {
        var btn = event.target.closest('.lpn-ver-etiqueta-btn');

        if (!btn) {
            return;
        }

        abrirModal(btn.getAttribute('data-etiqueta'), btn.getAttribute('data-codigo'));
    });

    modalCerrar.addEventListener('click', cerrarModal);

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            cerrarModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            cerrarModal();
        }
    });

    // Bodega no imprime: sin boton (puede_imprimir()).
    if (modalImprimir) modalImprimir.addEventListener('click', function () {
        imprimirEtiqueta(modalImprimir.getAttribute('data-etiqueta'));
    });
});
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
