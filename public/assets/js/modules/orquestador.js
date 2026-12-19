/**
 * ObraSync - Módulo: Orquestador (órdenes de compra por conversación desde un enlace)
 *
 * Aquí se generan y revocan los enlaces. Quien abre el enlace conversa (texto o voz) para ingresar una
 * orden de compra, registrar un proveedor si no existe y consultar el estado de cualquier orden, sin
 * iniciar sesión. El enlace da poderes de Comprador: es personal, vence pronto y se puede revocar.
 */

'use strict';

const SGR_Orquestador = {
    RUTA: '/orquestador',
    est: { enlaces: [], destinatarios: [], puedeParaOtros: false, horas: 12 },

    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },
    can(m) { return SGR.hasPermission(this.RUTA, m); },
    fmt(iso) {
        const d = iso ? new Date(iso) : null;
        return d && !isNaN(d) ? d.toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }) : '—';
    },

    async init() {
        this.render();
        await this.cargar();
    },

    render() {
        const el = document.getElementById('dynamic-content') || document.getElementById('app-content');
        el.innerHTML = `
        <div id="orq-root">
            <div class="card">
                <div class="card-header">
                    <h3>${SGR.getIcon('bot')} Orquestador de órdenes de compra</h3>
                    <div>${this.can('POST') ? `<button class="btn" id="orq-nuevo">${SGR.getIcon('plus')} Generar enlace</button>` : ''}</div>
                </div>
                <div class="card-body">
                    <p class="ped-ayuda">Genere un enlace y ábralo (en el celular o en el computador) para conversar con el agente: <strong>ingresar una orden de compra</strong>,
                    <strong>registrar un proveedor si no existe</strong> y <strong>consultar a qué proveedor está asignada una orden y en qué estado está</strong>.
                    Nada se registra sin que usted confirme. El enlace no pide contraseña: trátelo como una contraseña y revóquelo si ya no lo necesita.</p>
                    <div class="table-container"><table>
                        <thead><tr><th>Para</th><th>Orden de compra</th><th>Etiqueta</th><th>Estado</th><th>Creado</th><th>Vence</th><th>Último uso</th><th class="text-right">Mensajes</th><th></th></tr></thead>
                        <tbody id="orq-filas"><tr><td colspan="9" class="text-center">Cargando…</td></tr></tbody>
                    </table></div>
                </div>
            </div>

            <div class="modal-overlay" id="orq-modal">
                <div class="modal">
                    <div class="modal-header"><h3>Generar enlace</h3><button class="modal-close" data-cerrar aria-label="Cerrar">&times;</button></div>
                    <div class="modal-body" id="orq-modal-cuerpo"></div>
                </div>
            </div>
        </div>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
        const root = document.getElementById('orq-root');
        root.addEventListener('click', (e) => {
            if (e.target.closest('[data-cerrar]') || e.target.classList.contains('modal-overlay')) { this.cerrar(); return; }
            const abrir = e.target.closest('[data-abrir]');
            if (abrir) { this.abrir(Number(abrir.dataset.abrir)); return; }
            const rev = e.target.closest('[data-revocar]');
            if (rev) this.revocar(Number(rev.dataset.revocar));
        });
        document.getElementById('orq-nuevo')?.addEventListener('click', () => this.abrirNuevo());
    },

    cerrar() { document.getElementById('orq-modal')?.classList.remove('active'); },

    claseOrden(estado) {
        if (estado === 'Devuelta al emisor') return 'badge-warning';
        if (estado === 'Reservada' || estado === 'Borrador') return 'badge-info';
        return 'badge-success';
    },

    /** Órdenes en borrador o devueltas de quien usará el enlace, para asociarlas en vez de reservar un número nuevo. */
    async cargarOrdenes() {
        const sel = document.getElementById('orq-ord');
        if (!sel) return;
        const dest = document.getElementById('orq-dest')?.value || '';
        const r = await SGR.api('/api/orquestador/ordenes' + (dest ? '?idUsuario=' + encodeURIComponent(dest) : ''));
        const ordenes = r && r.success ? r.data.ordenes : [];
        sel.innerHTML = '<option value="">Nueva orden: se reserva el próximo número</option>' +
            ordenes.map(o => `<option value="${Number(o.id)}">${this.esc(o.numeroOC)} · ${this.esc(o.estado)} · ${this.esc(o.obra)} · ${this.esc(o.proveedor)}</option>`).join('');
    },

    async cargar() {
        const r = await SGR.api('/api/orquestador');
        const tb = document.getElementById('orq-filas');
        if (!r || !r.success) {
            tb.innerHTML = `<tr><td colspan="9" class="text-center">${this.esc((r && r.message) || 'No se pudieron cargar los enlaces.')}</td></tr>`;
            return;
        }
        Object.assign(this.est, { enlaces: r.data.enlaces, destinatarios: r.data.destinatarios, puedeParaOtros: r.data.puedeParaOtros, horas: r.data.horas });
        const clase = { VIGENTE: 'badge-success', VENCIDO: 'badge-warning', REVOCADO: 'badge-danger' };
        tb.innerHTML = this.est.enlaces.map(e => `
            <tr>
                <td>${this.esc(e.usuario)}</td>
                <td>${e.numeroOC ? `<strong>${this.esc(e.numeroOC)}</strong><br><span class="badge ${this.claseOrden(e.estadoOrden)}">${this.esc(e.estadoOrden || '')}</span>` : '—'}</td>
                <td>${this.esc(e.etiqueta || '—')}</td>
                <td><span class="badge ${clase[e.estado] || 'badge-info'}">${this.esc(e.estado === 'VIGENTE' ? 'Vigente' : e.estado === 'VENCIDO' ? 'Vencido' : 'Revocado')}</span>${e.conBorrador ? ' <span class="badge badge-info" title="Hay una orden o proveedor a medio armar">Borrador</span>' : ''}</td>
                <td><small>${this.esc(this.fmt(e.creado))}</small></td><td><small>${this.esc(this.fmt(e.expira))}</small></td>
                <td><small>${this.esc(this.fmt(e.ultimoUso))}</small></td><td class="text-right">${this.esc(e.usos)}</td>
                <td class="ped-botones">${e.estado === 'VIGENTE' ? (e.puedeAbrir
                    ? `<button class="btn btn-sm" data-abrir="${Number(e.id)}" title="Abrir el enlace en una pestaña nueva">${SGR.getIcon('external-link')} Abrir</button>`
                    : '<small class="ped-ayuda" title="Se emitió antes de poder reabrirlo">No reabrible</small>') : ''}
                    ${e.estado === 'VIGENTE' && this.can('DELETE') ? `<button class="btn btn-sm btn-danger" data-revocar="${Number(e.id)}">Revocar</button>` : ''}</td>
            </tr>`).join('') || '<tr><td colspan="9" class="text-center">Aún no hay enlaces. Genere el primero.</td></tr>';
    },

    abrirNuevo() {
        const otros = this.est.puedeParaOtros && this.est.destinatarios.length
            ? `<div class="form-group"><label for="orq-dest">Para</label><select id="orq-dest" class="form-control">
                <option value="">Yo</option>${this.est.destinatarios.map(d => `<option value="${this.esc(d.id)}">${this.esc(d.nombre)}</option>`).join('')}</select></div>` : '';
        document.getElementById('orq-modal-cuerpo').innerHTML = `
            <p class="ped-ayuda">El enlace vale <strong>${Number(this.est.horas)} horas</strong>. Quien lo abra podrá ingresar órdenes de compra y crear proveedores a nombre de la persona elegida (no puede aprobar ni crear usuarios).</p>
            ${otros}
            <div class="form-group"><label for="orq-ord">Orden de compra del enlace</label><select id="orq-ord" class="form-control"><option value="">Nueva orden: se reserva el próximo número</option></select>
                <small class="ped-ayuda">El enlace queda asociado a esta orden: su número se ve aquí y en la conversación, y desde ahí se puede armar, corregir y reenviar como borrador.</small></div>
            <div class="form-group"><label for="orq-etq">Etiqueta (opcional)</label><input id="orq-etq" class="form-control" maxlength="100" placeholder="Ej.: Visita a obra Torre Norte"></div>
            <div class="ped-botones"><button class="btn btn-primary" id="orq-gen">Generar enlace</button></div>
            <div id="orq-res"></div>`;
        document.getElementById('orq-modal').classList.add('active');
        document.getElementById('orq-gen').addEventListener('click', () => this.generar());
        document.getElementById('orq-dest')?.addEventListener('change', () => this.cargarOrdenes());
        this.cargarOrdenes();
    },

    async generar() {
        const body = { etiqueta: document.getElementById('orq-etq').value.trim() || null };
        const dest = document.getElementById('orq-dest')?.value;
        if (dest) body.idDestino = dest;
        const ord = document.getElementById('orq-ord')?.value;
        if (ord) body.idOrden = Number(ord);
        const btn = document.getElementById('orq-gen');
        btn.disabled = true;
        const r = await SGR.api('/api/orquestador/enlace', { method: 'POST', body });
        btn.disabled = false;
        const out = document.getElementById('orq-res');
        if (!r || !r.success) { out.innerHTML = `<div class="ped-errores">${this.esc((r && r.message) || 'No se pudo generar el enlace.')}</div>`; return; }
        out.innerHTML = `
            <div class="form-group" style="margin-top:12px"><label>Enlace para ${this.esc(r.data.destinatario || '')} (vale ${Number(r.data.horas)} h)</label>
                <input type="text" class="form-control" id="orq-url" readonly value="${this.esc(r.data.url)}">
                <div class="ped-botones" style="margin-top:8px">
                    <button class="btn btn-sm" id="orq-copiar">Copiar</button>
                    <a class="btn btn-sm" href="${this.esc(r.data.url)}" target="_blank" rel="noopener noreferrer">Abrir</a>
                </div>
                <div class="ped-ayuda" style="margin-top:6px">Orden asociada: <strong>${this.esc(r.data.numeroOC)}</strong> (${r.data.reservada ? 'número reservado: la orden se ingresa en la conversación' : 'orden existente: se abre para corregirla y reenviarla'}).</div>
                <small class="ped-ayuda">Puede volver a abrirlo desde la lista con el botón Abrir. No lo reenvíe: quien lo tenga actúa como esa persona.</small></div>`;
        document.getElementById('orq-copiar').addEventListener('click', async () => {
            const u = document.getElementById('orq-url'); u.select();
            try { await navigator.clipboard.writeText(u.value); SGR.toast('Enlace copiado.', 'success'); } catch { document.execCommand('copy'); }
        });
        this.cargar();
    },

    /** Abre el enlace en otra pestaña si sigue vivo. La pestaña se abre al instante (antes de consultar) para que el navegador no la bloquee. */
    async abrir(id) {
        const w = window.open('', '_blank');
        const r = await SGR.api('/api/orquestador/abrir?id=' + encodeURIComponent(id));
        if (r && r.success && r.data && r.data.url) {
            if (w) { w.opener = null; w.location.href = r.data.url; }
            else window.location.href = r.data.url;
            return;
        }
        if (w) w.close();
        SGR.toast((r && r.message) || 'No se pudo abrir el enlace.', 'error');
        this.cargar();   // si venció o se revocó, la lista debe reflejarlo
    },

    async revocar(id) {
        if (!confirm('¿Revocar este enlace? Dejará de funcionar de inmediato.')) return;
        const r = await SGR.api('/api/orquestador', { method: 'DELETE', body: { id } });
        if (r && r.success) { SGR.toast('Enlace revocado.', 'success'); this.cargar(); }
        else SGR.toast((r && r.message) || 'No se pudo revocar.', 'error');
    },
};
