<?php

if (!function_exists('nav_icon')) {
function icon_paths(): array
{
    return [
        'home' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955a1.5 1.5 0 012.122 0L22.28 12M4.5 9.75V19.5a.75.75 0 00.75.75H9a.75.75 0 00.75-.75v-4.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75v4.5a.75.75 0 00.75.75h3.75a.75.75 0 00.75-.75V9.75" />',
        'box' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9.75v9.75" />',
        'search' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />',
        'truck' => '<path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 10-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 10-3 0m3 0h1.125c.621 0 1.125-.504 1.125-1.125V14.25m-17.25 0h17.25m-17.25 0V9m17.25 5.25V9M21 9V6.75A2.25 2.25 0 0018.75 4.5h-1.5a.75.75 0 00-.75.75v3.75m4.5 0h-4.5m0 0h-13.5" />',
        'receipt' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 14.25h6m-6 3h6m-9 5.25l1.5-1.5h13.5a2.25 2.25 0 002.25-2.25V5.25a2.25 2.25 0 00-2.25-2.25H6a2.25 2.25 0 00-2.25 2.25v15l1.5-1.5z" />',
        'chart' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 13.5h3.75v6.75H3v-6.75zm6.75-6.75h3.75v13.5H9.75V6.75zm6.75-3h3.75v16.5H16.5v-16.5z" />',
        'logout' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75" />',
        'users' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />',
        'shield' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />',
        'eye' => '<path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />',
        'pencil' => '<path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 19.5H4.5" />',
        'trash' => '<path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />',
        'plus' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />',
        'clock' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />',
        'check' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />',
        'chat' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 20.25c4.97 0 9-3.694 9-8.25s-4.03-8.25-9-8.25S3 7.444 3 12c0 2.104.859 4.023 2.273 5.48.432.447.74 1.04.586 1.641a4.483 4.483 0 01-.923 1.785A5.969 5.969 0 006 21c1.282 0 2.47-.402 3.445-1.087.81.22 1.668.337 2.555.337z" />',
        'scan' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 7.5V5.25A1.5 1.5 0 015.25 3.75H7.5M16.5 3.75h2.25a1.5 1.5 0 011.5 1.5V7.5M20.25 16.5v2.25a1.5 1.5 0 01-1.5 1.5H16.5M7.5 20.25H5.25a1.5 1.5 0 01-1.5-1.5V16.5M7.5 8.25v7.5M10.5 8.25v7.5M13.5 8.25v7.5M16.5 8.25v7.5" />',
        'x' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />',
        'filter' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" />',
        'globe' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9 9 0 100-18 9 9 0 000 18z" /><path stroke-linecap="round" stroke-linejoin="round" d="M3.6 9h16.8M3.6 15h16.8M12 3a14.98 14.98 0 013.5 9A14.98 14.98 0 0112 21a14.98 14.98 0 01-3.5-9A14.98 14.98 0 0112 3z" />',
        'printer' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.32 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.06 2.06 0 00-1.58-.86 109.13 109.13 0 00-7.284 0 2.06 2.06 0 00-1.58.86A17.902 17.902 0 003.755 16.876c-.04.62.468 1.124 1.089 1.124H6.34m11.32 0H6.34m8.42-13.5H9.24a2.25 2.25 0 00-2.25 2.25V6h9V4.5a2.25 2.25 0 00-2.25-2.25z" />',
        'download' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />',
        'arrow-left' =>'<path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />',
        'mail' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />',
        'cog' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 010 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 010-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />',
        'bell' => '<path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />',
        'building' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />',
        'lock' =>'<path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />',
        'camera' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z" />',
        'eye-slash' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />',
    ];
}

function nav_icon(string $name): string
{
    return '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" class="w-5 h-5">'
        . (icon_paths()[$name] ?? '') . '</svg>';
}

function icon_small(string $name, string $class = 'w-4 h-4'): string
{
    return '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="' . htmlspecialchars($class) . '">'
        . (icon_paths()[$name] ?? '') . '</svg>';
}

/**
 * Item del menu lateral. Queda activo si la ruta actual es $href o una subruta
 * (p.ej. /usuarios/nuevo), salvo con $exacto (para /configuracion, que tiene
 * sus propias subrutas en el menu).
 */
function nav_item(string $href, string $icon, string $label, string $currentPath, bool $disabled = false, string $iconColor = 'text-white/60', bool $exacto = false): string
{
    if ($disabled) {
        return '<span class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm text-white/30 cursor-not-allowed" title="Proximamente">'
            . '<span class="text-white/30">' . nav_icon($icon) . '</span><span>' . htmlspecialchars($label) . '</span></span>';
    }

    $active = $currentPath === $href || (!$exacto && str_starts_with($currentPath, rtrim($href, '/') . '/'));
    $classes = $active
        ? 'flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-semibold bg-blue-600 text-white shadow-lg shadow-blue-900/40'
        : 'flex items-center gap-3 px-3 py-2 rounded-lg text-sm text-white/75 hover:bg-white/10 hover:text-white transition';
    $iconColor = $active ? 'text-white' : $iconColor;

    return '<a href="' . htmlspecialchars($href) . '" class="' . $classes . '">'
        . '<span class="' . $iconColor . '">' . nav_icon($icon) . '</span><span>' . htmlspecialchars($label) . '</span></a>';
}

function badge(string $texto, string $color = 'slate'): string
{
    return '<span class="px-2 py-1 rounded-full text-xs font-medium bg-' . $color . '-100 text-' . $color . '-700">'
        . htmlspecialchars($texto) . '</span>';
}

/**
 * URL de un archivo de public/ con su fecha de modificacion (?v=): si la imagen se regenera con el
 * mismo nombre (p.ej. una etiqueta), el navegador y el agente de impresion bajan la nueva, no la de cache.
 */
/**
 * Filtro de seleccion multiple (cliente, aduanero...): lista desplegable con buscador y casillas.
 * Sin nada marcado = todos. Las casillas se llaman "$nombre[]" (sirve en un <form> GET), y el
 * listado AJAX (initBusquedaPaginada) las lee por el id del contenedor. El JS esta en app.js.
 *
 * @param array<string, string> $opciones valor => texto
 * @param array<int, string> $marcados
 */
function filtro_multi(string $id, string $nombre, string $titulo, array $opciones, array $marcados = [], string $clases = 'w-full'): string
{
    $texto = $marcados === [] ? 'Todos los ' . mb_strtolower($titulo) . 's'
        : (count($marcados) === 1 ? ($opciones[$marcados[0]] ?? '1 seleccionado') : count($marcados) . ' ' . mb_strtolower($titulo) . 's');
    $html = '<details id="' . htmlspecialchars($id) . '" class="relative ' . htmlspecialchars($clases) . '" data-filtro-multi data-titulo="' . htmlspecialchars($titulo) . '">'
        . '<summary class="list-none cursor-pointer rounded-lg border border-zinc-300 bg-white text-black px-3 py-2 text-sm flex items-center justify-between gap-2 min-w-[11rem]">'
        . '<span class="truncate" data-multi-texto>' . htmlspecialchars($texto) . '</span><span class="text-zinc-400">▾</span></summary>'
        . '<div class="absolute right-0 z-30 mt-1 w-72 max-w-[90vw] bg-white border border-zinc-300 rounded-lg shadow-lg p-2">'
        . '<input type="search" placeholder="Buscar ' . htmlspecialchars(mb_strtolower($titulo)) . '..." class="w-full mb-2 rounded border border-zinc-300 px-2 py-1 text-sm" data-multi-buscar>'
        . '<button type="button" class="text-xs text-blue-700 underline mb-1" data-multi-ninguno>Todos (quitar seleccion)</button>'
        . '<div class="max-h-64 overflow-y-auto space-y-0.5">';

    foreach ($opciones as $valor => $etiqueta) {
        $html .= '<label class="flex items-center gap-2 px-1 py-0.5 rounded hover:bg-slate-50 text-sm cursor-pointer" data-multi-opcion="' . htmlspecialchars(mb_strtolower((string) $etiqueta)) . '">'
            . '<input type="checkbox" name="' . htmlspecialchars($nombre) . '[]" value="' . htmlspecialchars((string) $valor) . '" '
            . (in_array((string) $valor, $marcados, true) ? 'checked' : '') . ' class="rounded border-zinc-300">'
            . '<span>' . htmlspecialchars((string) $etiqueta) . '</span></label>';
    }

    return $html . '</div></div></details>';
}

/** @return array<int, \Courier\Bodega\Domain\Bodega> bodegas activas (para selectores) */
function bodegas_activas(): array
{
    static $bodegas = null;

    return $bodegas ??= \Config\Services::courierContainer()->get(\Courier\Bodega\Domain\BodegaRepositoryInterface::class)->findAllActivas();
}

/** Bodega fija del usuario (personal de una bodega), o null si ve todas. */
function bodega_fija(): ?string
{
    return \Config\Services::courierContainer()->get(\Courier\Shared\Domain\BodegaActivaInterface::class)->fija();
}

/** Bodega con la que trabaja el usuario (filtra los listados), o null = todas. */
function bodega_activa(): ?string
{
    return \Config\Services::courierContainer()->get(\Courier\Shared\Domain\BodegaActivaInterface::class)->id();
}

/** Nombre de una bodega por id (tambien las inactivas). */
function bodega_nombre(?string $id): string
{
    static $nombres = null;

    if ($id === null || $id === '') {
        return 'Todas las bodegas';
    }

    if ($nombres === null) {
        $nombres = [];
        foreach (\Config\Services::courierContainer()->get(\Courier\Bodega\Domain\BodegaRepositoryInterface::class)->findAll() as $b) {
            $nombres[$b->id()] = $b->nombre();
        }
    }

    return $nombres[$id] ?? 'Bodega';
}

/** Hay mas de una bodega activa: solo entonces se muestran selectores y columnas de bodega. */
function hay_varias_bodegas(): bool
{
    return count(bodegas_activas()) > 1;
}

/** Imprimir (etiquetas, comprobantes, manifiestos, reportes) es de trafico, gerencia y owner; bodega no imprime. */
function puede_imprimir(): bool
{
    return in_array($_SESSION['usuario_rol'] ?? null, ['inventario', 'operaciones', 'gerente', 'admin'], true);
}

/** Armar la orden de salida: elegir cargas/bultos, agregar, ajustar, devolver a bodega, cancelar. */
function puede_armar_salida(): bool
{
    return in_array($_SESSION['usuario_rol'] ?? null, ['inventario', 'operaciones', 'gerente', 'admin'], true);
}

/** Ordenar el contenedor: generar el DO, datos del embarque, unir y mover cargas entre DO (trafico). */
function puede_ordenar_contenedor(): bool
{
    return in_array($_SESSION['usuario_rol'] ?? null, ['operaciones', 'gerente', 'admin'], true);
}

/** Confirmar la salida cuando el contenedor sale (inventario). */
function puede_confirmar_salida(): bool
{
    // Confirman la salida (el contenedor salio): Trafico, Gerencia y Owner. Inventario no.
    return in_array($_SESSION['usuario_rol'] ?? null, ['operaciones', 'gerente', 'admin'], true);
}

function url_archivo_publico(string $ruta): string
{
    $ruta = ltrim($ruta, '/');
    $version = @filemtime(FCPATH . $ruta);

    return '/' . $ruta . ($version ? '?v=' . $version : '');
}

/** Color del estado de una carga, el mismo en todas las pantallas (dashboard, lista de cargas, cliente). */
function color_estado_carga(string $estado): string
{
    return [
        'ingresado' => 'blue', 'en_bodega' => 'amber', 'en_transito' => 'indigo', 'en_aduana' => 'violet',
        'liberado' => 'teal', 'listo_entrega' => 'emerald', 'entregado' => 'slate', 'retenido' => 'red',
        'devuelto_proveedor' => 'emerald', 'reempacada' => 'violet',
    ][$estado] ?? 'slate';
}

function badge_estado_carga(\Courier\Carga\Domain\CargaStatus $estado): string
{
    return badge($estado->label(), color_estado_carga($estado->value));
}

/** Color del estado de una etiqueta (LPN), el mismo en inventario, recepcion y lista de cargas. */
function color_estado_lpn(string $estado): string
{
    return [
        'receiving' => 'amber', 'available' => 'emerald', 'in_repack' => 'indigo',
        'reserved' => 'blue', 'quarantine' => 'red', 'consumed' => 'slate', 'returned' => 'emerald', 'in_return' => 'orange',
    ][$estado] ?? 'slate';
}

/** "12 Disponible": cuantas etiquetas de una carga hay en ese estado. */
function badge_conteo_lpn(string $estado, int $cantidad): string
{
    $etiqueta = \Courier\Lpn\Domain\EstadoLpn::tryFrom($estado)?->label() ?? $estado;

    return badge($cantidad . ' ' . $etiqueta, color_estado_lpn($estado));
}

function icon_button(string $href, string $icon, string $title, string $color = 'blue'): string
{
    return '<a href="' . htmlspecialchars($href) . '" title="' . htmlspecialchars($title) . '" '
        . 'class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-' . $color . '-500 text-white hover:bg-' . $color . '-600 transition">'
        . icon_small($icon) . '</a>';
}

function icon_submit_button(string $icon, string $title, string $color = 'red'): string
{
    return '<button type="submit" title="' . htmlspecialchars($title) . '" '
        . 'class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-' . $color . '-500 text-white hover:bg-' . $color . '-600 transition">'
        . icon_small($icon) . '</button>';
}

function card_header(string $icon, string $titulo, string $color = 'blue'): string
{
    return '<div class="flex items-center gap-2 mb-4">'
        . '<span class="w-9 h-9 rounded-full bg-' . $color . '-500 text-white flex items-center justify-center shrink-0">' . icon_small($icon, 'w-5 h-5') . '</span>'
        . '<h2 class="font-semibold text-black">' . htmlspecialchars($titulo) . '</h2>'
        . '</div>';
}

function header_button(string $href, string $icon, string $label, string $color = 'blue'): string
{
    $textColor = $color === 'amber' ? 'black' : 'white';
    return '<a href="' . htmlspecialchars($href) . '" class="inline-flex items-center gap-2 bg-' . $color . '-500 text-' . $textColor . ' rounded-lg px-4 py-2 text-sm font-medium hover:bg-' . $color . '-400 transition">'
        . icon_small($icon) . '<span>' . htmlspecialchars($label) . '</span></a>';
}
}
