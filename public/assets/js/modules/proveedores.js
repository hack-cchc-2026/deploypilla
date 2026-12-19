/**
 * ObraSync - Módulo: Proveedores
 *
 * Listado, ficha, alta, edición y baja de proveedores. La ficha (rubro, condición de pago y plazo de entrega
 * habituales) la usan los agentes: el orquestador de órdenes de compra propone esos valores al armar una orden.
 */

'use strict';

const SGR_Proveedores = {
    RUTA: '/proveedores',
    est: { lista: [], puedeCrearAcceso: false, q: '', timer: null, editando: null },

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
        <div id="prv-root">
            <div class="card">
                <div class="card-header">
                    <h3>${SGR.getIcon('truck')} Proveedores</h3>
                    <div>${this.can('POST') ? `<button class="btn" id="prv-nuevo">${SGR.getIcon('plus')} Nuevo proveedor</button>` : ''}</div>
                </div>
                <div class="card-body">
                    <p class="ped-ayuda">Aquí se administran los proveedores. Los agentes usan esta ficha: conocen su <strong>rubro</strong>,
                    proponen su <strong>condición de pago</strong> al armar una orden y avisan su <strong>plazo de entrega</strong> habitual.</p>
                    <div class="ped-filtros">
                        <input type="search" id="prv-q" class="form-control" placeholder="Buscar por nombre, empresa, RUT, correo o rubro" maxlength="60" style="min-width:300px">
                        <small id="prv-total" class="ped-ayuda"></small>
                    </div>
                    <div class="table-container"><table>
                        <thead><tr><th>Proveedor</th><th>RUT</th><th>Rubro</th><th>Contacto</th><th class="text-right">Pago</th><th class="text-right">Entrega</th><th class="text-right">Órdenes</th><th>Portal</th><th></th></tr></thead>
                        <tbody id="prv-filas"><tr><td colspan="9" class="text-center">Cargando…</td></tr></tbody>
                    </table></div>
                </div>
            </div>

            <div class="modal-overlay" id="prv-modal">
                <div class="modal modal-lg">
                    <div class="modal-header"><h3 id="prv-modal-titulo"></h3><button class="modal-close" data-cerrar aria-label="Cerrar">&times;</button></div>
                    <div class="modal-body" id="prv-modal-cuerpo"></div>
                </div>
            </div>
        </div>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
        const root = document.getElementById('prv-root');
        root.addEventListener('click', (e) => {
            if (e.target.closest('[data-cerrar]') || e.target.classList.contains('modal-overlay')) { this.cerrar(); return; }
            const ver = e.target.closest('[data-ver]');
            if (ver) { this.abrirFicha(Number(ver.dataset.ver)); return; }
            const edit = e.target.closest('[data-editar]');
            if (edit) { this.abrirFormulario(Number(edit.dataset.editar)); return; }
            const baja = e.target.closest('[data-baja]');
            if (baja) this.darDeBaja(Number(baja.dataset.baja));
        });
        document.getElementById('prv-nuevo')?.addEventListener('click', () => this.abrirFormulario(null));
        document.getElementById('prv-q').addEventListener('input', (e) => {
            clearTimeout(this.est.timer);
            this.est.timer = setTimeout(() => { this.est.q = e.target.value.trim(); this.cargar(); }, 300);
        });
    },

    cerrar() { document.getElementById('prv-modal')?.classList.remove('active'); },

    abrirModal(titulo, html) {
        document.getElementById('prv-modal-titulo').textContent = titulo;
        document.getElementById('prv-modal-cuerpo').innerHTML = html;
        document.getElementById('prv-modal').classList.add('active');
    },

    async cargar() {
        const r = await SGR.api('/api/proveedores' + (this.est.q ? '?q=' + encodeURIComponent(this.est.q) : ''));
        const tb = document.getElementById('prv-filas');
        if (!tb) return;
        if (!r || !r.success) {
            tb.innerHTML = `<tr><td colspan="9" class="text-center">${this.esc((r && r.message) || 'No se pudieron cargar los proveedores.')}</td></tr>`;
            return;
        }
        this.est.lista = r.data.proveedores;
        this.est.puedeCrearAcceso = !!r.data.puedeCrearAcceso;
        document.getElementById('prv-total').textContent = `${r.data.total} proveedor(es)`;
        const dias = v => v === null || v === undefined ? '—' : `${Number(v)} d`;
        tb.innerHTML = this.est.lista.map(p => `
            <tr>
                <td><strong>${this.esc(p.organizacion || p.nombre)}</strong>${p.organizacion && p.nombre ? `<br><small>${this.esc(p.nombre)}</small>` : ''}</td>
                <td>${this.esc(p.rut || '—')}</td>
                <td>${this.esc(p.rubro || '—')}</td>
                <td><small>${this.esc(p.email || 'sin correo')}${p.telefono ? '<br>' + this.esc(p.telefono) : ''}</small></td>
                <td class="text-right">${dias(p.condicionPagoDias)}</td>
                <td class="text-right">${dias(p.plazoEntregaDias)}</td>
                <td class="text-right">${Number(p.ordenesActivas)} / ${Number(p.ordenesTotal)}</td>
                <td>${p.conAcceso ? '<span class="badge badge-success">Con acceso</span>' : '<span class="badge badge-info">Sin acceso</span>'}</td>
                <td class="ped-botones">
                    <button class="btn btn-sm" data-ver="${Number(p.id)}">Ver</button>
                    ${this.can('PUT') ? `<button class="btn btn-sm" data-editar="${Number(p.id)}">Editar</button>` : ''}
                    ${this.can('DELETE') ? `<button class="btn btn-sm btn-danger" data-baja="${Number(p.id)}">Baja</button>` : ''}
                </td>
            </tr>`).join('') || '<tr><td colspan="9" class="text-center">No hay proveedores que coincidan.</td></tr>';
    },

    // ---- Ficha ----
    async abrirFicha(id) {
        const r = await SGR.api('/api/proveedores?id=' + encodeURIComponent(id));
        if (!r || !r.success) { SGR.toast((r && r.message) || 'No se pudo abrir la ficha.', 'error'); return; }
        const p = r.data;
        const dato = (t, v) => `<div><small>${t}</small><div>${v === null || v === undefined || v === '' ? '—' : this.esc(v)}</div></div>`;
        const dias = v => v === null || v === undefined ? null : `${Number(v)} días`;
        this.abrirModal(p.organizacion || p.nombre, `
            <div class="ped-grid-form">
                ${dato('Empresa', p.organizacion)}${dato('Contacto', p.nombre)}${dato('RUT', p.rut)}${dato('Rubro', p.rubro)}
                ${dato('Correo', p.email)}${dato('Teléfono', p.telefono)}${dato('Dirección', p.direccion)}
                ${dato('Condición de pago habitual', dias(p.condicionPagoDias))}${dato('Plazo de entrega habitual', dias(p.plazoEntregaDias))}
                ${dato('Acceso al portal', p.conAcceso ? 'Sí' + (p.usuarioEmail ? ' (' + p.usuarioEmail + ')' : '') : 'No')}
            </div>
            ${p.notas ? `<div class="form-group" style="margin-top:10px"><small>Notas</small><div>${this.esc(p.notas)}</div></div>` : ''}
            <h4 style="margin-top:14px">Órdenes (${Number(p.ordenesActivas)} en curso)</h4>
            <div class="table-container"><table>
                <thead><tr><th>N° orden</th><th>Obra</th><th>Estado</th></tr></thead>
                <tbody>${p.ordenes.map(o => `<tr><td>${this.esc(o.numeroOC)}</td><td>${this.esc(o.obra)}</td><td>${this.esc(o.estadoEtiqueta)}</td></tr>`).join('')
                    || '<tr><td colspan="3" class="text-center">Todavía no tiene órdenes.</td></tr>'}</tbody>
            </table></div>
            <div class="ped-botones" style="margin-top:12px">${this.can('PUT') ? `<button class="btn" data-editar="${Number(p.id)}">Editar</button>` : ''}<button class="btn" data-cerrar>Cerrar</button></div>`);
    },

    // ---- Alta / edición ----
    async abrirFormulario(id) {
        let p = { nombre: '', organizacion: '', email: '', rut: '', telefono: '', direccion: '', rubro: '', condicionPagoDias: null, plazoEntregaDias: null, notas: '' };
        if (id) {
            const r = await SGR.api('/api/proveedores?id=' + encodeURIComponent(id));
            if (!r || !r.success) { SGR.toast((r && r.message) || 'No se pudo abrir el proveedor.', 'error'); return; }
            p = r.data;
        }
        this.est.editando = id || null;
        const v = x => this.esc(x ?? '');
        const acceso = !id && this.est.puedeCrearAcceso
            ? `<div class="form-group"><label><input type="checkbox" id="prv-acceso"> Crear acceso al portal (usuario con clave temporal)</label><small class="ped-ayuda">Requiere correo. Solo lo puede hacer un administrador.</small></div>` : '';
        this.abrirModal(id ? 'Editar proveedor' : 'Nuevo proveedor', `
            <div class="ped-grid-form">
                <div class="form-group"><label for="prv-org">Empresa *</label><input id="prv-org" class="form-control" maxlength="150" value="${v(p.organizacion)}"></div>
                <div class="form-group"><label for="prv-nom">Nombre del contacto</label><input id="prv-nom" class="form-control" maxlength="150" value="${v(p.nombre !== p.organizacion ? p.nombre : '')}"></div>
                <div class="form-group"><label for="prv-rut">RUT</label><input id="prv-rut" class="form-control" maxlength="12" placeholder="12.345.678-5" value="${v(p.rut)}"></div>
                <div class="form-group"><label for="prv-rubro">Rubro</label><input id="prv-rubro" class="form-control" maxlength="150" placeholder="Ej.: cementos y áridos" value="${v(p.rubro)}"></div>
                <div class="form-group"><label for="prv-email">Correo</label><input type="email" id="prv-email" class="form-control" maxlength="254" value="${v(p.email)}"></div>
                <div class="form-group"><label for="prv-tel">Teléfono</label><input id="prv-tel" class="form-control" maxlength="30" value="${v(p.telefono)}"></div>
                <div class="form-group"><label for="prv-pago">Condición de pago habitual (días)</label><input type="number" id="prv-pago" class="form-control" min="0" max="365" step="1" value="${v(p.condicionPagoDias)}"></div>
                <div class="form-group"><label for="prv-entrega">Plazo de entrega habitual (días)</label><input type="number" id="prv-entrega" class="form-control" min="0" max="365" step="1" value="${v(p.plazoEntregaDias)}"></div>
            </div>
            <div class="form-group"><label for="prv-dir">Dirección</label><input id="prv-dir" class="form-control" maxlength="250" value="${v(p.direccion)}"></div>
            <div class="form-group"><label for="prv-notas">Notas</label><textarea id="prv-notas" class="form-control" rows="2" maxlength="1000">${v(p.notas)}</textarea></div>
            ${acceso}
            <div id="prv-errores" class="ped-errores"></div>
            <div class="ped-botones"><button class="btn btn-primary" id="prv-guardar">${id ? 'Guardar cambios' : 'Registrar proveedor'}</button><button class="btn" data-cerrar>Cancelar</button></div>
            <div id="prv-resultado"></div>`);
        document.getElementById('prv-guardar').addEventListener('click', () => this.guardar());
    },

    async guardar() {
        const val = id => document.getElementById(id).value.trim();
        const num = id => { const x = val(id); return x === '' ? null : Number(x); };
        const body = {
            organizacion: val('prv-org'), nombre: val('prv-nom'), rut: val('prv-rut'), rubro: val('prv-rubro'),
            email: val('prv-email'), telefono: val('prv-tel'), direccion: val('prv-dir'), notas: val('prv-notas'),
            condicionPagoDias: num('prv-pago'), plazoEntregaDias: num('prv-entrega'),
        };
        const id = this.est.editando;
        if (id) body.id = id;
        else body.crearAcceso = !!document.getElementById('prv-acceso')?.checked;
        const btn = document.getElementById('prv-guardar');
        btn.disabled = true;
        const r = await SGR.api('/api/proveedores', { method: id ? 'PUT' : 'POST', body });
        btn.disabled = false;
        const caja = document.getElementById('prv-errores');
        if (!r || !r.success) {
            const lista = r && r.errors ? Object.values(r.errors) : [];
            caja.innerHTML = `<strong>${this.esc((r && r.message) || 'No se pudo guardar.')}</strong>` + (lista.length ? `<ul>${lista.map(e => `<li>${this.esc(e)}</li>`).join('')}</ul>` : '');
            return;
        }
        caja.innerHTML = '';
        this.cargar();
        const d = r.data;
        if (!id && d.acceso) {
            // La clave temporal se muestra una sola vez y no se guarda en ningún registro
            btn.disabled = true;
            document.getElementById('prv-resultado').innerHTML = `
                <div class="ped-propuesta"><strong>✔ Proveedor registrado</strong>
                    <div>Usuario: <code>${this.esc(d.email)}</code></div>
                    <div>Clave temporal: <code id="prv-clave">${this.esc(d.passwordTemporal)}</code> <button class="btn btn-sm" id="prv-copiar">Copiar</button></div>
                    <small class="ped-ayuda">Se muestra una sola vez. Deberá cambiarla al ingresar.</small></div>`;
            document.getElementById('prv-copiar').addEventListener('click', async () => {
                try { await navigator.clipboard.writeText(document.getElementById('prv-clave').textContent); SGR.toast('Clave copiada.', 'success'); } catch { /* nada */ }
            });
            return;
        }
        SGR.toast(id ? 'Proveedor actualizado.' : 'Proveedor registrado.', 'success');
        this.cerrar();
    },

    async darDeBaja(id) {
        const p = this.est.lista.find(x => x.id === id);
        if (!confirm(`¿Dar de baja a ${p ? (p.organizacion || p.nombre) : 'este proveedor'}? Dejará de aparecer para nuevas órdenes.`)) return;
        const r = await SGR.api('/api/proveedores', { method: 'DELETE', body: { id } });
        if (r && r.success) {
            SGR.toast(r.data && r.data.cuentaPortalActiva ? 'Proveedor dado de baja. Su cuenta del portal sigue activa: desactívela en Usuarios.' : 'Proveedor dado de baja.', 'success');
            this.cargar();
        } else {
            SGR.toast((r && r.message) || 'No se pudo dar de baja.', 'error');
        }
    },
};
