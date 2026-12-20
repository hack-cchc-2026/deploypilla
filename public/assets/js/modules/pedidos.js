/** ObraSync - Seguimiento de pedidos y retiros. */
'use strict';

const SGR_Pedidos = {
    RUTA: '/pedidos',
    timer: null,
    est: {
        filtros: { q: '', estado: '', riesgo: '', mios: false, activos: true },
        lista: [],
        detalle: null,
    },

    ESTADOS: {
        BORRADOR: 'Borrador', PENDIENTE_APROBACION: 'Pendiente de aprobación', RECHAZADA: 'Rechazada',
        DEVUELTA_EMISOR: 'Devuelta al emisor', APROBADA: 'Aprobada', EN_REVISION_ORIGEN: 'En revisión en origen',
        REVISION_CON_DIFERENCIAS: 'Revisión con diferencias', EN_PREPARACION: 'En preparación', EMPACADO: 'Empacado',
        LISTO_PARA_RETIRO: 'Listo para retiro', ENTREGADO_A_TRANSPORTISTA: 'Entregado al transportista',
        EN_RUTA: 'En ruta', REPROGRAMADO: 'Reprogramado', INCIDENCIA_RUTA: 'Incidencia en ruta',
        ENTREGADO_EN_DESTINO: 'Entregado en destino', EN_INSPECCION_RECEPCION: 'En inspección',
        RECEPCION_CONFORME: 'Recepción conforme', RECEPCION_PARCIAL: 'Recepción parcial',
        RECEPCION_RECHAZADA: 'Recepción rechazada', EN_DISPUTA_O_REPOSICION: 'En disputa / reposición',
        INGRESADO_A_BODEGA: 'Ingresado a bodega', EN_EJECUCION: 'En ejecución', CERRADA: 'Cerrada',
    },
    ROLES: {
        EMISOR: 'Comprador', APROBADOR: 'Aprobador', BODEGA_ORIGEN: 'Proveedor (bodega)',
        REPARTIDOR: 'Repartidor', RECEPCIONISTA: 'Recepcionista', SISTEMA: 'Sistema',
    },
    CANALES: { WEB: 'Web', API: 'API', CORREO: 'Correo', TELEGRAM: 'Telegram', AGENTE_IA: 'Asistente IA', SISTEMA: 'Sistema' },

    // ========================================================
    // UTILIDADES
    // ========================================================
    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        }[c]));
    },
    can(metodo) { return SGR.hasPermission(this.RUTA, metodo); },
    estado(e) { return this.ESTADOS[e] || e || ''; },
    rol(r) { return this.ROLES[r] || r || ''; },
    fmt(iso) {
        if (!iso) return '—';
        const d = new Date(iso);
        return isNaN(d) ? '—' : d.toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short', hourCycle: 'h23' });
    },
    claseRiesgo(r) { return { ATRASADO: 'badge-danger', EN_RIESGO: 'badge-warning', OK: 'badge-success' }[r] || 'badge-info'; },
    textoRiesgo(r) { return { ATRASADO: 'Atrasado', EN_RIESGO: 'En riesgo', OK: 'A tiempo' }[r] || r; },
    claseEstado(e) {
        if (e === 'RECHAZADA' || e === 'RECEPCION_RECHAZADA') return 'badge-danger';
        if (['INGRESADO_A_BODEGA', 'RECEPCION_CONFORME', 'APROBADA', 'CERRADA'].includes(e)) return 'badge-success';
        if (['EN_DISPUTA_O_REPOSICION', 'RECEPCION_PARCIAL', 'INCIDENCIA_RUTA', 'REPROGRAMADO', 'REVISION_CON_DIFERENCIAS', 'DEVUELTA_EMISOR'].includes(e)) return 'badge-warning';
        return 'badge-info';
    },

    abrirModal(id) { document.getElementById(id)?.classList.add('active'); },
    cerrarModal(id) {
        this.peticionDetalle = null;
        this.est.detalle = null;
        document.getElementById('ped-detalle-cuerpo')?.replaceChildren();
        document.getElementById(id)?.classList.remove('active');
    },
    modalAbierto() { return !!document.querySelector('#ped-root .modal-overlay.active'); },

    // ========================================================
    // CICLO DE VIDA
    // ========================================================
    async init() {
        if (this.timer) clearInterval(this.timer);
        this.est.detalle = null;
        this.render();
        this.bindEvents();
        this.pintarPanelLista();
        await this.cargarLista();

        this.timer = setInterval(() => {
            if (!document.getElementById('ped-root')) {
                clearInterval(this.timer);
                this.timer = null;
                return;
            }
            if (!this.modalAbierto()) this.cargarLista(true);
            else if (this.est.detalle) this.abrirDetalle(this.est.detalle.id, true);
        }, 20000);
    },

    render() {
        const el = document.getElementById('dynamic-content') || document.getElementById('app-content');
        el.innerHTML = `
        <div id="ped-root">
            <div class="card">
                <div class="card-header">
                    <h3>${SGR.getIcon('truck')} Pedidos</h3>
                    <small id="ped-conteo" aria-live="polite"></small>
                </div>
                <div class="card-body">
                    <div id="ped-panel"></div>
                </div>
            </div>

            <div class="modal-overlay" id="ped-modal-detalle">
                <div class="modal ped-modal-ancho">
                    <div class="modal-header">
                        <h3 id="ped-detalle-titulo">Pedido</h3>
                        <button class="modal-close" data-cerrar="ped-modal-detalle" aria-label="Cerrar">&times;</button>
                    </div>
                    <div class="modal-body" id="ped-detalle-cuerpo"></div>
                </div>
            </div>

        </div>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    bindEvents() {
        const root = document.getElementById('ped-root');
        root.addEventListener('click', e => {
            const cerrar = e.target.closest('[data-cerrar]');
            if (cerrar) { this.cerrarModal(cerrar.dataset.cerrar); return; }
            if (e.target.classList.contains('modal-overlay')) { this.cerrarModal(e.target.id); return; }

            const fila = e.target.closest('[data-ver]');
            if (fila) { this.abrirDetalle(Number(fila.dataset.ver)); return; }

        });
        root.addEventListener('keydown', e => {
            if (e.key === 'Escape') this.cerrarModal('ped-modal-detalle');
            if (e.target.matches('tr[data-ver]') && ['Enter', ' '].includes(e.key)) {
                e.preventDefault();
                e.target.click();
            }
        });
    },

    async cargarLista(silencioso = false) {
        const consulta = this.consulta = Symbol();
        const f = this.est.filtros;
        const qs = new URLSearchParams();
        if (f.q) qs.set('q', f.q);
        if (f.estado) qs.set('estado', f.estado);
        if (f.riesgo) qs.set('riesgo', f.riesgo);
        if (f.mios) qs.set('mios', '1');
        if (f.activos) qs.set('activos', '1');
        const r = await SGR.api('/api/pedidos?' + qs.toString());
        if (this.consulta !== consulta || !document.getElementById('ped-root')) return;
        if (!r || !r.success) {
            if (!silencioso) SGR.toast((r && r.message) || 'No se pudieron cargar los pedidos.', 'error');
            return;
        }
        this.est.lista = r.data.pedidos;
        this.pintarFilas(qs.toString() !== '');
    },

    pintarFilas(filtrado) {
        const filas = document.getElementById('ped-filas');
        const n = this.est.lista.length;
        document.getElementById('ped-conteo').textContent = `${n} ${n === 1 ? 'pedido' : 'pedidos'}`;
        const vacio = filtrado ? 'No hay pedidos que coincidan con los filtros.' : 'Aún no hay pedidos visibles.';
        filas.innerHTML = n ? this.est.lista.map(p => this.filaPedido(p)).join('')
            : `<tr><td colspan="9" class="text-center">${vacio}</td></tr>`;
    },

    pintarPanelLista() {
        const f = this.est.filtros;
        const opcionesEstado = ['<option value="">Todos los estados</option>']
            .concat(Object.entries(this.ESTADOS).map(([k, v]) =>
                `<option value="${k}" ${f.estado === k ? 'selected' : ''}>${this.esc(v)}</option>`)).join('');
        document.getElementById('ped-panel').innerHTML = `
            <div class="ped-filtros">
                <input type="search" id="ped-f-q" autocomplete="off" name="buscar-orden-compra" class="form-control" aria-label="Buscar OC, obra o proveedor" placeholder="Buscar OC, obra o proveedor" value="${this.esc(f.q)}" maxlength="60">
                <select id="ped-f-estado" aria-label="Estado del pedido" class="form-control">${opcionesEstado}</select>
                <select id="ped-f-riesgo" aria-label="Situación del pedido" class="form-control">
                    <option value="">Toda situación</option>
                    <option value="ATRASADO" ${f.riesgo === 'ATRASADO' ? 'selected' : ''}>Atrasados</option>
                    <option value="EN_RIESGO" ${f.riesgo === 'EN_RIESGO' ? 'selected' : ''}>En riesgo</option>
                    <option value="OK" ${f.riesgo === 'OK' ? 'selected' : ''}>A tiempo</option>
                </select>
                <label class="ped-check"><input type="checkbox" id="ped-f-mios" ${f.mios ? 'checked' : ''}> Pendientes de mi acción</label>
                <label class="ped-check"><input type="checkbox" id="ped-f-activos" ${f.activos ? 'checked' : ''}> Solo activos</label>
            </div>
            <div class="table-container">
                <table>
                    <thead><tr>
                        <th>Orden</th><th>Registro</th><th>Obra</th><th>Proveedor</th><th>Estado</th>
                        <th>Ventana de entrega</th><th>Hora estimada</th><th>Situación</th><th>Espera a</th>
                    </tr></thead>
                    <tbody id="ped-filas"></tbody>
                </table>
            </div>`;

        const recargar = () => this.cargarLista();
        let t = null;
        document.getElementById('ped-f-q').addEventListener('input', e => {
            this.est.filtros.q = e.target.value.trim();
            clearTimeout(t); t = setTimeout(recargar, 350);
        });
        document.getElementById('ped-f-estado').addEventListener('change', e => {
            f.estado = e.target.value;
            if (['RECHAZADA', 'INGRESADO_A_BODEGA', 'CERRADA'].includes(f.estado)) {
                document.getElementById('ped-f-activos').checked = f.activos = false;
            }
            recargar();
        });
        document.getElementById('ped-f-riesgo').addEventListener('change', e => { this.est.filtros.riesgo = e.target.value; recargar(); });
        document.getElementById('ped-f-mios').addEventListener('change', e => { this.est.filtros.mios = e.target.checked; recargar(); });
        document.getElementById('ped-f-activos').addEventListener('change', e => { this.est.filtros.activos = e.target.checked; recargar(); });
    },

    filaPedido(p) {
        const alerta = p.alertas.length ? p.alertas.map(a => a.mensaje).join(' · ') : '';
        const espera = p.siguienteActor.length ? p.siguienteActor.map(r => this.rol(r)).join(' / ') : '—';
        return `
        <tr class="ped-fila" data-ver="${Number(p.id)}" tabindex="0">
            <td><strong>${this.esc(p.numeroOC)}</strong>${p.tipo === 'RETIRO' ? `<br><small>Retiro de ${this.esc(p.numeroPadre)}</small>` : ''}${p.pendienteMio ? ' <span class="badge badge-info" title="Le toca actuar">Tu turno</span>' : ''}</td>
            <td><small>${this.esc(this.fmt(p.registro))}</small></td>
            <td>${this.esc(p.obra.nombre)}</td>
            <td>${this.esc(p.proveedor.nombre)}${p.proveedor.organizacion ? `<br><small>${this.esc(p.proveedor.organizacion)}</small>` : ''}</td>
            <td><span class="badge ${this.claseEstado(p.estado)}">${this.esc(this.estado(p.estado))}</span></td>
            <td><small>${this.esc(this.fmt(p.ventanaDesde))}<br>→ ${this.esc(this.fmt(p.ventanaHasta))}</small></td>
            <td><small>${this.esc(this.fmt(p.fechaEstimadaEntrega))}</small></td>
            <td><span class="badge ${this.claseRiesgo(p.riesgo)}" title="${this.esc(alerta)}">${this.esc(this.textoRiesgo(p.riesgo))}</span></td>
            <td><small>${this.esc(espera)}</small></td>
        </tr>`;
    },

    // ========================================================
    // DETALLE
    // ========================================================
    async abrirDetalle(id, refrescar = false) {
        const peticion = this.peticionDetalle = Symbol();
        const anterior = this.est.detalle;
        if (!refrescar) {
            this.est.detalle = null;
            document.getElementById('ped-url')?.remove();
        }
        const r = await SGR.api('/api/pedidos/detalle?seguimiento=1&id=' + encodeURIComponent(id));
        if (peticion !== this.peticionDetalle || !document.getElementById('ped-root')) return;
        if (!r || !r.success) {
            this.cerrarModal('ped-modal-detalle');
            SGR.toast((r && r.message) || 'No se pudo abrir el pedido.', 'error');
            return;
        }
        if (refrescar && JSON.stringify(anterior) === JSON.stringify(r.data)) return;
        this.est.detalle = r.data;
        this.pintarDetalle();
        this.abrirModal('ped-modal-detalle');
    },

    pintarDetalle() {
        const d = this.est.detalle;
        document.getElementById('ped-detalle-titulo').textContent = d.numeroOC;

        const alertas = d.alertas.length
            ? `<div class="ped-alertas">${d.alertas.map(a => `<div class="ped-alerta ${d.riesgo === 'ATRASADO' ? 'es-critica' : ''}">${SGR.getIcon('alert-triangle')} ${this.esc(a.mensaje)}</div>`).join('')}</div>` : '';

        const linea = d.eventos.map(e => `
            <li class="ped-tl-item">
                <div class="ped-tl-punto"></div>
                <div class="ped-tl-cuerpo">
                    <div class="ped-tl-titulo">
                        <span class="badge ${this.claseEstado(e.estadoNuevo)}">${this.esc(this.estado(e.estadoNuevo))}</span>
                        <small>${this.esc(this.fmt(e.fecha))}</small>
                    </div>
                    <div class="ped-tl-meta">${this.esc(e.actor)} · ${this.esc(this.rol(e.rol))} · ${this.esc(this.CANALES[e.canal] || e.canal)}${e.eta ? ` · Hora estimada ${this.esc(this.fmt(e.eta))}` : ''}</div>
                </div>
            </li>`).join('');

        document.getElementById('ped-detalle-cuerpo').innerHTML = `
            <div class="ped-cab">
                <span class="badge ${this.claseEstado(d.estado)}">${this.esc(this.estado(d.estado))}</span>
                <span class="badge ${this.claseRiesgo(d.riesgo)}">${this.esc(this.textoRiesgo(d.riesgo))}</span>
                ${d.siguienteActor.length ? `<small>Espera a: <strong>${this.esc(d.siguienteActor.map(r => this.rol(r)).join(' / '))}</strong></small>` : ''}
            </div>
            ${alertas}
            <div class="ped-grid">
                <div><small>Obra</small><div>${this.esc(d.obra.nombre)}</div></div>
                <div><small>Proveedor</small><div>${this.esc(d.proveedor.nombre)}${d.proveedor.organizacion ? ` · ${this.esc(d.proveedor.organizacion)}` : ''}</div></div>
                <div><small>Ventana de entrega</small><div>${this.esc(this.fmt(d.ventanaDesde))} → ${this.esc(this.fmt(d.ventanaHasta))}</div></div>
                <div><small>Hora estimada de entrega</small><div>${this.esc(this.fmt(d.fechaEstimadaEntrega))}</div></div>
                <div><small>Responsable de recepción</small><div>${this.esc(d.responsableRecepcion)}</div></div>
                ${d.transportista ? `<div><small>Transportista</small><div>${this.esc(d.transportista)}</div></div>` : ''}
                <div><small>Registro</small><div>${this.esc(this.fmt(d.registro))}</div></div>
            </div>
            ${d.relacionados.length ? `<h4 class="ped-sub">${d.tipo === 'RETIRO' ? 'Orden de compra' : 'Retiros'}</h4>
                <div class="ped-botones">${d.relacionados.map(r => `<button class="btn btn-sm" data-ver="${Number(r.id)}">
                    ${this.esc(r.numeroOC)} · ${this.esc(this.estado(r.estado))}</button>`).join('')}</div>` : ''}
            <div id="ped-url" aria-live="polite"></div>
            <h4 class="ped-sub">Historial del pedido</h4>
            <ol class="ped-tl">${linea}</ol>
        `;
        const etiqueta = {
            proveedor: 'Generar URL del proveedor',
            despacho: 'Generar URL de inicio de despacho',
            recepcion: 'Generar URL del recepcionista',
        }[d.destinoEtapa];
        if (etiqueta && this.can('POST')) {
            const boton = document.createElement('button');
            boton.className = 'btn btn-primary';
            boton.textContent = etiqueta;
            boton.onclick = () => this.generarUrl(d, boton);
            document.getElementById('ped-url').append(boton);
        }
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    async generarUrl(d, boton) {
        boton.disabled = true;
        const r = await SGR.api('/api/pedidos/enlace/etapa', {
            method: 'POST', body: { id: d.id, estado: d.estado },
        });
        if (!boton.isConnected || this.est.detalle !== d) return;
        if (!r?.success || r.data.destino !== d.destinoEtapa) {
            SGR.toast(r?.message || 'No se pudo generar la URL.', 'error');
            if ([403, 404, 409].includes(r?.httpStatus)) await this.abrirDetalle(d.id);
            else boton.disabled = false;
            return;
        }
        const url = new URL(r.data.url);
        if (!['https:', 'http:'].includes(url.protocol)) {
            SGR.toast('La URL no es válida.', 'error');
            boton.disabled = false;
            return;
        }
        const zona = boton.parentElement;
        zona.innerHTML = `<small>Enlace personal · Vigencia: ${Number(r.data.horas)} horas</small>
            <input class="form-control" aria-label="URL temporal" readonly>
            <div class="ped-botones">
                <button class="btn btn-primary">Copiar URL</button>
                <a class="btn" target="_blank" rel="noopener noreferrer">Abrir URL</a>
            </div>`;
        const campo = zona.querySelector('input');
        campo.value = zona.querySelector('a').href = url.href;
        zona.querySelector('button').onclick = async () => {
            try {
                await navigator.clipboard.writeText(campo.value);
                SGR.toast('URL copiada.', 'success');
            } catch {
                campo.focus();
                campo.select();
                SGR.toast('Copia la URL seleccionada manualmente.', 'info');
            }
        };
    },
};
