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
            const cal = e.target.closest('[data-cal]');
            if (cal) { this.abrirCalendario(Number(cal.dataset.cal), null); return; }
            const nav = e.target.closest('[data-cal-nav]');
            if (nav) { this.navegarCalendario(nav.dataset.calNav); return; }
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
                <td>${o.horarios ? `<small>${this.esc(o.horarios)}</small>` : '<span class="badge badge-info">Sin restricción</span>'}
                    <br><small class="ped-ayuda">${o.capacidad ? 'Recibe ' + Number(o.capacidad) + ' a la vez, sin choques' : 'Sin control de choques'}</small></td>
                <td class="text-right">${Number(o.ordenesActivas)} / ${Number(o.ordenesTotal)}</td>
                <td class="ped-botones">
                    <button class="btn btn-sm" data-ver="${Number(o.id)}">Ver</button>
                    <button class="btn btn-sm" data-cal="${Number(o.id)}">${SGR.getIcon('calendar-days')} Calendario</button>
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
            <div class="ped-botones" style="margin-top:12px"><button class="btn" data-cal="${Number(o.id)}">${SGR.getIcon('calendar-days')} Calendario</button>${this.can('PUT') ? `<button class="btn" data-editar="${Number(o.id)}">Editar</button>` : ''}<button class="btn" data-cerrar>Cerrar</button></div>`);
    },

    // ---- Calendario de recepciones ----
    HORA_PX: 44,
    sumarDias(ymd, n) { const d = new Date(ymd + 'T12:00:00'); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); },
    mins(hhmm) { const [h, m] = hhmm.split(':').map(Number); return h * 60 + m; },

    async abrirCalendario(id, semana) {
        const q = '/api/obras/calendario?id=' + encodeURIComponent(id) + (semana ? '&semana=' + semana : '');
        const r = await SGR.api(q);
        if (!r || !r.success) { SGR.toast((r && r.message) || 'No se pudo abrir el calendario.', 'error'); return; }
        this.est.cal = r.data;
        this.pintarCalendario();
    },

    navegarCalendario(que) {
        const c = this.est.cal; if (!c) return;
        const hoy = new Date().toLocaleDateString('sv-SE');
        const semana = que === 'hoy' ? hoy : this.sumarDias(c.semana.inicio, que === 'sig' ? 7 : -7);
        this.abrirCalendario(c.obra.id, semana);
    },

    pintarCalendario() {
        const c = this.est.cal, PX = this.HORA_PX;
        const dias = [0, 1, 2, 3, 4, 5, 6].map(i => this.sumarDias(c.semana.inicio, i));
        const nombres = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
        // Rango horario visible: lo que cubren los horarios y las reservas (por defecto 07–19)
        let hIni = 7, hFin = 19;
        c.ventanas.forEach(v => { hIni = Math.min(hIni, Math.floor(this.mins(v.desde) / 60)); hFin = Math.max(hFin, Math.ceil(this.mins(v.hasta) / 60)); });
        c.reservas.forEach(x => { hIni = Math.min(hIni, Math.floor(this.mins(x.desde.slice(11, 16)) / 60)); hFin = Math.max(hFin, Math.ceil(this.mins(x.hasta.slice(11, 16)) / 60)); });
        const alto = (hFin - hIni) * PX;
        const hoy = new Date().toLocaleDateString('sv-SE');
        const top = hhmm => (this.mins(hhmm) - hIni * 60) / 60 * PX;

        const cols = dias.map((ymd, i) => {
            const rec = c.ventanas.filter(v => v.dia === i + 1).map(v => `<div class="cal-rec" title="Recepción ${this.esc(v.desde)}–${this.esc(v.hasta)}" style="top:${top(v.desde)}px;height:${top(v.hasta) - top(v.desde)}px"></div>`).join('');
            const del = c.reservas.filter(x => x.desde.slice(0, 10) === ymd).sort((a, b) => a.desde.localeCompare(b.desde));
            const carriles = [];
            const pos = del.map(x => {
                const ini = x.desde.slice(11, 16), fin = x.hasta.slice(11, 16);
                let k = carriles.findIndex(f => f <= ini);
                if (k < 0) { k = carriles.length; carriles.push(fin); } else carriles[k] = fin;
                return { x, ini, fin, k };
            });
            const n = Math.max(1, carriles.length);
            const bloques = pos.map(p => `<div class="cal-res" title="${this.esc(p.x.numeroOC)} · ${this.esc(p.x.proveedor)} · ${this.esc(p.x.estado)} · ${p.ini}–${p.fin}" style="top:${top(p.ini)}px;height:${Math.max(18, top(p.fin) - top(p.ini))}px;left:${p.k * 100 / n}%;width:${100 / n}%"><b>${this.esc(p.x.numeroOC)}</b>${this.esc(p.x.proveedor)}<br>${p.ini}–${p.fin}</div>`).join('');
            return `<div class="cal-dia" style="height:${alto}px;background-size:100% ${PX}px">${rec}${bloques}</div>`;
        });
        const cab = dias.map((ymd, i) => `<div class="cal-cab ${ymd === hoy ? 'hoy' : ''}">${nombres[i]}<small>${ymd.slice(8, 10)}/${ymd.slice(5, 7)}</small></div>`).join('');
        const horas = Array.from({ length: hFin - hIni + 1 }, (_, i) => `<span style="top:${i * PX}px">${String(hIni + i).padStart(2, '0')}:00</span>`).join('');
        const cap = c.obra.capacidad ? `Recibe ${Number(c.obra.capacidad)} a la vez: una orden no puede traslaparse con otras más allá de ese límite.` : 'Esta obra no controla choques (puede editarla para fijar una capacidad).';
        this.abrirModal('Calendario de recepciones · ' + c.obra.nombre, `
            <div class="cal-barra">
                <button class="btn btn-sm" data-cal-nav="ant">‹ Semana anterior</button>
                <button class="btn btn-sm" data-cal-nav="hoy">Hoy</button>
                <strong>${this.esc(c.semana.inicio.split('-').reverse().join('/'))} – ${this.esc(c.semana.fin.split('-').reverse().join('/'))}</strong>
                <button class="btn btn-sm" data-cal-nav="sig">Semana siguiente ›</button>
            </div>
            <div class="cal-leyenda"><span><i class="l-rec"></i>Horario de recepción</span><span><i class="l-res"></i>Recepción reservada por una orden</span><span>${this.esc(cap)}</span></div>
            <div class="cal"><div class="cal-cab"></div>${cab}<div class="cal-horas" style="height:${alto}px">${horas}</div>${cols.join('')}</div>
            ${c.reservas.length ? '' : '<div class="cal-vacio">No hay recepciones reservadas esta semana.</div>'}
            <div class="ped-botones" style="margin-top:12px"><button class="btn" data-cerrar>Cerrar</button></div>`);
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
        const [catalogo, ficha] = await Promise.all([
            SGR.api('/api/obras/recepcionistas'),
            id ? SGR.api('/api/obras?id=' + encodeURIComponent(id)) : null,
        ]);
        if (!catalogo?.success || !Array.isArray(catalogo.data)) {
            SGR.toast('No se pudo cargar la lista de recepcionistas. Vuelva a intentarlo.', 'error');
            return;
        }
        let o = { nombre: '', direccion: '', responsable: '', ventanas: [], capacidad: 1 };
        if (id) {
            if (!ficha?.success) { SGR.toast(ficha?.message || 'No se pudo abrir la obra.', 'error'); return; }
            o = ficha.data;
        }
        this.est.editando = id || null;
        const v = x => this.esc(x ?? '');
        this.abrirModal(id ? 'Editar obra' : 'Nueva obra', `
            <div class="ped-grid-form">
                <div class="form-group"><label for="obr-nom">Nombre de la obra *</label><input id="obr-nom" class="form-control" maxlength="150" value="${v(o.nombre)}"></div>
                <div class="form-group">
                    <label for="obr-resp">Responsable de recepción habitual</label>
                    <select id="obr-resp" class="form-control"><option value="">Sin asignar</option></select>
                    ${catalogo.data.length ? '' : '<small class="ped-ayuda">No hay recepcionistas activos disponibles.</small>'}
                </div>
            </div>
            <div class="form-group"><label for="obr-dir">Dirección</label><input id="obr-dir" class="form-control" maxlength="250" value="${v(o.direccion)}"></div>
            <div class="form-group"><label for="obr-cap">Recepciones simultáneas (evita choques entre pedidos)</label>
                <select id="obr-cap" class="form-control"><option value="">Sin control de choques</option>${[1, 2, 3, 4, 5, 6, 8, 10].map(n => `<option value="${n}" ${Number(o.capacidad) === n ? 'selected' : ''}>${n === 1 ? '1 (una recepción a la vez)' : n + ' a la vez'}</option>`).join('')}</select>
                <small class="ped-ayuda">Cada orden reserva su ventana de entrega en el calendario de la obra; si ya hay tantas recepciones como esta capacidad, la nueva se rechaza y se propone el próximo espacio libre.</small></div>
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
        const selector = document.getElementById('obr-resp');
        for (const u of catalogo.data) {
            const etiqueta = u.nombre === u.email ? u.email : `${u.nombre} · ${u.email}`;
            selector.add(new Option(etiqueta, u.id, false, u.id === o.idResponsableRecepcion));
        }
        if (id && o.responsable && !selector.value) {
            selector.add(new Option(`Conservar valor anterior: ${o.responsable}`, 'conservar', false, true));
        }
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
        const body = { nombre: val('obr-nom'), direccion: val('obr-dir'), ventanas, capacidad: val('obr-cap') === '' ? null : Number(val('obr-cap')) };
        const responsable = val('obr-resp');
        if (responsable !== 'conservar') body.idResponsableRecepcion = responsable || null;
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
