/**
 * ObraSync - Orquestador conversacional de órdenes de compra (página del enlace)
 *
 * Una conversación (texto o voz) para ingresar una orden de compra, registrar un proveedor si no existe y
 * consultar a qué proveedor está asignada una orden y en qué estado está. El agente va armando el borrador
 * (tarjeta) y pregunta lo que falta; nada se registra hasta que la persona confirma (botón o "confirmo").
 * Sin dependencias: la voz usa voz-cliente.js (modelo de audio del servidor o la voz del navegador).
 */

'use strict';

(() => {
    const token = (location.pathname.match(/^\/c\/([a-f0-9]{64})\/?$/) || [])[1] || '';
    const raiz = document.getElementById('or-raiz');
    const est = { d: null, voz: null, pendiente: null, ocupado: false };

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    async function post(ruta, cuerpo) {
        try {
            const r = await fetch(ruta, {
                method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ token, ...cuerpo }),
            });
            const j = await r.json().catch(() => ({ success: false, message: 'Respuesta inválida del servidor.' }));
            j.http = r.status;
            return j;
        } catch {
            return { success: false, message: 'No hay conexión con el servidor. Intente de nuevo.', http: 0 };
        }
    }

    function burbuja(quien, texto) {
        const m = document.getElementById('or-msgs');
        if (!m) return null;
        const d = document.createElement('div');
        d.className = 'en-msg ' + quien;
        d.textContent = texto;
        m.appendChild(d);
        m.scrollTop = m.scrollHeight;
        return d;
    }

    function pintarTarjeta(b, pendiente) {
        est.pendiente = pendiente || null;
        const z = document.getElementById('or-tarjeta');
        if (!z) return;
        if (!b) { z.innerHTML = ''; }
        else {
            const campos = b.campos.map(([k, v]) => `<div><small>${esc(k)}</small>${v ? esc(v) : '<span class="vacio">falta</span>'}</div>`).join('');
            const items = b.items && b.items.length
                ? `<table class="or-items"><thead><tr><th>Producto</th><th>Cant.</th></tr></thead><tbody>${b.items.map(i => `<tr><td>${esc(i.descripcion)}<br><small style="color:var(--g500)">${esc(i.sku)}</small></td><td>${esc(i.cantidad)}</td></tr>`).join('')}</tbody></table>` : '';
            const faltan = b.faltan && b.faltan.length ? `<div class="or-faltan"><strong>Falta:</strong> ${b.faltan.map(esc).join(' · ')}</div>` : '';
            const avisos = (b.avisos || []).map(a => `<div class="or-aviso">ℹ ${esc(a)}</div>`).join('');
            z.innerHTML = `<div class="or-tarjeta"><h4>${esc(b.titulo)}</h4><div class="or-campos">${campos}</div>${items}${faltan}${avisos}</div>`;
        }
        const c = document.getElementById('or-confirmar');
        if (c) {
            c.innerHTML = pendiente
                ? `<div class="or-confirmar"><button class="en-btn ok" id="or-ok">✔ ${esc(pendiente.etiqueta)}</button><button class="en-btn sec" id="or-no">Cancelar</button></div>` : '';
            document.getElementById('or-ok')?.addEventListener('click', () => accion('confirmar'));
            document.getElementById('or-no')?.addEventListener('click', () => accion('cancelar'));
        }
    }

    /** La orden de este enlace (número y estado), siempre visible. */
    function pintarOrden(o) {
        const z = document.getElementById('or-orden');
        if (!z) return;
        if (!o) { z.innerHTML = ''; return; }
        const clase = o.reservada ? 'res' : (o.editable ? 'edit' : 'cerrada');
        z.innerHTML = `<span class="or-orden-num">${esc(o.numero)}</span><span class="or-orden-est ${clase}">${esc(o.estado)}</span>`
            + `<small>${o.reservada ? 'Número reservado para este enlace' : (o.editable ? 'Puede modificarla como borrador' : 'Ya no se puede modificar')}</small>`;
    }

    function mostrar(d) {
        pintarOrden(d.orden);
        burbuja('bot', d.respuesta);
        pintarTarjeta(d.borrador, d.pendiente);
        if (est.voz && est.voz.activa()) est.voz.hablar(d.respuesta);
    }

    async function enviar(texto) {
        if (est.ocupado || !texto) return;
        est.ocupado = true;
        burbuja('yo', texto);
        const espera = burbuja('bot', 'Pensando…');
        const r = await post('/api/orquestador/chat', { texto });
        espera?.remove();
        est.ocupado = false;
        if (!r.success) {
            burbuja('bot', r.message || 'No pude procesar el mensaje.');
            if (est.voz && est.voz.activa()) est.voz.hablar(r.message || 'No pude procesar el mensaje.');
            return;
        }
        mostrar(r.data);
    }

    async function accion(tipo) {
        if (est.ocupado) return;
        est.ocupado = true;
        const r = await post('/api/orquestador/accion', { tipo });
        est.ocupado = false;
        if (!r.success) { burbuja('bot', r.message || 'No pude completar la acción.'); return; }
        mostrar(r.data);
    }

    function enviarCampo() {
        const t = document.getElementById('or-texto');
        const v = t.value.trim();
        if (!v) return;
        t.value = '';
        enviar(v);
    }

    /** Lo que dice la persona por voz. Con algo pendiente, "confirmo"/"cancela" lo resuelven el servidor. */
    function entradaVoz(texto) { enviar(texto); }

    function alternarVoz() {
        const b = document.getElementById('or-voz');
        if (!est.voz) return;
        if (est.voz.activa()) {
            est.voz.apagar();
            b.textContent = '🔈 Conversar por voz';
        } else {
            b.textContent = '🔊 Voz activada (toque para apagar)';
            est.voz.activar('Hola. Puedo ingresar una orden de compra, registrar un proveedor, o decirle el estado de una orden. ¿Qué necesita?');
        }
    }

    async function iniciar() {
        const r = await post('/api/orquestador/estado', {});
        if (!r.success) {
            raiz.innerHTML = `<div class="en-vacio"><h2>Enlace no disponible</h2><p style="margin-top:10px">${esc(r.message || 'No se pudo abrir el enlace.')}</p></div>`;
            return;
        }
        est.d = r.data;
        const d = r.data;
        const exp = new Date(d.expiraEn);
        raiz.innerHTML = `
            <header class="en-cab"><strong>ObraSync</strong><small>${esc(d.usuario || '')}</small></header>
            <div class="en-card or-chat">
                <h3 class="en-h">Órdenes de compra por conversación</h3>
                <div class="or-orden" id="or-orden"></div>
                <div class="en-msgs" id="or-msgs"></div>
                <div id="or-tarjeta"></div>
                <div id="or-confirmar"></div>
                <div class="or-sugerencias" id="or-sug">
                    <button class="en-btn sec" data-s="Quiero ingresar una orden de compra">➕ Ingresar una orden</button>
                    <button class="en-btn sec" data-s="Quiero registrar un proveedor nuevo">🏢 Registrar proveedor</button>
                    <button class="en-btn sec" data-s="¿Qué órdenes hay activas o atrasadas?">📋 Órdenes activas</button>
                </div>
                <div class="en-voz-estado" id="en-voz-estado" aria-live="polite"></div>
                <div class="en-entrada">
                    <textarea id="or-texto" rows="1" maxlength="1500" placeholder="Escriba aquí… (por ejemplo: estado de la OC-2026-00001)" aria-label="Mensaje"></textarea>
                    <button class="en-mic" id="or-mic" aria-label="Hablar" style="display:none">🎤</button>
                    <button class="en-btn p" id="or-enviar">Enviar</button>
                </div>
                <div class="en-herr"><button class="en-btn sec" id="or-voz" style="display:none">🔈 Conversar por voz</button></div>
                ${d.iaDisponible ? '' : '<p class="en-ayuda">El asistente no está disponible: solo puede consultar una orden diciendo su número.</p>'}
                <p class="en-ayuda">Este enlace vence el ${esc(exp.toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }))}. Es personal: no lo comparta.</p>
            </div>`;

        pintarOrden(d.orden);
        burbuja('bot', d.saludo);
        pintarTarjeta(d.borrador, d.pendiente);
        document.getElementById('or-enviar').addEventListener('click', enviarCampo);
        document.getElementById('or-texto').addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); enviarCampo(); } });
        document.querySelectorAll('#or-sug [data-s]').forEach(b => b.addEventListener('click', () => enviar(b.dataset.s)));

        if (typeof ObraVoz !== 'undefined') {
            est.voz = ObraVoz.crear({
                api: async (ruta, o) => post(ruta, o && o.body ? o.body : {}),
                rutaHablar: '/api/orquestador/hablar', rutaEscuchar: '/api/orquestador/escuchar',
                modelo: !!d.vozModelo,
                onTexto: entradaVoz,
                onEstado: (t) => { const x = document.getElementById('en-voz-estado'); if (x) x.textContent = t; },
                onError: (m) => burbuja('bot', m),
            });
            if (est.voz.micDisponible()) document.getElementById('or-mic').style.display = '';
            document.getElementById('or-voz').style.display = '';
            document.getElementById('or-mic').addEventListener('click', () => est.voz.micro());
            document.getElementById('or-voz').addEventListener('click', alternarVoz);
        }
    }

    if (!token) {
        raiz.innerHTML = '<div class="en-vacio"><h2>Enlace no válido</h2></div>';
    } else {
        iniciar();
    }
})();
