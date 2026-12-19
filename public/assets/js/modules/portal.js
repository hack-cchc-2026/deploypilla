/**
 * ObraSync - Portal del proveedor: chat web con ObraSync
 *
 * El proveedor solo ve su propia conversación (el servidor la resuelve desde la
 * sesión). Las respuestas pueden venir del asistente de IA o del equipo.
 * Se consulta el servidor cada 3 s mientras la pantalla esté abierta.
 */

'use strict';

const SGR_Portal = {
    ultimoId: 0,
    timer: null,
    enviando: false,

    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        }[c]));
    },

    async init() {
        if (this.timer) clearInterval(this.timer);
        this.ultimoId = 0;
        this.render();

        const ok = await this.cargar(true);
        if (!ok) return;

        this.timer = setInterval(() => {
            if (!document.getElementById('portal-root')) {
                clearInterval(this.timer);
                this.timer = null;
                return;
            }
            this.cargar(false);
        }, 3000);
    },

    render() {
        const el = document.getElementById('dynamic-content') || document.getElementById('app-content');
        el.innerHTML = `
        <div id="portal-root" class="card portal-chat">
            <div class="card-header">
                <h3>${SGR.getIcon('message-square')} Chat con ObraSync</h3>
                <span id="portal-atencion" class="badge badge-info"></span>
            </div>
            <div class="portal-aviso" id="portal-aviso"></div>
            <div class="msj-mensajes portal-mensajes" id="portal-mensajes" aria-live="polite">
                <div class="msj-vacio">Cargando conversación...</div>
            </div>
            <div class="msj-responder">
                <textarea id="portal-texto" class="form-control" rows="2" maxlength="4000"
                          placeholder="Escribe tu mensaje (Enter para enviar, Shift+Enter para salto de línea)"></textarea>
                <button class="btn btn-primary" id="portal-enviar">Enviar</button>
            </div>
        </div>`;

        document.getElementById('portal-enviar').addEventListener('click', () => this.enviar());
        document.getElementById('portal-texto').addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                this.enviar();
            }
        });
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    /** @returns {Promise<boolean>} false si el chat no está disponible para esta cuenta */
    async cargar(primera) {
        const r = await SGR.api('/api/portal/chat?desde=' + this.ultimoId);
        if (!r || !r.success) {
            if (primera) {
                document.getElementById('portal-mensajes').innerHTML =
                    `<div class="msj-vacio">${this.esc((r && r.message) || 'No se pudo cargar el chat.')}</div>`;
                document.getElementById('portal-texto').disabled = true;
                document.getElementById('portal-enviar').disabled = true;
            }
            return false;
        }

        const d = r.data;
        this.pintarEstado(d);

        const caja = document.getElementById('portal-mensajes');
        if (primera) {
            caja.innerHTML = '';
            if (!d.mensajes.length) {
                caja.innerHTML = `<div class="msj-vacio" id="portal-vacio">Hola ${this.esc(d.contacto.nombre)}, escribe aquí tus novedades de pedidos y despachos.</div>`;
            }
        }
        if (d.mensajes.length) {
            document.getElementById('portal-vacio')?.remove();
            const abajo = caja.scrollHeight - caja.scrollTop - caja.clientHeight < 80;
            const html = d.mensajes.map(m => this.burbuja(m)).join('');
            const ind = document.getElementById('portal-escribiendo');
            if (ind) ind.insertAdjacentHTML('beforebegin', html); else caja.insertAdjacentHTML('beforeend', html);
            this.ultimoId = d.mensajes[d.mensajes.length - 1].id;
            if (primera || abajo) caja.scrollTop = caja.scrollHeight;
        }
        this.pintarEscribiendo(!!d.escribiendo);
        return true;
    },

    /** Burbuja "el asistente está escribiendo" (tres puntos), siempre al final del chat. */
    pintarEscribiendo(visible) {
        const caja = document.getElementById('portal-mensajes');
        if (!caja) return;
        let el = document.getElementById('portal-escribiendo');
        if (!visible) {
            el?.remove();
            return;
        }
        const abajo = caja.scrollHeight - caja.scrollTop - caja.clientHeight < 80;
        if (!el) {
            document.getElementById('portal-vacio')?.remove();
            caja.insertAdjacentHTML('beforeend', `
            <div class="msj-msg entrante" id="portal-escribiendo" role="status" aria-label="El asistente está escribiendo">
                <div class="msj-msg-meta">Asistente</div>
                <div class="msj-msg-cuerpo msj-escribiendo"><span></span><span></span><span></span></div>
            </div>`);
        }
        if (abajo) caja.scrollTop = caja.scrollHeight;
    },

    pintarEstado(d) {
        const badge = document.getElementById('portal-atencion');
        const aviso = document.getElementById('portal-aviso');
        if (!badge) return;
        if (d.atencion === 'PERSONA') {
            badge.textContent = 'Te atiende el equipo';
            badge.className = 'badge badge-success';
            aviso.textContent = '';
        } else if (d.agenteActivo) {
            badge.textContent = 'Te atiende el asistente';
            badge.className = 'badge badge-info';
            aviso.textContent = 'Las respuestas del asistente son automáticas. Un integrante del equipo puede tomar la conversación en cualquier momento.';
        } else {
            badge.textContent = 'Atiende el equipo';
            badge.className = 'badge badge-warning';
            aviso.textContent = 'El asistente automático no está disponible. El equipo verá tus mensajes y te responderá aquí.';
        }
        aviso.style.display = aviso.textContent ? '' : 'none';
    },

    burbuja(m) {
        const fecha = m.fecha ? new Date(m.fecha).toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }) : '';
        const quien = m.remitente === 'YO' ? 'Tú' : (m.remitente === 'ASISTENTE' ? 'Asistente' : 'Equipo ObraSync');
        return `
        <div class="msj-msg ${m.propio ? 'saliente' : 'entrante'}">
            <div class="msj-msg-meta">${this.esc(quien)} · ${this.esc(fecha)}</div>
            <div class="msj-msg-cuerpo">${this.esc(m.cuerpo)}</div>
        </div>`;
    },

    async enviar() {
        if (this.enviando) return;
        const caja = document.getElementById('portal-texto');
        const cuerpo = caja.value.trim();
        if (!cuerpo) return;

        this.enviando = true;
        document.getElementById('portal-enviar').disabled = true;
        const r = await SGR.api('/api/portal/chat', { method: 'POST', body: { cuerpo } });
        this.enviando = false;
        document.getElementById('portal-enviar').disabled = false;

        if (r && r.success) {
            caja.value = '';
            await this.cargar(false);
            caja.focus();
        } else {
            SGR.toast((r && r.message) || 'No se pudo enviar el mensaje.', 'error');
        }
    },
};
