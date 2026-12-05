<?php
use App\Libraries\Csrf;

/**
 * Chat flotante de WhatsApp (boton verde abajo a la derecha) para los roles que atienden avisos al cliente.
 * Lo incluye footer.php; el JS es public/assets/js/whatsapp-chat.js y el estilo public/assets/css/whatsapp.css.
 */
if (!in_array($_SESSION['usuario_rol'] ?? null, ['inventario', 'operaciones', 'gerente', 'admin'], true)
    || str_starts_with(trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/'), 'whatsapp')) {
    return; // la bandeja completa ya es la pantalla de WhatsApp
}
?>
<link rel="stylesheet" href="/assets/css/whatsapp.css?v=<?= filemtime(FCPATH . 'assets/css/whatsapp.css') ?>">
<div id="wa-flotante-root" class="wa-app" data-csrf="<?= htmlspecialchars(Csrf::token()) ?>">
    <button type="button" class="wa-fab" title="Mensajes de WhatsApp" aria-label="Mensajes de WhatsApp">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="30" height="30" fill="currentColor"><path d="M12.04 2a9.9 9.9 0 0 0-8.4 15.1L2 22l5-1.6A9.93 9.93 0 1 0 12.04 2Zm0 18.1a8.2 8.2 0 0 1-4.2-1.15l-.3-.18-3 .96.99-2.9-.2-.3a8.2 8.2 0 1 1 6.7 3.57Zm4.5-6.1c-.25-.12-1.46-.72-1.69-.8-.23-.08-.39-.12-.56.13-.17.25-.64.8-.78.96-.14.17-.29.19-.54.06a6.7 6.7 0 0 1-3.3-2.9c-.25-.43.25-.4.72-1.33.08-.17.04-.31-.02-.44-.06-.12-.56-1.35-.77-1.85-.2-.48-.4-.42-.56-.42h-.48c-.17 0-.44.06-.67.31-.23.25-.88.86-.88 2.1s.9 2.43 1.03 2.6c.12.17 1.77 2.7 4.3 3.79 1.6.69 2.23.75 3.03.63.49-.07 1.46-.6 1.67-1.17.2-.58.2-1.08.14-1.18-.06-.1-.23-.17-.48-.29Z"/></svg>
        <span class="wa-badge"></span>
    </button>

    <div class="wa-flotante" role="dialog" aria-label="Chat de WhatsApp">
        <div class="wa-vista activa" data-vista="lista">
            <div class="wa-cabecera">
                <h3 style="flex:1">WhatsApp<small>Mensajes de clientes</small></h3>
                <a href="/whatsapp" title="Abrir en pantalla completa">⤢</a>
                <button type="button" data-accion="cerrar" title="Cerrar">✕</button>
            </div>
            <div class="wa-lista"><div class="wa-vacio">Cargando…</div></div>
        </div>

        <div class="wa-vista" data-vista="chat">
            <div class="wa-cabecera">
                <button type="button" data-accion="volver" title="Volver">←</button>
                <div style="flex:1;min-width:0"><h3 data-titulo style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></h3><small data-subtitulo></small></div>
                <button type="button" data-accion="cerrar" title="Cerrar">✕</button>
            </div>
            <div class="wa-chat"></div>
            <div class="wa-aviso-error" style="display:none"></div>
            <div class="wa-aviso-ventana" style="display:none">Pasaron mas de 24 horas desde el ultimo mensaje del cliente: WhatsApp solo permite plantillas. Podra responderle cuando vuelva a escribir.</div>
            <div class="wa-barra">
                <textarea rows="1" maxlength="4000" placeholder="Escribe un mensaje"></textarea>
                <button type="button" title="Enviar"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><path d="M2 21 23 12 2 3v7l15 2-15 2z"/></svg></button>
            </div>
        </div>
    </div>
</div>
<script src="/assets/js/whatsapp-chat.js?v=<?= filemtime(FCPATH . 'assets/js/whatsapp-chat.js') ?>"></script>
