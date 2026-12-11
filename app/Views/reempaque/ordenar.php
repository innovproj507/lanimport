<?php
use App\Libraries\Csrf;
/** @var array<int, \Courier\Cliente\Domain\Cliente> $clientes */
/** @var \Courier\Cliente\Domain\Cliente|null $cliente el unico elegido (null si ninguno o varios) */
/** @var array<int, \Courier\Cliente\Domain\Cliente> $elegidos clientes elegidos */
/**
 * @var array<int, array{cargaId: string, tracking: string, marca: ?string, proveedor: string, dias: int, bultos: int,
 *     etiquetas: int, listos: int, porEscanear: int, enOtraSalida: int, enReempaque: int, enCaja: int, peso: float, valor: float}> $cargas
 */
/** @var array<int, \Courier\Reempaque\Domain\TipoReempaque> $tipos */
/** @var array<int, string> $seleccionadas */
/** @var string $tipo */
/** @var string $instrucciones */
/** @var string|null $error */
require_once __DIR__ . '/../partials/view_helpers.php';
$pageTitle = 'Ordenar reempaque';
$pageSubtitle = 'Trafico indica que se reempaca; bodega lo arma en la app escaneando caja por caja';
$headerActions = header_button('/reempaques/historial', 'clock', 'Ordenes de reempaque', 'slate');
require __DIR__ . '/../partials/header.php';

$n = static fn ($v, int $d = 0): string => number_format((float) $v, $d, '.', ',');
$etiquetaCliente = static fn ($c): string => trim(($c->codigo() ? $c->codigo() . ' — ' : '') . $c->nombreCompleto() . ($c->empresa() ? ' — ' . $c->empresa() : ''));
$claseInput = 'w-full rounded-lg border border-zinc-300 bg-white text-black px-3 py-2 focus:ring-2 focus:ring-amber-400 focus:outline-none';
?>

<?php if ($error !== null): ?>
    <div class="bg-red-500/10 text-red-600 text-sm rounded-lg px-4 py-3 mb-4 border border-red-500/30"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php // Que es un reempaque: abierto mientras no se ha elegido cliente; despues, plegado. ?>
<details class="bg-white rounded-xl shadow-sm mb-6 group" <?= $elegidos === [] ? 'open' : '' ?>>
    <summary class="cursor-pointer select-none px-6 py-4 font-semibold text-black flex items-center gap-2">
        <?= icon_small('box', 'w-4 h-4 text-violet-600') ?> ¿Que es un reempaque?
        <span class="text-sm font-normal text-zinc-500">· cambiar como vienen empacados los bultos de un cliente antes de despacharlos</span>
    </summary>
    <div class="px-6 pb-6 space-y-5">
        <div class="grid gap-3 md:grid-cols-3">
            <?php foreach ([
                ['1', 'Trafico ordena', 'Aqui: elige el cliente (o varios), sus cargas y que hay que hacer. Esos bultos quedan apartados ("En reempaque") y no pueden salir en una OS mientras tanto.'],
                ['2', 'Bodega decide y lo arma en la PDA', 'Bodega decide cuantas cajas o paletas arma, segun el tamano. En la app › Reempaque: abre una caja o paleta, escanea lo que mete, la cierra (sale su etiqueta LPN-R…) y abre otra si hace falta. Al final, Terminar.'],
                ['3', 'La caja nueva se despacha', 'La caja aparece en Crear OS como "Caja reempacada", con lo que contiene. Rastreo de cada carga dice en que caja quedo cada bulto.'],
            ] as [$num, $titulo, $texto]): ?>
                <div class="rounded-lg border border-slate-200 p-4">
                    <p class="flex items-center gap-2 font-semibold text-black"><span class="w-6 h-6 rounded-full bg-violet-600 text-white text-xs flex items-center justify-center"><?= $num ?></span><?= $titulo ?></p>
                    <p class="text-sm text-zinc-600 mt-1"><?= $texto ?></p>
                </div>
            <?php endforeach; ?>
        </div>
        <div>
            <p class="text-sm font-semibold text-black mb-2">Ejemplos</p>
            <div class="grid gap-3 md:grid-cols-3 text-sm">
                <div class="rounded-lg bg-amber-50 border border-amber-200 p-3">
                    <p class="font-semibold text-black">Consolidar</p>
                    <p class="text-2xl my-1">📦📦📦📦 → 🧱</p>
                    <p class="text-zinc-700">El cliente tiene muchas cajas sueltas: se juntan en paletas. Bodega decide si salen <strong>1 o 2 paletas</strong> segun como queden.</p>
                </div>
                <div class="rounded-lg bg-sky-50 border border-sky-200 p-3">
                    <p class="font-semibold text-black">Dividir</p>
                    <p class="text-2xl my-1">🧱 → 📦📦</p>
                    <p class="text-zinc-700">Una paleta muy grande no cabe en el contenedor: se parte en las cajas que bodega vea necesarias. Aqui un mismo bulto puede quedar repartido en varias.</p>
                </div>
                <div class="rounded-lg bg-rose-50 border border-rose-200 p-3">
                    <p class="font-semibold text-black">Cambiar caja</p>
                    <p class="text-2xl my-1">💥📦 → 📦</p>
                    <p class="text-zinc-700">Una caja llego rota: su contenido pasa a una <strong>caja nueva</strong>, con etiqueta nueva.</p>
                </div>
            </div>
        </div>
    </div>
