/**
 * ObraSync - Módulo: Obras
 *
 * Alta, edición y baja de obras con su responsable de recepción y sus ventanas de entrega (horarios semanales
 * en que la obra recibe). Pedidos exige que la ventana de una orden quepa en esos horarios y el orquestador
 * los usa para preguntar lo correcto al armar una orden.
 */

'use strict';

const SGR_Obras = {
    RUTA: '/obras',
    DIAS: ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'],
    est: { lista: [], q: '', timer: null, editando: null },

    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },
    can(m) { return SGR.hasPermission(this.RUTA, m); },

    async init() {
        this.render();
        await this.cargar();
    },

    render() {
        const el = document.getElementById('dynamic-content') || document.getElementById('app-content');
        el.innerHTML = `
        <div id="obr-root">
            <div class="card">
                <div class="card-header">
                    <h3>${SGR.getIcon('building-2')} Obras</h3>
                    <div>${this.can('POST') ? `<button class="btn" id="obr-nueva">${SGR.getIcon('plus')} Nueva obra</button>` : ''}</div>
                </div>
                <div class="card-body">
                    <p class="ped-ayuda">Cada obra define cuándo <strong>recibe entregas</strong> (sus ventanas de entrega). Una orden de compra solo se acepta si su ventana cabe en
                    esos horarios; las obras sin horarios no tienen restricción. Los agentes también los usan: informan los horarios al armar una orden y proponen el responsable de recepción.</p>
                    <div class="ped-filtros">
                        <input type="search" id="obr-q" class="form-control" placeholder="Buscar por nombre, dirección o responsable" maxlength="60" style="min-width:300px">
                        <small id="obr-total" class="ped-ayuda"></small>
                    </div>
                    <div class="table-container"><table>
                        <thead><tr><th>Obra</th><th>Responsable de recepción</th><th>Horarios de recepción</th><th class="text-right">Órdenes</th><th></th></tr></thead>
                        <tbody id="obr-filas"><tr><td colspan="5" class="text-center">Cargando…</td></tr></tbody>
                    </table></div>
                </div>
            </div>

            <div class="modal-overlay" id="obr-modal">
                <div class="modal modal-lg">
                    <div class="modal-header"><h3 id="obr-modal-titulo"></h3><button class="modal-close" data-cerrar aria-label="Cerrar">&times;</button></div>
                    <div class="modal-body" id="obr-modal-cuerpo"></div>
                </div>
            </div>
        </div>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
        document.getElementById('obr-root').addEventListener('click', (e) => {
            if (e.target.closest('[data-cerrar]') || e.target.classList.contains('modal-overlay')) { this.cerrar(); return; }
            const ver = e.target.closest('[data-ver]');
            if (ver) { this.abrirFicha(Number(ver.dataset.ver)); return; }
            const edit = e.target.closest('[data-editar]');
            if (edit) { this.abrirFormulario(Number(edit.dataset.editar)); return; }
            const baja = e.target.closest('[data-baja]');
            if (baja) this.darDeBaja(Number(baja.dataset.baja));
        });
        document.getElementById('obr-nueva')?.addEventListener('click', () => this.abrirFormulario(null));
        document.getElementById('obr-q').addEventListener('input', (e) => {
            clearTimeout(this.est.timer);
            this.est.timer = setTimeout(() => { this.est.q = e.target.value.trim(); this.cargar(); }, 300);
        });
    },

    cerrar() { document.getElementById('obr-modal')?.classList.remove('active'); },

    abrirModal(titulo, html) {
        document.getElementById('obr-modal-titulo').textContent = titulo;
        document.getElementById('obr-modal-cuerpo').innerHTML = html;
        document.getElementById('obr-modal').classList.add('active');
    },

    async cargar() {
        const r = await SGR.api('/api/obras' + (this.est.q ? '?q=' + encodeURIComponent(this.est.q) : ''));
        const tb = document.getElementById('obr-filas');
        if (!tb) return;
        if (!r || !r.success) {
            tb.innerHTML = `<tr><td colspan="5" class="text-center">${this.esc((r && r.message) || 'No se pudieron cargar las obras.')}</td></tr>`;
            return;
        }
        this.est.lista = r.data.obras;
        document.getElementById('obr-total').textContent = `${r.data.total} obra(s)`;
        tb.innerHTML = this.est.lista.map(o => `
            <tr>
                <td><strong>${this.esc(o.nombre)}</strong>${o.direccion ? `<br><small>${this.esc(o.direccion)}</small>` : ''}</td>
                <td>${this.esc(o.responsable || '—')}</td>
                <td>${o.horarios ? `<small>${this.esc(o.horarios)}</small>` : '<span class="badge badge-info">Sin restricción</span>'}</td>
                <td class="text-right">${Number(o.ordenesActivas)} / ${Number(o.ordenesTotal)}</td>
                <td class="ped-botones">
                    <button class="btn btn-sm" data-ver="${Number(o.id)}">Ver</button>
                    ${this.can('PUT') ? `<button class="btn btn-sm" data-editar="${Number(o.id)}">Editar</button>` : ''}
                    ${this.can('DELETE') ? `<button class="btn btn-sm btn-danger" data-baja="${Number(o.id)}">Baja</button>` : ''}
                </td>
            </tr>`).join('') || '<tr><td colspan="5" class="text-center">No hay obras que coincidan.</td></tr>';
    },

    // ---- Ficha ----
    async abrirFicha(id) {
        const r = await SGR.api('/api/obras?id=' + encodeURIComponent(id));
        if (!r || !r.success) { SGR.toast((r && r.message) || 'No se pudo abrir la obra.', 'error'); return; }
        const o = r.data;
        const fmt = iso => { const d = iso ? new Date(iso) : null; return d && !isNaN(d) ? d.toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }) : '—'; };
        const porDia = {};
        o.ventanas.forEach(v => { (porDia[v.dia] = porDia[v.dia] || []).push(`${v.desde}–${v.hasta}`); });
        const horarios = Object.keys(porDia).sort().map(d => `<li><strong>${this.esc(this.DIAS[d])}:</strong> ${this.esc(porDia[d].join(' y '))}</li>`).join('');
        this.abrirModal(o.nombre, `
            <div class="ped-grid-form">
                <div><small>Dirección</small><div>${this.esc(o.direccion || '—')}</div></div>
                <div><small>Responsable de recepción</small><div>${this.esc(o.responsable || '—')}</div></div>
            </div>
            <h4 style="margin-top:14px">Ventanas de entrega (horarios de recepción)</h4>
            ${horarios ? `<ul>${horarios}</ul>` : '<p class="ped-ayuda">Sin horarios definidos: se acepta cualquier ventana de entrega.</p>'}
            <h4 style="margin-top:14px">Órdenes (${Number(o.ordenesActivas)} en curso)</h4>
            <div class="table-container"><table>
                <thead><tr><th>N° orden</th><th>Proveedor</th><th>Ventana</th><th>Estado</th></tr></thead>
                <tbody>${o.ordenes.map(x => `<tr><td>${this.esc(x.numeroOC)}</td><td>${this.esc(x.proveedor)}</td><td><small>${this.esc(fmt(x.ventanaDesde))} → ${this.esc(fmt(x.ventanaHasta))}</small></td><td>${this.esc(x.estadoEtiqueta)}</td></tr>`).join('')
                    || '<tr><td colspan="4" class="text-center">Todavía no tiene órdenes.</td></tr>'}</tbody>
            </table></div>
            <div class="ped-botones" style="margin-top:12px">${this.can('PUT') ? `<button class="btn" data-editar="${Number(o.id)}">Editar</button>` : ''}<button class="btn" data-cerrar>Cerrar</button></div>`);
    },

    // ---- Alta / edición ----
    filaVentana(v = { dia: 1, desde: '08:00', hasta: '13:00' }) {
        const opts = this.DIAS.map((n, i) => i ? `<option value="${i}" ${Number(v.dia) === i ? 'selected' : ''}>${n}</option>` : '').join('');
        return `<tr class="obr-v">
            <td><select class="form-control obr-v-dia">${opts}</select></td>
            <td><input type="time" class="form-control obr-v-desde" value="${this.esc(v.desde)}"></td>
            <td><input type="time" class="form-control obr-v-hasta" value="${this.esc(v.hasta)}"></td>
            <td><button type="button" class="btn btn-sm btn-danger" data-quitar-v aria-label="Quitar horario">&times;</button></td></tr>`;
    },

    async abrirFormulario(id) {
        let o = { nombre: '', direccion: '', responsable: '', ventanas: [] };
        if (id) {
            const r = await SGR.api('/api/obras?id=' + encodeURIComponent(id));
            if (!r || !r.success) { SGR.toast((r && r.message) || 'No se pudo abrir la obra.', 'error'); return; }
            o = r.data;
        }
        this.est.editando = id || null;
        const v = x => this.esc(x ?? '');
        this.abrirModal(id ? 'Editar obra' : 'Nueva obra', `
            <div class="ped-grid-form">
                <div class="form-group"><label for="obr-nom">Nombre de la obra *</label><input id="obr-nom" class="form-control" maxlength="150" value="${v(o.nombre)}"></div>
                <div class="form-group"><label for="obr-resp">Responsable de recepción habitual</label><input id="obr-resp" class="form-control" maxlength="150" value="${v(o.responsable)}"></div>
            </div>
            <div class="form-group"><label for="obr-dir">Dirección</label><input id="obr-dir" class="form-control" maxlength="250" value="${v(o.direccion)}"></div>
            <div class="form-group"><label>Ventanas de entrega (cuándo recibe la obra)</label>
                <p class="ped-ayuda">Si no agrega horarios, la obra acepta cualquier ventana de entrega.</p>
                <div class="table-container"><table>
                    <thead><tr><th>Día</th><th>Desde</th><th>Hasta</th><th></th></tr></thead>
                    <tbody id="obr-vent">${(o.ventanas || []).map(x => this.filaVentana(x)).join('')}</tbody>
                </table></div>
                <div class="ped-botones" style="margin-top:6px">
                    <button type="button" class="btn btn-sm" id="obr-add">+ Agregar horario</button>
                    <button type="button" class="btn btn-sm" id="obr-habil">Lunes a viernes 08:00–17:00</button>
                </div>
            </div>
            <div id="obr-errores" class="ped-errores"></div>
            <div class="ped-botones"><button class="btn btn-primary" id="obr-guardar">${id ? 'Guardar cambios' : 'Crear obra'}</button><button class="btn" data-cerrar>Cancelar</button></div>`);
        const tb = document.getElementById('obr-vent');
        document.getElementById('obr-add').addEventListener('click', () => tb.insertAdjacentHTML('beforeend', this.filaVentana()));
        document.getElementById('obr-habil').addEventListener('click', () => {
            tb.innerHTML = [1, 2, 3, 4, 5].map(d => this.filaVentana({ dia: d, desde: '08:00', hasta: '17:00' })).join('');
        });
        tb.addEventListener('click', (e) => { const q = e.target.closest('[data-quitar-v]'); if (q) q.closest('tr').remove(); });
        document.getElementById('obr-guardar').addEventListener('click', () => this.guardar());
    },

    async guardar() {
        const val = id => document.getElementById(id).value.trim();
        const ventanas = [...document.querySelectorAll('#obr-vent .obr-v')].map(tr => ({
            dia: Number(tr.querySelector('.obr-v-dia').value),
            desde: tr.querySelector('.obr-v-desde').value, hasta: tr.querySelector('.obr-v-hasta').value,
        }));
        const body = { nombre: val('obr-nom'), responsable: val('obr-resp'), direccion: val('obr-dir'), ventanas };
        const id = this.est.editando;
        if (id) body.id = id;
        const btn = document.getElementById('obr-guardar');
        btn.disabled = true;
        const r = await SGR.api('/api/obras', { method: id ? 'PUT' : 'POST', body });
        btn.disabled = false;
        if (!r || !r.success) {
            const lista = r && r.errors ? Object.values(r.errors) : [];
            document.getElementById('obr-errores').innerHTML = `<strong>${this.esc((r && r.message) || 'No se pudo guardar.')}</strong>` + (lista.length ? `<ul>${lista.map(e => `<li>${this.esc(e)}</li>`).join('')}</ul>` : '');
            return;
        }
        SGR.toast(id ? 'Obra actualizada.' : 'Obra creada.', 'success');
        this.cerrar();
        this.cargar();
    },

    async darDeBaja(id) {
        const o = this.est.lista.find(x => x.id === id);
        if (!confirm(`¿Dar de baja la obra ${o ? o.nombre : ''}? Dejará de aparecer para nuevas órdenes.`)) return;
        const r = await SGR.api('/api/obras', { method: 'DELETE', body: { id } });
        if (r && r.success) { SGR.toast('Obra dada de baja.', 'success'); this.cargar(); }
        else SGR.toast((r && r.message) || 'No se pudo dar de baja.', 'error');
    },
};
