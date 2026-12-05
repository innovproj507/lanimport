/* Chat flotante de WhatsApp (bandeja de mensajes de clientes). Todo el texto se inserta con textContent. */
(function () {
    var raiz = document.getElementById('wa-flotante-root');
    if (!raiz) { return; }

    var csrf = raiz.getAttribute('data-csrf') || '';
    var fab = raiz.querySelector('.wa-fab');
    var badge = raiz.querySelector('.wa-badge');
    var panel = raiz.querySelector('.wa-flotante');
    var vistaLista = raiz.querySelector('[data-vista="lista"]');
    var vistaChat = raiz.querySelector('[data-vista="chat"]');
    var lista = raiz.querySelector('.wa-lista');
    var chat = raiz.querySelector('.wa-chat');
    var titulo = raiz.querySelector('[data-titulo]');
    var subtitulo = raiz.querySelector('[data-subtitulo]');
    var avisoVentana = raiz.querySelector('.wa-aviso-ventana');
    var avisoError = raiz.querySelector('.wa-aviso-error');
    var barra = raiz.querySelector('.wa-barra');
    var caja = barra.querySelector('textarea');
    var enviar = barra.querySelector('button');

    var abierto = false;
    var telefonoActual = null;
    var ultimaFirma = '';
    var temporizador = null;

    function el(tag, clase, texto) {
        var e = document.createElement(tag);
        if (clase) { e.className = clase; }
        if (texto !== undefined) { e.textContent = texto; }
        return e;
    }

    function fecha(s) { return new Date(String(s).replace(' ', 'T')); }
    function hh(d) { return d.toLocaleTimeString('es-PA', { hour: '2-digit', minute: '2-digit', hour12: false }); }
    function mismoDia(a, b) { return a.toDateString() === b.toDateString(); }
    function etiquetaDia(d) {
        var hoy = new Date(), ayer = new Date(Date.now() - 86400000);
        if (mismoDia(d, hoy)) { return 'Hoy'; }
        if (mismoDia(d, ayer)) { return 'Ayer'; }
        return d.toLocaleDateString('es-PA', { day: 'numeric', month: 'long', year: 'numeric' });
    }
    function horaLista(d) {
        if (mismoDia(d, new Date())) { return hh(d); }
        if (mismoDia(d, new Date(Date.now() - 86400000))) { return 'Ayer'; }
        return d.toLocaleDateString('es-PA', { day: '2-digit', month: '2-digit', year: '2-digit' });
    }
    function inicial(t) { return (String(t).replace(/[^A-Za-zÁÉÍÓÚÑáéíóúñ0-9]/g, '')[0] || '#').toUpperCase(); }

    function pedir(url, opciones) {
        opciones = opciones || {};
        opciones.headers = Object.assign({ 'Accept': 'application/json' }, opciones.headers || {});
        opciones.credentials = 'same-origin';
        return fetch(url, opciones).then(function (r) {
            if (r.status === 401) { window.location.href = '/login'; throw new Error('sesion'); }
            return r.json().then(function (d) { d._http = r.status; return d; });
        });
    }

    function pintarBadge(total) {
        if (total > 0) { badge.textContent = total > 99 ? '99+' : String(total); badge.style.display = 'flex'; }
        else { badge.style.display = 'none'; }
    }

    // --- Lista ---
    function cargarLista() {
        return pedir('/whatsapp/api/conversaciones').then(function (d) {
            if (!d.success) { return; }
            pintarBadge(d.sin_leer);
            if (!abierto || telefonoActual) { return; }
            var firma = JSON.stringify(d.conversaciones);
            if (firma === ultimaFirma) { return; }
            ultimaFirma = firma;
            lista.textContent = '';
            if (!d.conversaciones.length) {
                lista.appendChild(el('div', 'wa-vacio', 'Todavia no hay mensajes de clientes.'));
                return;
            }
            d.conversaciones.forEach(function (c) {
                var fila = el('button', 'wa-conv' + (c.sin_leer ? ' wa-nueva' : ''));
                fila.type = 'button';
                fila.appendChild(el('div', 'wa-avatar', inicial(c.titulo)));
                var info = el('div', 'wa-info');
                var f1 = el('div', 'wa-fila');
                f1.appendChild(el('span', 'wa-nombre', c.titulo));
                f1.appendChild(el('span', 'wa-hora-lista', horaLista(fecha(c.fecha))));
                var f2 = el('div', 'wa-fila');
                f2.appendChild(el('span', 'wa-previa', (c.propio ? 'Tu: ' : '') + c.ultimo_texto));
                if (c.sin_leer) { f2.appendChild(el('span', 'wa-contador', String(c.sin_leer))); }
                info.appendChild(f1); info.appendChild(f2);
                fila.appendChild(info);
                fila.addEventListener('click', function () { abrirConversacion(c.telefono, c.titulo); });
                lista.appendChild(fila);
            });
        }).catch(function () {});
    }

    // --- Conversacion ---
    function tic(m) {
        var t = el('span', 'wa-tic');
        if (m.estado_entrega === 'failed') { t.className = 'wa-tic fallido'; t.textContent = '!'; return t; }
        if (m.estado_entrega === 'read') { t.className = 'wa-tic leido'; t.textContent = '✓✓'; return t; }
        if (m.estado_entrega === 'delivered') { t.textContent = '✓✓'; return t; }
        t.textContent = '✓';
        return t;
    }

    function pintarMensajes(d, alFondo) {
        var firma = JSON.stringify(d.mensajes) + (d.ventana_abierta ? '1' : '0');
        if (firma === chat.getAttribute('data-firma')) { return; }
        chat.setAttribute('data-firma', firma);
        var estabaAbajo = alFondo || chat.scrollHeight - chat.scrollTop - chat.clientHeight < 60;
        chat.textContent = '';
        var diaPrevio = '', dirPrevia = '';
        d.mensajes.forEach(function (m) {
            var f = fecha(m.fecha);
            var dia = f.toDateString();
            if (dia !== diaPrevio) { chat.appendChild(el('div', 'wa-dia', etiquetaDia(f))); diaPrevio = dia; dirPrevia = ''; }
            var saliente = m.direccion === 'saliente';
            var burbuja = el('div', 'wa-msg ' + m.direccion + (m.direccion !== dirPrevia ? ' wa-cola' : ''));
            dirPrevia = m.direccion;
            if (saliente && m.usuario) { burbuja.appendChild(el('span', 'wa-autor', m.usuario)); }
            burbuja.appendChild(el('span', 'wa-texto', m.texto));
            var pie = el('span', 'wa-pie', hh(f));
            if (saliente) { pie.appendChild(tic(m)); }
            burbuja.appendChild(pie);
            if (saliente && m.error) { burbuja.appendChild(el('span', 'wa-error', m.error)); }
            chat.appendChild(burbuja);
        });
        avisoVentana.style.display = d.ventana_abierta ? 'none' : 'block';
        barra.style.display = d.ventana_abierta ? 'flex' : 'none';
        if (estabaAbajo) { chat.scrollTop = chat.scrollHeight; }
    }

    function cargarMensajes(alFondo) {
        if (!telefonoActual) { return Promise.resolve(); }
        var tel = telefonoActual;
        return pedir('/whatsapp/api/' + tel + '/mensajes').then(function (d) {
            if (!d.success || tel !== telefonoActual) { return; }
            titulo.textContent = d.titulo;
            subtitulo.textContent = d.legible;
            pintarMensajes(d, alFondo);
        }).catch(function () {});
    }

    function abrirConversacion(tel, nombre) {
        telefonoActual = tel;
        titulo.textContent = nombre || tel;
        subtitulo.textContent = '';
        chat.textContent = ''; chat.removeAttribute('data-firma');
        avisoError.style.display = 'none';
        vistaLista.classList.remove('activa'); vistaChat.classList.add('activa');
        cargarMensajes(true).then(function () { caja.focus(); cargarLista(); });
        reprogramar();
    }

    function volver() {
        telefonoActual = null; ultimaFirma = '';
        vistaChat.classList.remove('activa'); vistaLista.classList.add('activa');
        cargarLista(); reprogramar();
    }

    function mandar() {
        var texto = caja.value.trim();
        if (!texto || !telefonoActual) { return; }
        enviar.disabled = true; avisoError.style.display = 'none';
        pedir('/whatsapp/api/' + telefonoActual + '/responder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ texto: texto })
        }).then(function (d) {
            if (d.success) { caja.value = ''; caja.style.height = ''; return cargarMensajes(true); }
            avisoError.textContent = d.message || 'No se pudo enviar el mensaje.';
            avisoError.style.display = 'block';
        }).catch(function () {
            avisoError.textContent = 'No se pudo enviar el mensaje.'; avisoError.style.display = 'block';
        }).then(function () { enviar.disabled = false; caja.focus(); });
    }

    // --- Refresco: rapido con el panel abierto, lento con el panel cerrado ---
    function tick() {
        if (document.hidden) { return; }
        if (abierto && telefonoActual) { cargarMensajes(false); cargarLista(); }
        else { cargarLista(); }
    }
    function reprogramar() {
        if (temporizador) { clearInterval(temporizador); }
        temporizador = setInterval(tick, abierto ? 6000 : 30000);
    }

    fab.addEventListener('click', function () {
        abierto = !abierto;
        panel.classList.toggle('abierto', abierto);
        if (abierto) { ultimaFirma = ''; cargarLista(); }
        reprogramar();
    });
    raiz.querySelector('[data-accion="cerrar"]').addEventListener('click', function () { abierto = false; panel.classList.remove('abierto'); reprogramar(); });
    raiz.querySelector('[data-accion="volver"]').addEventListener('click', volver);
    enviar.addEventListener('click', mandar);
    caja.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); mandar(); } });
    caja.addEventListener('input', function () { caja.style.height = 'auto'; caja.style.height = Math.min(caja.scrollHeight, 112) + 'px'; });

    cargarLista();
    reprogramar();
})();