</details>

<?php $idsElegidos = array_map(static fn ($c) => $c->id(), $elegidos); ?>
<div class="bg-white rounded-xl shadow-sm p-6 mb-6">
    <?= card_header('users', '1. Clientes', 'amber') ?>
    <?php if ($elegidos !== []): ?>
        <div class="flex flex-wrap items-center gap-2 mb-2">
            <?php foreach ($elegidos as $el): ?>
                <span class="inline-flex items-center gap-2 rounded-lg bg-amber-50 border border-amber-300 px-4 py-2 font-semibold text-black"><?= htmlspecialchars($etiquetaCliente($el)) ?></span>
            <?php endforeach; ?>
        </div>
        <?php if (count($elegidos) > 1): ?>
            <p class="text-xs text-zinc-600 mb-2">Varios clientes en un reempaque: bodega arma <strong>cajas separadas por cliente</strong>; cada caja sale a nombre de su cliente, con su marca, su proveedor y su numeracion (1/N por carga).</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($clientesConBultos === []): ?>
        <p class="text-sm text-zinc-500">Ningun cliente tiene bultos listos para reempacar (escaneados en bodega y libres).</p>
    <?php else: ?>
        <details <?= $elegidos === [] ? 'open' : '' ?>>
            <summary class="cursor-pointer select-none text-sm text-blue-700 underline mb-2 <?= $elegidos === [] ? 'hidden' : '' ?>">Cambiar o agregar clientes</summary>
            <form method="get" action="/reempaques" id="form-clientes">
                <p class="text-xs text-zinc-500 mb-2">Marque uno o varios clientes y pulse "Ver cargas". Aqui salen solo los clientes con bultos listos para reempacar.</p>
                <div class="flex flex-wrap items-center gap-3 mb-3">
                    <input type="search" id="reempaque-cliente-buscar" autocomplete="off" placeholder="Buscar cliente o marca..." class="<?= $claseInput ?> max-w-md">
                    <button type="submit" id="reempaque-ver-cargas" disabled
                            class="inline-flex items-center gap-2 bg-amber-500 text-black rounded-lg px-5 py-2 font-medium hover:bg-amber-400 transition disabled:opacity-40 disabled:cursor-not-allowed">
                        Ver cargas (<span id="reempaque-n-clientes">0</span>)
                    </button>
                </div>
                <div class="max-h-96 overflow-y-auto border border-slate-200 rounded-lg">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-slate-50">
                            <tr class="text-left text-xs text-zinc-500 uppercase border-b border-slate-200">
                                <th class="py-2 px-3 w-8"></th>
                                <th class="py-2 px-3">Cliente</th>
                                <th class="py-2 px-3">Marcas</th>
                                <th class="py-2 px-3 text-right">Cargas</th>
                                <th class="py-2 px-3 text-right">Bultos listos</th>
                            </tr>
                        </thead>
                        <tbody id="reempaque-clientes">
                            <?php foreach ($clientesConBultos as $cb): $marcas = implode(', ', array_keys($cb['marcas'])); ?>
                                <tr class="border-b border-slate-100 hover:bg-amber-50 cursor-pointer" data-cliente-fila data-buscar="<?= htmlspecialchars(mb_strtolower($cb['nombre'] . ' ' . $marcas)) ?>">
                                    <td class="py-2 px-3"><input type="checkbox" name="cliente_id[]" value="<?= htmlspecialchars($cb['id']) ?>" class="reempaque-cliente-check rounded border-zinc-300 text-amber-500 focus:ring-amber-400"
                                        <?= in_array($cb['id'], $idsElegidos, true) ? 'checked' : '' ?>></td>
                                    <td class="py-2 px-3 font-medium text-black"><?= htmlspecialchars($cb['nombre']) ?></td>
                                    <td class="py-2 px-3 text-zinc-600"><?= htmlspecialchars($marcas !== '' ? $marcas : '—') ?></td>
                                    <td class="py-2 px-3 text-right"><?= $cb['cargas'] ?></td>
                                    <td class="py-2 px-3 text-right font-semibold"><?= $n($cb['bultos']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        </details>
    <?php endif; ?>
</div>

<?php if ($elegidos !== []): $varios = count($elegidos) > 1; ?>
<form method="post" action="/reempaques" id="form-reempaque">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
    <?php foreach ($idsElegidos as $idEl): ?>
        <input type="hidden" name="cliente_id[]" value="<?= htmlspecialchars($idEl) ?>">
    <?php endforeach; ?>

    <div class="bg-white rounded-xl shadow-sm p-6 mb-6">
        <?= card_header('box', '2. Cargas a reempacar', 'amber') ?>
        <p class="text-xs text-zinc-500 mb-4">Entran los bultos ya escaneados en bodega de cada carga marcada. Las cargas en gris todavia no se pueden reempacar.</p>
        <?php if ($cargas === []): ?>
            <p class="text-sm text-zinc-500"><?= $varios ? 'Estos clientes no tienen' : 'Este cliente no tiene' ?> cargas en bodega.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-zinc-500 uppercase border-b border-slate-200">
                            <th class="py-2 pr-3 w-8"></th>
                            <?php if ($varios): ?><th class="py-2 pr-3">Cliente</th><?php endif; ?>
                            <th class="py-2 pr-3">Tracking</th>
                            <th class="py-2 pr-3">Marca</th>
                            <th class="py-2 pr-3">Compania</th>
                            <th class="py-2 pr-3 text-right">Bultos</th>
                            <th class="py-2 pr-3 text-right">Kilos</th>
                            <th class="py-2 pr-3 text-right">Dias</th>
                            <th class="py-2">Estado</th>
                        </tr>
                    </thead>
                    <tbody id="reempaque-cargas">
                        <?php foreach ($cargas as $c): $puede = $c['listos'] > 0; ?>
                            <tr class="border-b border-slate-100 <?= $puede ? 'hover:bg-amber-50 cursor-pointer' : 'text-zinc-400 bg-slate-50' ?>">
                                <td class="py-2 pr-3">
                                    <input type="checkbox" name="carga_ids[]" value="<?= htmlspecialchars($c['cargaId']) ?>" data-bultos="<?= $c['listos'] ?>"
                                           class="reempaque-check rounded border-zinc-300 text-amber-500 focus:ring-amber-400 disabled:opacity-30"
                                           <?= $puede ? '' : 'disabled' ?> <?= $puede && in_array($c['cargaId'], $seleccionadas, true) ? 'checked' : '' ?>>
                                </td>
                                <?php if ($varios): ?><td class="py-2 pr-3 font-medium"><?= htmlspecialchars((string) $c['cliente']) ?></td><?php endif; ?>
                                <td class="py-2 pr-3 font-mono <?= $puede ? 'text-black' : '' ?>"><?= htmlspecialchars($c['tracking']) ?></td>
                                <td class="py-2 pr-3"><?= htmlspecialchars($c['marca'] ?? '—') ?></td>
                                <td class="py-2 pr-3"><?= htmlspecialchars($c['proveedor']) ?></td>
                                <td class="py-2 pr-3 text-right"><?= $puede && $c['listos'] < $c['bultos'] ? $n($c['listos']) . ' de ' . $n($c['bultos']) : $n($c['bultos']) ?></td>
                                <td class="py-2 pr-3 text-right"><?= $n($c['peso'], 2) ?></td>
                                <td class="py-2 pr-3 text-right"><?= $c['dias'] ?></td>
                                <td class="py-2 whitespace-nowrap">
                                    <?php if ($puede): ?>
                                        <?= badge($c['listos'] < $c['bultos'] ? 'Parcial' : 'Lista', $c['listos'] < $c['bultos'] ? 'amber' : 'emerald') ?>
                                    <?php elseif ($c['etiquetas'] === 0): ?>
                                        <?= badge('Sin etiquetas', 'red') ?>
                                    <?php elseif ($c['porEscanear'] > 0): ?>
                                        <?= badge('Por escanear', 'amber') ?>
                                    <?php elseif ($c['enReempaque'] > 0): ?>
                                        <?= badge('En otro reempaque', 'indigo') ?>
                                    <?php elseif ($c['enCaja'] > 0): ?>
                                        <?= badge('Ya reempacada', 'violet') ?>
                                    <?php elseif ($c['enOtraSalida'] > 0): ?>
                                        <?= badge('En una salida', 'blue') ?>
                                    <?php else: ?>
                                        <?= badge('Sin bultos', 'slate') ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="bg-white rounded-xl shadow-sm p-6 mb-6">
        <?= card_header('pencil', '3. Que tipo de trabajo es', 'amber') ?>
        <p class="text-xs text-zinc-500 mb-3">Inventario o trafico manda a reempacar; <strong>bodega decide en cuantas cajas o paletas</strong>: puede juntar varias en una, repartir una en varias, o ambas en la misma orden.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4">
            <?php foreach ($tipos as $i => $t): ?>
                <label class="flex items-start gap-3 rounded-lg border border-zinc-300 p-3 cursor-pointer has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50">
                    <input type="radio" name="tipo" value="<?= $t->value ?>" class="mt-1 text-amber-500 focus:ring-amber-400"
                           <?= $tipo === $t->value || ($tipo === '' && $i === 0) ? 'checked' : '' ?>>
                    <span>
                        <span class="block font-medium text-black"><?= htmlspecialchars($t->label()) ?></span>
                        <span class="block text-xs text-zinc-500"><?= htmlspecialchars($t->descripcion()) ?></span>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
        <label class="block text-sm font-medium text-zinc-700 mb-1">Instruccion para bodega (opcional)</label>
        <textarea name="instrucciones" rows="2" maxlength="500" placeholder="Ej: emplasticar bien; separar por marca; no pasar de 1.80 m de alto"
                  class="<?= $claseInput ?>"><?= htmlspecialchars($instrucciones) ?></textarea>
    </div>

    <?php if ($cliente !== null): ?>
    <div class="bg-white rounded-xl shadow-sm p-6 mb-6">
        <?= card_header('users', '4. A nombre de que cliente salen las cajas', 'amber') ?>
        <?php $destinoElegido = (string) ($_POST['cliente_destino_id'] ?? ''); ?>
        <label class="block text-sm font-medium text-zinc-700 mb-1" for="cliente-destino">Las cajas nuevas quedan a nombre de</label>
        <select name="cliente_destino_id" id="cliente-destino" class="<?= $claseInput ?> mb-1">
            <option value="">El mismo cliente: <?= htmlspecialchars($etiquetaCliente($cliente)) ?></option>
            <?php foreach ($clientes as $otro): if ($otro->id() === $cliente->id()) { continue; } ?>
                <option value="<?= htmlspecialchars($otro->id()) ?>" <?= $destinoElegido === $otro->id() ? 'selected' : '' ?>><?= htmlspecialchars($etiquetaCliente($otro)) ?></option>
            <?php endforeach; ?>
        </select>
        <p class="text-xs text-zinc-500 mb-4">Si la mercancia sale a nombre de otro cliente, elijalo aqui: <strong>las cargas siguen a nombre de su cliente</strong> (sus facturas no cambian) y solo las cajas nuevas, con las que se arma la salida, quedan a nombre del otro.</p>
    </div>
    <?php endif; ?>

    <div class="sticky bottom-0 z-20 bg-white rounded-xl border border-slate-200 shadow-[0_-4px_12px_rgba(0,0,0,0.08)]">
        <div class="px-6 py-3 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-zinc-600"><strong id="tot-cargas" class="text-black">0</strong> cargas · <strong id="tot-bultos" class="text-black">0</strong> bultos para reempacar</p>
            <button type="submit" id="reempaque-enviar" disabled
                    class="inline-flex items-center gap-2 bg-amber-500 text-black rounded-lg px-6 py-2.5 font-medium hover:bg-amber-400 transition disabled:opacity-40 disabled:cursor-not-allowed">
                <?= icon_small('check') ?><span>Enviar orden a bodega</span>
            </button>
        </div>
    </div>
</form>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Buscar y marcar clientes (uno o varios); "Ver cargas" recarga con los marcados.
    var buscador = document.getElementById('reempaque-cliente-buscar');
    var tablaClientes = document.getElementById('reempaque-clientes');
    if (buscador && tablaClientes) {
        var contarClientes = function () {
            var n = tablaClientes.querySelectorAll('.reempaque-cliente-check:checked').length;
            document.getElementById('reempaque-n-clientes').textContent = n;
            document.getElementById('reempaque-ver-cargas').disabled = n === 0;
            tablaClientes.querySelectorAll('tr').forEach(function (fila) {
                fila.classList.toggle('bg-amber-100', fila.querySelector('.reempaque-cliente-check').checked);
            });
        };
        buscador.addEventListener('input', function () {
            var q = buscador.value.trim().toLowerCase();
            document.querySelectorAll('[data-cliente-fila]').forEach(function (fila) {
                fila.classList.toggle('hidden', q !== '' && fila.getAttribute('data-buscar').indexOf(q) === -1);
            });
        });
        tablaClientes.addEventListener('click', function (evento) {
            var fila = evento.target.closest('tr');
            var check = fila ? fila.querySelector('.reempaque-cliente-check') : null;
            if (check && evento.target !== check) {
                check.checked = !check.checked;
            }
            contarClientes();
        });
        contarClientes();
        if (!tablaClientes.closest('details') || tablaClientes.closest('details').open) {
            buscador.focus();
        }
    }

    var tbody = document.getElementById('reempaque-cargas');
    if (!tbody) {
        return;
    }

    function totales() {
        var marcadas = tbody.querySelectorAll('.reempaque-check:checked');
        var bultos = 0;
        marcadas.forEach(function (c) { bultos += Number(c.dataset.bultos); });
        document.getElementById('tot-cargas').textContent = marcadas.length;
        document.getElementById('tot-bultos').textContent = bultos;
        document.getElementById('reempaque-enviar').disabled = marcadas.length === 0;
        tbody.querySelectorAll('tr').forEach(function (fila) {
            fila.classList.toggle('bg-amber-100', fila.querySelector('.reempaque-check').checked);
        });
    }

    tbody.addEventListener('click', function (evento) {
        var fila = evento.target.closest('tr');
        var check = fila ? fila.querySelector('.reempaque-check') : null;
        if (check && !check.disabled && evento.target !== check) {
            check.checked = !check.checked;
        }
        totales();
    });

    totales();
});
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
