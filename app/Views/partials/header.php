<?php
use App\Libraries\Csrf;

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$rolActual = $_SESSION['usuario_rol'] ?? null;
$nombreActual = $_SESSION['usuario_nombre'] ?? null;
$puedeIngresar = in_array($rolActual, ['inventario', 'operaciones', 'bodega', 'gerente', 'admin'], true);
$puedeGestionar = in_array($rolActual, ['inventario', 'operaciones', 'gerente', 'admin'], true);
// Trafico (y gerencia/owner): navieras y ordenar el contenedor. Inventario no (reempaque si lo ordena).
$esTrafico = in_array($rolActual, ['operaciones', 'gerente', 'admin'], true);
$esAdminOGerente = in_array($rolActual, ['gerente', 'admin'], true);
// Configuracion (usuarios, paises, correo, empresa...) es solo del Owner (rol admin).
$esOwner = $rolActual === 'admin';
$puedeVerReportes = in_array($rolActual, ['gerente', 'admin'], true);
// Bodega solo opera carga (ingreso, inventario, salidas, reempaque): sin dashboard ni rastreo.
$esBodega = $rolActual === 'bodega';
$inicio = $esBodega ? '/cargas/ingreso' : '/dashboard';
$rolEtiqueta = \Courier\Auth\Domain\Rol::tryFrom((string) $rolActual)?->label() ?? (string) $rolActual;

$pageTitle = $pageTitle ?? 'Courier';
$pageSubtitle = $pageSubtitle ?? '';
$headerActions = $headerActions ?? '';
$backHref = $backHref ?? null;
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

require __DIR__ . '/_campana.php';
// Cada cuantos segundos la pantalla revisa si hubo cambios (vivo.js); las de escaneo lo bajan.
$vivoSegundos = (int) ($vivoSegundos ?? 30);
$fechaHoy = class_exists(IntlDateFormatter::class)
    ? (new IntlDateFormatter('es', IntlDateFormatter::NONE, IntlDateFormatter::NONE, null, null, "d MMM yyyy"))->format(new DateTimeImmutable())
    : date('d/m/Y');

require_once __DIR__ . '/view_helpers.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="/assets/images/logo.svg">
    <title><?= htmlspecialchars($pageTitle) ?> - LAN Import</title>
<?php require __DIR__ . '/pwa_head.php'; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        #vivo-indicador[data-estado="actualizado"] .vivo-punto { background: #f59e0b; }
        #vivo-indicador[data-estado="sinred"] .vivo-punto, #vivo-indicador[data-estado="sinsesion"] .vivo-punto { background: #a1a1aa; animation: none; }
    </style>
