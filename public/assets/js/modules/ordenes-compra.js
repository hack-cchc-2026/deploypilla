/**
 * ObraSync - Módulo: Órdenes de compra
 *
 * Emite órdenes de compra con el estándar mínimo (ventana de entrega, responsable
 * de recepción y plazo de pago; la validación real la hace el servidor, igual que en
 * Pedidos), lista las visibles para el usuario y abre el documento imprimible
 * (/ordenes-compra/documento?id=<id>) para imprimir o guardar como PDF.
 */

'use strict';

const SGR_OrdenesCompra = {
    RUTA: '/ordenes-compra',
    est: { lista: [], q: '', timer: null, cat: { obras: [], proveedores: [], permisos: { crear: false } } },

    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },
    can(m) { return SGR.hasPermission(this.RUTA, m); },
    aIso(valor) {
        if (!valor) return null;
        const d = new Date(valor);
        return isNaN(d) ? null : d.toISOString();
    },

    async init() {
        this.render();
        await Promise.all([this.cargar(), this.cargarCatalogos()]);
        this.pintarBotonCrear();
    },

    render() {
        const el = document.getElementById('dynamic-content') || document.getElementById('app-content');
        el.innerHTML = `
        <div id="oc-root">
            <div class="card">
                <div class="card-header">
                    <h3>${SGR.getIcon('file-text')} Órdenes de compra</h3>
                    <div id="oc-acciones"></div>
                </div>
                <div class="card-body">
                    <p class="ped-ayuda">Emita la orden con el estándar mínimo de la construcción
                    (ventana de entrega, responsable de recepción y plazo de pago) y obtenga su documento
                    para <strong>imprimir o guardar como PDF</strong> con el navegador.</p>
                    <div class="ped-filtros">
                        <input type="search" id="oc-q" class="form-control" placeholder="Buscar por número, obra o proveedor" maxlength="60" style="min-width:300px">
                        <small id="oc-total" class="ped-ayuda"></small>
                    </div>
                    <div class="table-container"><table>
                        <thead><tr>
                            <th>N° OC</th><th>Obra</th><th>Proveedor</th><th>Estado</th>
                            <th>Ventana de entrega</th><th>Recibe</th><th class="text-right">Plazo pago</th><th></th>
                        </tr></thead>
                        <tbody id="oc-filas"><tr><td colspan="8" class="text-center">Cargando…</td></tr></tbody>
                    </table></div>
                </div>
            </div>

            <div class="modal-overlay" id="oc-modal">
                <div class="modal modal-lg">
                    <div class="modal-header"><h3>Nueva orden de compra</h3><button class="modal-close" data-cerrar aria-label="Cerrar">&times;</button></div>
                    <div class="modal-body" id="oc-f-cuerpo"></div>
                    <div class="modal-footer">
                        <button class="btn" data-cerrar>Cancelar</button>
                        <button class="btn btn-primary" id="oc-f-guardar">Emitir orden</button>
                    </div>
                </div>
            </div>
        </div>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
        document.getElementById('oc-q').addEventListener('input', (e) => {
            clearTimeout(this.est.timer);
            this.est.timer = setTimeout(() => { this.est.q = e.target.value.trim(); this.cargar(); }, 300);
        });
        document.getElementById('oc-filas').addEventListener('click', (e) => {
            const doc = e.target.closest('[data-doc]');
            if (doc) window.open(`/ordenes-compra/documento?id=${encodeURIComponent(doc.dataset.doc)}`, '_blank', 'noopener');
        });
        document.getElementById('oc-root').addEventListener('click', (e) => {
            if (e.target.closest('[data-cerrar]') || e.target.id === 'oc-modal') this.cerrarModal();
        });
        document.getElementById('oc-f-guardar').addEventListener('click', () => this.guardarOc());
    },

    pintarBotonCrear() {
        const caja = document.getElementById('oc-acciones');
        if (this.can('POST') && this.est.cat.permisos.crear) {
            caja.innerHTML = `<button class="btn" id="oc-nueva">${SGR.getIcon('plus')} Nueva orden de compra</button>`;
            document.getElementById('oc-nueva').addEventListener('click', () => this.abrirFormulario());
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }
    },

    async cargar() {
        const tbody = document.getElementById('oc-filas');
        const r = await SGR.api('/api/ordenes-compra' + (this.est.q ? '?q=' + encodeURIComponent(this.est.q) : ''));
        if (!r || !r.success) {
            tbody.innerHTML = `<tr><td colspan="8" class="text-center">${this.esc((r && r.message) || 'No se pudo cargar el listado.')}</td></tr>`;
            return;
        }
        this.est.lista = r.data.ordenes || [];
        this.renderFilas();
    },

    async cargarCatalogos() {
        const r = await SGR.api('/api/ordenes-compra/catalogos');
        if (r && r.success) this.est.cat = r.data;
    },

    renderFilas() {
        const tbody = document.getElementById('oc-filas');
        const total = document.getElementById('oc-total');
        if (!this.est.lista.length) {
            tbody.innerHTML = `<tr><td colspan="8" class="text-center">No hay órdenes de compra visibles.</td></tr>`;
            total.textContent = '';
            return;
        }
        total.textContent = `${this.est.lista.length} orden(es)`;
        tbody.innerHTML = this.est.lista.map(o => `
            <tr>
                <td><strong>${this.esc(o.numeroOC)}</strong></td>
                <td>${this.esc(o.obra?.nombre)}</td>
                <td>${this.esc(o.proveedor?.organizacion || o.proveedor?.nombre)}</td>
                <td><span class="badge">${this.esc(o.estado)}</span></td>
                <td>${this.esc(this.ventana(o))}</td>
                <td>${this.esc(o.responsableRecepcion)}</td>
                <td class="text-right">${this.esc(o.plazoPagoDias)} días</td>
                <td class="text-right">
                    <button class="btn btn-sm" data-doc="${o.id}" title="Abrir documento imprimible">
                        ${SGR.getIcon('file-text')} Documento
                    </button>
                </td>
            </tr>`).join('');
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    ventana(o) {
        const fmt = (iso) => {
            if (!iso) return '—';
            const d = new Date(iso);
            if (isNaN(d)) return '—';
            const f = (n) => String(n).padStart(2, '0');
            return `${f(d.getDate())}/${f(d.getMonth() + 1)} ${f(d.getHours())}:${f(d.getMinutes())}`;
        };
        return `${fmt(o.ventanaDesde)} – ${fmt(o.ventanaHasta)}`;
    },

    // ========================================================
    // EMISIÓN (estándar mínimo: ventana, responsable, plazo de pago)
    // ========================================================
    cerrarModal() { document.getElementById('oc-modal')?.classList.remove('active'); },
    abrirModal() { document.getElementById('oc-modal')?.classList.add('active'); },

    abrirFormulario() {
        const c = this.est.cat;
        const sel = (lista, vacio) => `<option value="">${vacio}</option>` +
            lista.map(x => `<option value="${Number(x.id)}">${this.esc(x.nombre)}${x.organizacion ? ' · ' + this.esc(x.organizacion) : ''}</option>`).join('');

        document.getElementById('oc-f-cuerpo').innerHTML = `
            <p class="ped-ayuda">Estándar mínimo de una orden: fecha y <strong>ventana de entrega</strong>, <strong>responsable</strong> de la recepción y <strong>plazo de pago</strong> explícitos.</p>
            <div class="ped-grid-form">
                <div class="form-group"><label for="oc-f-numero">N° de orden (opcional)</label><input type="text" id="oc-f-numero" class="form-control" maxlength="50" placeholder="Se genera automáticamente"></div>
                <div class="form-group"><label for="oc-f-obra">Obra de destino *</label>
                    <select id="oc-f-obra" class="form-control">${sel(c.obras, 'Seleccione...')}</select>
                    <div class="ped-obra-nueva"><input type="text" id="oc-f-obra-nueva" class="form-control" maxlength="150" placeholder="o cree una obra nueva"><button type="button" class="btn btn-sm" id="oc-f-obra-crear">Crear</button></div>
                    <small class="ped-ayuda" id="oc-f-obra-hint"></small>
                </div>
                <div class="form-group"><label for="oc-f-prov">Proveedor *</label>
                    <select id="oc-f-prov" class="form-control">${sel(c.proveedores, 'Seleccione...')}</select></div>
                <div class="form-group"><label for="oc-f-desde">Ventana de entrega: desde *</label>
                    <input type="datetime-local" id="oc-f-desde" class="form-control"></div>
                <div class="form-group"><label for="oc-f-hasta">Ventana de entrega: hasta *</label>
                    <input type="datetime-local" id="oc-f-hasta" class="form-control"></div>
                <div class="form-group"><label for="oc-f-resp">Responsable de la recepción en obra *</label>
                    <input type="text" id="oc-f-resp" class="form-control" maxlength="150"></div>
                <div class="form-group"><label for="oc-f-pago">Plazo de pago (días) *</label>
                    <input type="number" id="oc-f-pago" class="form-control" min="0" max="365" step="1" value="30"></div>
            </div>
            <div class="form-group"><label for="oc-f-obs">Observaciones</label>
                <textarea id="oc-f-obs" class="form-control" rows="2" maxlength="1000"></textarea></div>
            <div class="form-group"><label>Líneas *</label>
                <div class="table-container"><table>
                    <thead><tr><th>SKU</th><th>Descripción</th><th>Cantidad</th><th></th></tr></thead>
                    <tbody id="oc-f-items"></tbody>
                </table></div>
                <button type="button" class="btn btn-sm" id="oc-f-add">+ Agregar línea</button>
            </div>
            <div class="ped-errores" id="oc-f-errores" role="alert"></div>`;

        this.agregarLinea({ sku: '', descripcion: '', cantidad: '' });
        document.getElementById('oc-f-add').addEventListener('click', () => this.agregarLinea({ sku: '', descripcion: '', cantidad: '' }));
        document.getElementById('oc-f-obra-crear').addEventListener('click', () => this.crearObra());
        // Horarios de recepción de la obra elegida y su responsable habitual
        document.getElementById('oc-f-obra').addEventListener('change', () => {
            const o = this.est.cat.obras.find(x => Number(x.id) === Number(document.getElementById('oc-f-obra').value));
            document.getElementById('oc-f-obra-hint').textContent =
                o ? (o.horarios ? 'La obra recibe: ' + o.horarios + '.' : 'La obra no tiene horarios de recepción definidos: cualquier ventana es válida.') : '';
            const resp = document.getElementById('oc-f-resp');
            if (o && o.responsable && !resp.value.trim()) resp.value = o.responsable;
        });
        // Al elegir proveedor se propone su condición de pago habitual (se puede cambiar)
        document.getElementById('oc-f-prov').addEventListener('change', (ev) => {
            const p = this.est.cat.proveedores.find(x => Number(x.id) === Number(ev.target.value));
            if (p && p.condicionPagoDias !== null && p.condicionPagoDias !== undefined) {
                document.getElementById('oc-f-pago').value = p.condicionPagoDias;
                SGR.toast(`Plazo de pago habitual de ${p.organizacion || p.nombre}: ${p.condicionPagoDias} días.`, 'info');
            }
        });
        document.getElementById('oc-f-items').addEventListener('click', e => {
            const quitar = e.target.closest('[data-quitar]');
            if (quitar && document.querySelectorAll('#oc-f-items tr').length > 1) quitar.closest('tr').remove();
        });
        this.abrirModal();
    },

    agregarLinea(i) {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><input type="text" class="form-control oc-sku" maxlength="50" value="${this.esc(i.sku)}"></td>
            <td><input type="text" class="form-control oc-desc" maxlength="200" value="${this.esc(i.descripcion)}"></td>
            <td><input type="number" class="form-control oc-cant" min="0.01" step="0.01" value="${this.esc(i.cantidad)}"></td>
            <td><button type="button" class="btn btn-sm btn-danger" data-quitar aria-label="Quitar línea">&times;</button></td>`;
        document.getElementById('oc-f-items').appendChild(tr);
    },

    async crearObra() {
        const campo = document.getElementById('oc-f-obra-nueva');
        const nombre = campo.value.trim();
        if (!nombre) return;
        const r = await SGR.api('/api/pedidos/obras', { method: 'POST', body: { nombre } });
        if (r && r.success) {
            await this.cargarCatalogos();
            const sel = document.getElementById('oc-f-obra');
            sel.innerHTML = '<option value="">Seleccione...</option>' + this.est.cat.obras.map(o =>
                `<option value="${Number(o.id)}" ${Number(o.id) === Number(r.data.id) ? 'selected' : ''}>${this.esc(o.nombre)}</option>`).join('');
            campo.value = '';
            SGR.toast('Obra creada.', 'success');
        } else {
            SGR.toast((r && r.message) || 'No se pudo crear la obra.', 'error');
        }
    },

    async guardarOc() {
        const v = id => document.getElementById(id)?.value ?? '';
        const body = {
            idObra: v('oc-f-obra'), idProveedor: v('oc-f-prov'),
            ventanaDesde: this.aIso(v('oc-f-desde')), ventanaHasta: this.aIso(v('oc-f-hasta')),
            responsableRecepcion: v('oc-f-resp').trim(), plazoPagoDias: v('oc-f-pago'),
            observaciones: v('oc-f-obs').trim(),
            items: [...document.querySelectorAll('#oc-f-items tr')].map(tr => ({
                sku: tr.querySelector('.oc-sku').value.trim(),
                descripcion: tr.querySelector('.oc-desc').value.trim(),
                cantidad: tr.querySelector('.oc-cant').value,
            })),
        };
        const numero = v('oc-f-numero').trim();
        if (numero) body.numeroOC = numero;

        const btn = document.getElementById('oc-f-guardar');
        btn.disabled = true;
        const r = await SGR.api('/api/ordenes-compra', { method: 'POST', body });
        btn.disabled = false;

        if (r && r.success) {
            SGR.toast(`Orden ${r.data.numeroOC} creada en borrador.`, 'success');
            this.cerrarModal();
            await this.cargar();
            window.open(`/ordenes-compra/documento?id=${encodeURIComponent(r.data.id)}`, '_blank', 'noopener');
        } else {
            const lista = r && r.errors ? Object.values(r.errors) : [];
            document.getElementById('oc-f-errores').innerHTML =
                `<strong>${this.esc((r && r.message) || 'No se pudo emitir la orden.')}</strong>` +
                (lista.length ? `<ul>${lista.map(e => `<li>${this.esc(e)}</li>`).join('')}</ul>` : '');
        }
    },
};
