/**
 * ObraSync - Módulo: Guías de despacho
 *
 * Lista las guías de despacho que el proveedor envió por correo (registradas en
 * el flujo correo-ai) cuya OC asociada es visible para el usuario, y abre su
 * documento en formato estándar (/guias-despacho/documento?id=<idDocumentoCorreo>)
 * para revisarla o imprimirla como PDF con el navegador.
 */

'use strict';

const SGR_GuiasDespacho = {
    RUTA: '/guias-despacho',
    est: { lista: [], q: '', timer: null },

    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },

    async init() {
        this.render();
        await this.cargar();
    },

    render() {
        const el = document.getElementById('dynamic-content') || document.getElementById('app-content');
        el.innerHTML = `
        <div class="card">
            <div class="card-header"><h3>${SGR.getIcon('truck')} Guías de despacho</h3></div>
            <div class="card-body">
                <p class="ped-ayuda">Guías de despacho recibidas del proveedor por correo.
                Ábralas para revisarlas en formato estándar (folio, ítems, integridad del PDF)
                o <strong>imprimirlas / guardarlas como PDF</strong> para verificación en terreno.</p>
                <div class="ped-filtros">
                    <input type="search" id="gd-q" class="form-control" placeholder="Buscar por folio, OC, proveedor u obra" maxlength="60" style="min-width:300px">
                    <small id="gd-total" class="ped-ayuda"></small>
                </div>
                <div class="table-container"><table>
                    <thead><tr>
                        <th>Folio</th><th>Documento asociado</th><th>Proveedor</th><th>Obra</th>
                        <th>Remitente</th><th>Recibida</th><th></th>
                    </tr></thead>
                    <tbody id="gd-filas"><tr><td colspan="7" class="text-center">Cargando…</td></tr></tbody>
                </table></div>
            </div>
        </div>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
        document.getElementById('gd-q').addEventListener('input', (e) => {
            clearTimeout(this.est.timer);
            this.est.timer = setTimeout(() => { this.est.q = e.target.value.trim().toLowerCase(); this.renderFilas(); }, 300);
        });
        document.getElementById('gd-filas').addEventListener('click', (e) => {
            const doc = e.target.closest('[data-doc]');
            if (doc) window.open(`/guias-despacho/documento?id=${encodeURIComponent(doc.dataset.doc)}`, '_blank', 'noopener');
        });
    },

    async cargar() {
        const tbody = document.getElementById('gd-filas');
        const r = await SGR.api('/api/guias-despacho');
        if (!r || !r.success) {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center">${this.esc((r && r.message) || 'No se pudo cargar el listado.')}</td></tr>`;
            return;
        }
        this.est.lista = r.data.guias || [];
        this.renderFilas();
    },

    filtradas() {
        if (!this.est.q) return this.est.lista;
        return this.est.lista.filter(g =>
            [g.Folio, g.NumeroOC, g.NumeroPadre, g.ProveedorNombre, g.ObraNombre, g.Remitente]
                .some(v => String(v ?? '').toLowerCase().includes(this.est.q)));
    },

    fecha(v) {
        const d = v ? new Date(v) : null;
        if (!d || isNaN(d)) return '—';
        const f = n => String(n).padStart(2, '0');
        return `${f(d.getDate())}/${f(d.getMonth() + 1)}/${d.getFullYear()} ${f(d.getHours())}:${f(d.getMinutes())}`;
    },

    renderFilas() {
        const tbody = document.getElementById('gd-filas');
        const total = document.getElementById('gd-total');
        const lista = this.filtradas();
        if (!lista.length) {
            tbody.innerHTML = `<tr><td colspan="7" class="text-center">No hay guías de despacho visibles.</td></tr>`;
            total.textContent = '';
            return;
        }
        total.textContent = `${lista.length} guía(s)`;
        tbody.innerHTML = lista.map(g => `
            <tr>
                <td><strong>${this.esc(g.Folio)}</strong></td>
                <td>${this.esc(g.NumeroOC)}${g.NumeroPadre ? ` <small class="ped-ayuda">(OC ${this.esc(g.NumeroPadre)})</small>` : ''}
                    <span class="badge">${this.esc(g.EstadoActual)}</span></td>
                <td>${this.esc(g.ProveedorNombre)}</td>
                <td>${this.esc(g.ObraNombre)}</td>
                <td>${this.esc(g.Remitente)}</td>
                <td>${this.esc(this.fecha(g.FechaCorreo))}</td>
                <td class="text-right">
                    <button class="btn btn-sm" data-doc="${g.IdDocumentoCorreo}" title="Revisar documento en formato estándar">
                        ${SGR.getIcon('file-text')} Documento
                    </button>
                </td>
            </tr>`).join('');
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },
};