</head>
<body class="bg-[#eef2f9] text-black" data-vivo-segundos="<?= $vivoSegundos ?>">
<div class="flex h-screen overflow-hidden">

    <div id="sidebar-backdrop" class="hidden fixed inset-0 bg-black/40 z-30 lg:hidden"></div>

    <aside id="sidebar" class="hidden lg:flex fixed lg:static inset-y-0 left-0 z-40 w-64 bg-gradient-to-b from-[#0b1b4d] to-[#060f2e] flex-col shrink-0 shadow-xl">
        <div class="px-4 py-4 border-b border-white/10 flex items-center gap-3">
            <a href="<?= $inicio ?>" class="inline-flex items-center justify-center bg-white rounded-xl p-1.5 shadow-sm shrink-0">
                <img src="/assets/images/logo.svg" alt="LAN Import - Export S.A." class="h-9 w-auto">
            </a>
            <div class="leading-tight">
                <p class="text-white font-bold">LAN Import</p>
                <p class="text-amber-400 text-xs">Courier y Bodega</p>
            </div>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
            <?php if (!$esBodega): ?>
            <div class="space-y-1">
                <?= nav_item('/dashboard', 'home', 'Dashboard', $currentPath, false, 'text-sky-400') ?>
            </div>
            <?php endif; ?>

            <div>
                <p class="px-3 mb-2 text-[11px] font-semibold text-white/40 uppercase tracking-wider">Gestion de Carga</p>
                <div class="space-y-1">
                    <?php if ($puedeIngresar): ?>
                        <?= nav_item('/cargas/ingreso', 'box', 'Ingreso de Carga', $currentPath, false, 'text-amber-400') ?>
                        <?= nav_item('/cargas/historial', 'receipt', 'Historial de cargas', $currentPath, false, 'text-amber-300') ?>
                        <?= nav_item('/recepcion', 'scan', 'Recepcion', $currentPath, false, 'text-lime-400') ?>
                        <?= nav_item('/bodega', 'scan', 'App movil de bodega', $currentPath, false, 'text-lime-300') ?>
                        <?= nav_item('/inventario', 'box', 'Inventario', $currentPath, false, 'text-emerald-400') ?>
                        <?= nav_item('/salidas/ordenes', 'receipt', 'Orden de Salida', $currentPath, false, 'text-sky-400') ?>
                        <?php if (hay_varias_bodegas()): ?>
                            <?= nav_item('/traslados', 'truck', 'Traslados', $currentPath, false, 'text-indigo-300') ?>
                        <?php endif; ?>
                        <?= nav_item('/salidas/historial', 'truck', 'Contenedor', $currentPath, false, 'text-orange-400') ?>
                        <?= nav_item('/devoluciones', 'truck', 'Devoluciones', $currentPath, false, 'text-orange-300') ?>
                        <?= nav_item(!$puedeGestionar ? '/reempaques/historial' : '/reempaques', 'box', 'Reempaque', $currentPath, false, 'text-violet-400') ?>
                    <?php endif; ?>
                    <?php if (!$esBodega): ?>
                        <?= nav_item('/tracking', 'search', 'Rastreo', $currentPath, false, 'text-cyan-400') ?>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($puedeGestionar): ?>
            <div>
                <p class="px-3 mb-2 text-[11px] font-semibold text-white/40 uppercase tracking-wider">Administracion</p>
                <div class="space-y-1">
                    <?= nav_item('/clientes', 'users', 'Clientes', $currentPath, false, 'text-pink-400') ?>
                    <?= nav_item('/whatsapp', 'chat', 'Mensajes WhatsApp', $currentPath, false, 'text-emerald-400') ?>
                    <?= nav_item('/aduaneros', 'shield', 'Aduaneros', $currentPath, false, 'text-yellow-400') ?>
                    <?= nav_item('/proveedores', 'truck', 'Proveedores', $currentPath, false, 'text-lime-400') ?>
                    <?php if ($esTrafico): ?><?= nav_item('/navieras', 'globe', 'Navieras', $currentPath, false, 'text-blue-400') ?><?php endif; ?>
                    <?= nav_item('/ubicaciones', 'box', 'Ubicaciones', $currentPath, false, 'text-teal-400') ?>
                    <?= nav_item('/facturas', 'receipt', 'Facturas', $currentPath, true) ?>
                    <?php if ($puedeVerReportes): ?>
                        <?= nav_item('/reportes', 'chart', 'Reportes', $currentPath, false, 'text-rose-400') ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($puedeGestionar): ?>
            <div>
                <p class="px-3 mb-2 text-[11px] font-semibold text-white/40 uppercase tracking-wider">Configuracion</p>
                <div class="space-y-1">
                    <?php if ($esOwner): ?>
                        <?php
                        // Usuarios, Paises, Impresoras y los ajustes se abren desde las tarjetas de /configuracion.
                        $enConfiguracion = (bool) preg_match('#^/(configuracion|usuarios|paises|impresoras)(/|$)#', $currentPath);
                        ?>
                        <?= nav_item('/configuracion', 'cog', 'Configuracion', $enConfiguracion ? '/configuracion' : $currentPath, false, 'text-slate-300') ?>
                    <?php else: ?>
                        <?= nav_item('/impresoras', 'printer', 'Impresoras', $currentPath, false, 'text-amber-300') ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </nav>

        <div class="px-4 py-3 border-t border-white/10 text-[11px] text-white/40">
            LAN Import - Export S.A.
        </div>
    </aside>

    <div class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-gradient-to-r from-[#0b1b4d] to-[#0f2a6b] shadow-md px-4 lg:px-6 py-3 flex items-center gap-3 shrink-0">
            <button type="button" id="btn-sidebar" title="Menu"
                    class="w-10 h-10 rounded-lg flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
            </button>

            <?php if ($esBodega): ?>
                <a href="<?= $inicio ?>" class="text-white font-semibold truncate lg:hidden">LAN Import</a>
            <?php else: ?>
            <form method="post" action="/tracking/buscar" class="hidden md:flex flex-1 max-w-md items-center bg-white rounded-full pl-4 pr-1.5 py-1 shadow-inner">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
                <input type="text" name="tracking_numero" placeholder="Buscar numero de tracking..." autocomplete="off"
                       class="flex-1 bg-transparent text-sm text-black placeholder-zinc-400 focus:outline-none py-1.5">
                <button type="submit" title="Buscar" class="w-8 h-8 rounded-full flex items-center justify-center text-zinc-500 hover:bg-slate-100">
                    <?= icon_small('search') ?>
                </button>
            </form>
            <?php endif; ?>

            <div class="ml-auto flex items-center gap-1.5 sm:gap-2">
                <?php // Bodega con la que se trabaja: fija (personal de bodega) o elegible (Trafico/Gerencia/Owner). ?>
                <?php if (count(bodegas_activas()) > 1 || bodega_fija() !== null): ?>
                    <?php if (bodega_fija() !== null): ?>
                        <span class="inline-flex items-center gap-1.5 bg-indigo-500/90 text-white text-sm rounded-lg px-3 py-1.5 shadow-sm" title="Su bodega">
                            <?= icon_small('building', 'w-4 h-4') ?><?= htmlspecialchars(bodega_nombre(bodega_fija())) ?>
                        </span>
                    <?php else: ?>
                        <form method="post" action="/bodega-activa" class="inline-flex">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(\App\Libraries\Csrf::token()) ?>">
                            <input type="hidden" name="volver" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/') ?>">
                            <select name="bodega_id" onchange="this.form.submit()" title="Bodega con la que trabaja"
                                    class="rounded-lg border-0 bg-white text-zinc-700 text-sm px-2 py-1.5 shadow-sm max-w-[11rem] focus:ring-2 focus:ring-amber-400">
                                <option value="">Todas las bodegas</option>
                                <?php foreach (bodegas_activas() as $b): ?>
                                    <option value="<?= htmlspecialchars($b->id()) ?>" <?= bodega_activa() === $b->id() ? 'selected' : '' ?>><?= htmlspecialchars($b->nombre()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
                <span class="hidden sm:inline-flex items-center gap-2 bg-white text-zinc-700 text-sm rounded-lg px-3 py-1.5 shadow-sm">
                    <?= icon_small('clock', 'w-4 h-4 text-zinc-500') ?><?= htmlspecialchars($fechaHoy) ?>
                </span>

                <?php // Las pantallas se actualizan solas (vivo.js): verde = al dia, ambar = acaba de actualizarse. ?>
                <span id="vivo-indicador" data-estado="ok" title="La pantalla se actualiza sola cuando hay cambios"
                      class="hidden md:inline-flex items-center gap-1.5 text-xs text-white/80 px-2">
                    <span class="vivo-punto w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span><span data-vivo-texto>En vivo</span>
                </span>

                <div class="relative" data-dropdown>
                    <button type="button" data-dropdown-toggle title="Notificaciones"
                            class="relative w-10 h-10 rounded-lg flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition">
                        <?= icon_small('bell', 'w-6 h-6') ?>
                        <span id="campana-total" data-vivo-region="global" data-vivo-url="/vivo/campana"><?= $campanaTotalHtml ?></span>
                    </button>
                    <div data-dropdown-menu class="hidden absolute right-0 mt-2 w-72 bg-white rounded-xl shadow-xl border border-slate-200 z-50 overflow-hidden">
                        <p class="px-4 py-3 text-sm font-semibold text-black border-b border-slate-100">Pendientes</p>
                        <div id="campana-menu" data-vivo-region="global" data-vivo-url="/vivo/campana"><?= $campanaMenuHtml ?></div>
                    </div>
                </div>

                <?php if ($esOwner): ?>
                    <a href="/configuracion" title="Configuracion"
                       class="w-10 h-10 rounded-lg flex items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition">
                        <?= icon_small('cog', 'w-6 h-6') ?>
                    </a>
                <?php endif; ?>

                <button type="button" id="btn-fullscreen" title="Pantalla completa"
                        class="hidden sm:flex w-10 h-10 rounded-lg items-center justify-center text-white/80 hover:text-white hover:bg-white/10 transition">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" /></svg>
                </button>

                <?php if ($nombreActual): ?>
                    <div class="relative pl-2 sm:pl-3 sm:border-l sm:border-white/20" data-dropdown>
                        <button type="button" data-dropdown-toggle class="flex items-center gap-2 rounded-lg px-1.5 py-1 hover:bg-white/10 transition">
                            <span class="w-9 h-9 rounded-full bg-amber-500 text-white flex items-center justify-center text-sm font-semibold">
                                <?= htmlspecialchars(mb_strtoupper(mb_substr($nombreActual, 0, 1))) ?>
                            </span>
                            <span class="hidden sm:block text-left text-sm leading-tight">
                                <span class="block font-medium text-white"><?= htmlspecialchars($nombreActual) ?></span>
                                <span class="block text-amber-300 text-xs"><?= htmlspecialchars($rolEtiqueta) ?></span>
                            </span>
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="hidden sm:block w-4 h-4 text-white/70"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                        </button>
                        <div data-dropdown-menu class="hidden absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-xl border border-slate-200 z-50 overflow-hidden">
                            <div class="px-4 py-3 border-b border-slate-100">
                                <p class="text-sm font-semibold text-black"><?= htmlspecialchars($nombreActual) ?></p>
                                <p class="text-xs text-zinc-500">Rol: <?= htmlspecialchars($rolEtiqueta) ?></p>
                            </div>
                            <?php if ($esOwner): ?>
                                <a href="/configuracion" class="flex items-center gap-2 px-4 py-2.5 text-sm text-zinc-700 hover:bg-slate-50">
                                    <?= icon_small('cog', 'w-4 h-4 text-zinc-500') ?> Configuracion
                                </a>
                            <?php endif; ?>
                            <?php // Visible solo cuando el navegador deja instalar (pwa.js). ?>
                            <button type="button" data-instalar-app class="hidden w-full flex items-center gap-2 px-4 py-2.5 text-sm text-zinc-700 hover:bg-slate-50">
                                <?= icon_small('download', 'w-4 h-4 text-zinc-500') ?> Instalar app
                            </button>
                            <form method="post" action="/logout" class="border-t border-slate-100">
                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars(Csrf::token()) ?>">
                                <button type="submit" class="w-full flex items-center gap-2 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50">
                                    <?= icon_small('logout', 'w-4 h-4') ?> Cerrar sesion
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <main class="flex-1 overflow-y-auto p-4 lg:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <div class="flex items-center gap-3">
                    <?php if ($backHref): ?>
                        <a href="<?= htmlspecialchars($backHref) ?>" title="Volver"
                           class="w-9 h-9 rounded-lg flex items-center justify-center text-zinc-600 bg-white shadow-sm hover:bg-slate-100 transition shrink-0">
                            <?= icon_small('arrow-left', 'w-5 h-5') ?>
                        </a>
                    <?php elseif ($currentPath !== $inicio): ?>
                        <?php // Sin destino fijo: vuelve a la pantalla anterior del sistema; si no hay (entro por un enlace), al inicio. ?>
                        <a href="<?= htmlspecialchars($inicio) ?>" title="Volver"
                           onclick="if (window.history.length > 1 && document.referrer.indexOf(window.location.origin + '/') === 0) { window.history.back(); return false; }"
                           class="w-9 h-9 rounded-lg flex items-center justify-center text-zinc-600 bg-white shadow-sm hover:bg-slate-100 transition shrink-0">
                            <?= icon_small('arrow-left', 'w-5 h-5') ?>
                        </a>
                    <?php endif; ?>
                    <div>
                        <h1 class="text-2xl font-bold text-[#0b1b4d]"><?= htmlspecialchars($pageTitle) ?></h1>
                        <?php if ($pageSubtitle): ?>
                            <p class="text-sm text-zinc-500"><?= htmlspecialchars($pageSubtitle) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($headerActions): ?>
                    <div class="flex flex-wrap items-center gap-3">
                        <?= $headerActions ?>
                    </div>
                <?php endif; ?>
            </div>
