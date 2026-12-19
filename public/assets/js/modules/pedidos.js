/**
 * ObraSync - Módulo: Pedidos (trazabilidad de órdenes de compra en tiempo real)
 *
 * - Lista de pedidos con semáforo (A tiempo / En riesgo / Atrasado) y "pendientes de mi acción".
 * - Detalle con línea de tiempo inmutable, cantidades por ítem y acciones según el rol del usuario.
 * - Nueva orden de compra con el estándar mínimo (ventana de entrega, responsable, plazo de pago).
 * - Asistente de IA: convierte un mensaje en texto libre en una PROPUESTA; la confirma una persona.
 * - Indicadores de cumplimiento por proveedor y por obra.
 *
 * El servidor decide qué puede hacer cada usuario; este módulo solo muestra lo que el servidor permite.
 */

'use strict';

const SGR_Pedidos = {
    RUTA: '/pedidos',
    timer: null,
    est: {
        tab: 'pedidos',
        cat: { obras: [], proveedores: [], repartidores: [], permisos: { crear: false, actores: [] }, asistente: false },
        filtros: { q: '', estado: '', riesgo: '', mios: false, activos: true },
        lista: [],
        resumen: {},
        detalle: null,
        propuesta: null,   // propuesta del asistente en curso (para marcar el canal al confirmar)
        edicion: null,     // id de la orden que se edita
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
        return isNaN(d) ? '—' : d.toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' });
    },
    /** ISO con zona → valor para <input type="datetime-local"> (hora local del navegador). */
    aInput(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        if (isNaN(d)) return '';
        const p = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
    },
    /** Valor de <input type="datetime-local"> → ISO-8601 UTC (sin ambigüedad de zona). */
    aIso(valor) {
        if (!valor) return null;
        const d = new Date(valor);
        return isNaN(d) ? null : d.toISOString();
    },
    num(v) { return v === null || v === undefined ? '—' : String(Number(v)); },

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
        if (id === 'ped-modal-prov') this.cerrarProveedorVoz();
        document.getElementById(id)?.classList.remove('active');
    },
    modalAbierto() { return !!document.querySelector('#ped-root .modal-overlay.active'); },

    // ========================================================
    // CICLO DE VIDA
    // ========================================================
    async init() {
        if (this.timer) clearInterval(this.timer);
        this.est.tab = 'pedidos';
        this.est.detalle = null;
        this.render();
        this.bindEvents();
        await this.cargarCatalogos();
        this.pintarAcciones();
        await this.cargarLista();

        this.timer = setInterval(() => {
            if (!document.getElementById('ped-root')) {
                clearInterval(this.timer);
                this.timer = null;
                return;
            }
            if (this.est.tab === 'pedidos' && !this.modalAbierto()) this.cargarLista(true);
        }, 20000);
    },

    async cargarCatalogos() {
        const r = await SGR.api('/api/pedidos/catalogos');
        if (r && r.success) this.est.cat = r.data;
    },

    // ========================================================
    // RENDER BASE
    // ========================================================
    render() {
        const el = document.getElementById('dynamic-content') || document.getElementById('app-content');
        el.innerHTML = `
        <div id="ped-root">
            <div class="stat-cards" id="ped-kpis"></div>

            <div class="card">
                <div class="card-header">
                    <h3>${SGR.getIcon('truck')} Pedidos</h3>
                    <div class="ped-acciones" id="ped-acciones-cab"></div>
                </div>
                <div class="card-body">
                    <div class="nav-tabs">
                        <button class="nav-tab active" data-tab="pedidos">${SGR.getIcon('truck')} Pedidos</button>
                        <button class="nav-tab" data-tab="indicadores">${SGR.getIcon('bar-chart-3')} Indicadores</button>
                    </div>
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

            <div class="modal-overlay" id="ped-modal-oc">
                <div class="modal ped-modal-ancho">
                    <div class="modal-header">
                        <h3 id="ped-oc-titulo">Nueva orden de compra</h3>
                        <button class="modal-close" data-cerrar="ped-modal-oc" aria-label="Cerrar">&times;</button>
                    </div>
                    <div class="modal-body" id="ped-oc-cuerpo"></div>
                    <div class="modal-footer">
                        <button class="btn" data-cerrar="ped-modal-oc">Cancelar</button>
                        <button class="btn btn-primary" id="ped-oc-guardar">Guardar borrador</button>
                    </div>
                </div>
            </div>

            <div class="modal-overlay" id="ped-modal-prov">
                <div class="modal ped-modal-ancho">
                    <div class="modal-header">
                        <h3>${SGR.getIcon('mic')} Agregar proveedor por voz</h3>
                        <button class="modal-close" data-cerrar="ped-modal-prov" aria-label="Cerrar">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="msj-mensajes portal-mensajes" id="ped-prov-msgs" aria-live="polite"></div>
                        <div id="ped-prov-propuesta"></div>
                        <div class="ped-voz-estado" id="ped-prov-estado" aria-live="polite"></div>
                        <div class="ped-prov-entrada">
                            <textarea id="ped-prov-texto" class="form-control" rows="2" maxlength="1500" placeholder="Escriba o use el micrófono…"></textarea>
                            <button class="btn" id="ped-prov-mic" title="Hablar">${SGR.getIcon('mic')} Hablar</button>
                            <button class="btn" id="ped-prov-enviar">${SGR.getIcon('send')} Enviar</button>
                        </div>
                        <div class="ped-botones" style="margin-top:8px"><button class="btn" id="ped-prov-voz">${SGR.getIcon('volume-2')} Conversar por voz</button></div>
                    </div>
                </div>
            </div>

            <div class="modal-overlay" id="ped-modal-ia">
                <div class="modal ped-modal-ancho">
                    <div class="modal-header">
                        <h3>${SGR.getIcon('sparkles')} Registrar novedad con el asistente</h3>
                        <button class="modal-close" data-cerrar="ped-modal-ia" aria-label="Cerrar">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p class="ped-ayuda">Escriba la novedad como la diría por mensaje (por ejemplo: <em>"Recibí 8 cajas de la OC-2026-00012, faltan 2"</em> o
                        <em>"Llego el martes a las 15:00"</em>). El asistente prepara una <strong>propuesta</strong>; nada se registra hasta que usted la revise y confirme.</p>
                        <div class="form-group">
                            <textarea id="ped-ia-texto" class="form-control" rows="4" maxlength="1500" placeholder="Escriba aquí la novedad..."></textarea>
                        </div>
                        <div id="ped-ia-resultado"></div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn" data-cerrar="ped-modal-ia">Cerrar</button>
                        <button class="btn btn-primary" id="ped-ia-enviar">Interpretar</button>
                    </div>
                </div>
            </div>
        </div>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    pintarAcciones() {
        const cab = document.getElementById('ped-acciones-cab');
        if (!cab) return;
        const b = [];
        if (this.est.cat.asistente && this.can('POST')) {
            b.push(`<button class="btn" id="ped-ia-abrir">${SGR.getIcon('sparkles')} Novedad con IA</button>`);
        }
        if (this.est.cat.asistente && this.est.cat.permisos.crear && this.can('POST')) {
            b.push(`<button class="btn" id="ped-prov-abrir">${SGR.getIcon('mic')} Agregar proveedor por voz</button>`);
        }
        if (this.est.cat.permisos.crear && this.can('POST')) {
            b.push(`<button class="btn" id="ped-nueva">${SGR.getIcon('plus')} Nueva orden de compra</button>`);
        }
        cab.innerHTML = b.join(' ');
        if (typeof lucide !== 'undefined') lucide.createIcons();
        document.getElementById('ped-ia-abrir')?.addEventListener('click', () => this.abrirAsistente());
        document.getElementById('ped-prov-abrir')?.addEventListener('click', () => this.abrirProveedorVoz());
        document.getElementById('ped-nueva')?.addEventListener('click', () => this.abrirFormularioOc(null));
    },

    bindEvents() {
        const root = document.getElementById('ped-root');
        root.addEventListener('click', e => {
            const cerrar = e.target.closest('[data-cerrar]');
            if (cerrar) { this.cerrarModal(cerrar.dataset.cerrar); return; }
            if (e.target.classList.contains('modal-overlay')) { this.cerrarModal(e.target.id); return; }

            const tab = e.target.closest('.nav-tab');
            if (tab) { this.cambiarTab(tab.dataset.tab); return; }

            const fila = e.target.closest('[data-ver]');
            if (fila) { this.abrirDetalle(Number(fila.dataset.ver)); return; }

            const kpi = e.target.closest('[data-kpi]');
            if (kpi) { this.aplicarKpi(kpi.dataset.kpi); return; }

            const acc = e.target.closest('[data-accion]');
            if (acc) { this.mostrarAccion(acc.dataset.accion); return; }
        });
        document.getElementById('ped-oc-guardar').addEventListener('click', () => this.guardarOc());
        document.getElementById('ped-ia-enviar').addEventListener('click', () => this.interpretar());
        const enviarProv = () => { const t = document.getElementById('ped-prov-texto'); const v = t.value.trim(); if (v) { t.value = ''; this.provEntrada(v); } };
        document.getElementById('ped-prov-enviar').addEventListener('click', enviarProv);
        document.getElementById('ped-prov-texto').addEventListener('keydown', (ev) => { if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); enviarProv(); } });
        document.getElementById('ped-prov-mic').addEventListener('click', () => this.est.prov?.voz?.micro());
        document.getElementById('ped-prov-voz').addEventListener('click', () => this.provAlternarVoz());
    },

    cambiarTab(tab) {
        this.est.tab = tab;
        document.querySelectorAll('#ped-root .nav-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
        if (tab === 'indicadores') this.cargarIndicadores(); else this.pintarPanelLista();
    },

    // ========================================================
    // LISTA
    // ========================================================
    async cargarLista(silencioso = false) {
        const f = this.est.filtros;
        const qs = new URLSearchParams();
        if (f.q) qs.set('q', f.q);
        if (f.estado) qs.set('estado', f.estado);
        if (f.riesgo) qs.set('riesgo', f.riesgo);
        if (f.mios) qs.set('mios', '1');
        if (f.activos) qs.set('activos', '1');
        const r = await SGR.api('/api/pedidos?' + qs.toString());
        if (!r || !r.success) {
            if (!silencioso) SGR.toast((r && r.message) || 'No se pudieron cargar los pedidos.', 'error');
            return;
        }
        this.est.lista = r.data.pedidos;
        this.est.resumen = r.data.resumen;
        this.pintarKpis();
        if (this.est.tab === 'pedidos') this.pintarPanelLista();
    },

    pintarKpis() {
        const k = this.est.resumen || {};
        const tarjeta = (clave, icono, clase, valor, etiqueta) => `
            <div class="stat-card ped-kpi" data-kpi="${clave}" role="button" tabindex="0">
                <span class="stat-card-icon ${clase}">${SGR.getIcon(icono)}</span>
                <div><div class="stat-card-value">${this.esc(valor ?? 0)}</div><div class="stat-card-label">${etiqueta}</div></div>
            </div>`;
        document.getElementById('ped-kpis').innerHTML =
            tarjeta('activos', 'package', 'is-primary', k.activos, 'Pedidos activos') +
            tarjeta('mios', 'user-check', 'is-success', k.pendientesMios, 'Pendientes de mi acción') +
            tarjeta('EN_RIESGO', 'alert-triangle', 'is-warning', k.enRiesgo, 'En riesgo') +
            tarjeta('ATRASADO', 'clock', 'is-danger', k.atrasados, 'Atrasados') +
            tarjeta('disputa', 'scale', 'is-gray', k.enDisputa, 'En disputa / reposición');
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    aplicarKpi(clave) {
        const f = this.est.filtros;
        f.mios = false; f.riesgo = ''; f.estado = ''; f.activos = true;
        if (clave === 'mios') f.mios = true;
        else if (clave === 'EN_RIESGO' || clave === 'ATRASADO') f.riesgo = clave;
        else if (clave === 'disputa') f.estado = 'EN_DISPUTA_O_REPOSICION';
        this.cambiarTab('pedidos');
        this.cargarLista();
    },

    pintarPanelLista() {
        const f = this.est.filtros;
        const opcionesEstado = ['<option value="">Todos los estados</option>']
            .concat(Object.entries(this.ESTADOS).map(([k, v]) =>
                `<option value="${k}" ${f.estado === k ? 'selected' : ''}>${this.esc(v)}</option>`)).join('');
        const filas = this.est.lista.map(p => this.filaPedido(p)).join('');

        document.getElementById('ped-panel').innerHTML = `
            <div class="ped-filtros">
                <input type="search" id="ped-f-q" autocomplete="off" name="buscar-orden-compra" class="form-control" placeholder="Buscar OC, obra o proveedor" value="${this.esc(f.q)}" maxlength="60">
                <select id="ped-f-estado" class="form-control">${opcionesEstado}</select>
                <select id="ped-f-riesgo" class="form-control">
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
                        <th>Orden</th><th>Obra</th><th>Proveedor</th><th>Estado</th>
                        <th>Ventana de entrega</th><th>Hora estimada</th><th>Situación</th><th>Espera a</th>
                    </tr></thead>
                    <tbody>${filas || '<tr><td colspan="8" class="text-center">No hay pedidos para mostrar.</td></tr>'}</tbody>
                </table>
            </div>`;

        const recargar = () => this.cargarLista();
        let t = null;
        document.getElementById('ped-f-q').addEventListener('input', e => {
            this.est.filtros.q = e.target.value.trim();
            clearTimeout(t); t = setTimeout(recargar, 350);
        });
        document.getElementById('ped-f-estado').addEventListener('change', e => { this.est.filtros.estado = e.target.value; recargar(); });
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
            <td>${this.esc(p.obra.nombre)}</td>
            <td>${this.esc(p.proveedor.nombre)}${p.proveedor.organizacion ? `<br><small>${this.esc(p.proveedor.organizacion)}</small>` : ''}</td>
            <td><span class="badge ${this.claseEstado(p.estado)}">${this.esc(this.estado(p.estado))}</span></td>
            <td><small>${this.esc(this.fmt(p.ventanaDesde))}<br>→ ${this.esc(this.fmt(p.ventanaHasta))}</small></td>
            <td><small>${this.esc(this.fmt(p.fechaEstimadaEntrega))}</small></td>
            <td><span class="badge ${this.claseRiesgo(p.riesgo)}" title="${this.esc(alerta)}">${this.textoRiesgo(p.riesgo)}</span></td>
            <td><small>${this.esc(espera)}</small></td>
        </tr>`;
    },

    // ========================================================
    // DETALLE
    // ========================================================
    async abrirDetalle(id, propuesta = null) {
        const r = await SGR.api('/api/pedidos/detalle?id=' + encodeURIComponent(id));
        if (!r || !r.success) {
            SGR.toast((r && r.message) || 'No se pudo abrir el pedido.', 'error');
            return;
        }
        this.est.detalle = r.data;
        this.est.propuesta = propuesta;
        this.pintarDetalle();
        this.abrirModal('ped-modal-detalle');
        if (propuesta && propuesta.estadoNuevo) this.mostrarAccion(propuesta.estadoNuevo);
    },

    pintarDetalle() {
        const d = this.est.detalle;
        document.getElementById('ped-detalle-titulo').textContent = d.numeroOC;

        const alertas = d.alertas.length
            ? `<div class="ped-alertas">${d.alertas.map(a => `<div class="ped-alerta ${d.riesgo === 'ATRASADO' ? 'es-critica' : ''}">${SGR.getIcon('alert-triangle')} ${this.esc(a.mensaje)}</div>`).join('')}</div>` : '';

        const botones = d.acciones.map(a =>
            `<button class="btn btn-primary btn-sm" data-accion="${this.esc(a.estadoNuevo)}">${this.esc(a.etiqueta)}</button>`).join(' ');
        const editar = d.puedeEditar && this.can('PUT')
            ? '<button class="btn btn-sm" id="ped-editar">Editar orden</button>' : '';
        const cerrado = ['RECHAZADA', 'INGRESADO_A_BODEGA', 'CERRADA', 'EN_EJECUCION'].includes(d.estado);
        const enlace = !cerrado && this.can('POST')
            ? '<button class="btn btn-sm" id="ped-enlace" title="Link sin contraseña con botón de check, chat y voz">📱 Enlace al celular</button>' : '';

        const items = d.items.map(i => `
            <tr>
                <td>${this.esc(i.sku)}</td><td>${this.esc(i.descripcion)}</td>
                <td class="text-right">${this.esc(this.num(i.solicitada))}</td>
                <td class="text-right">${this.esc(this.num(i.despachada))}</td>
                <td class="text-right">${this.esc(this.num(i.recibida))}</td>
                <td>${i.estado === 'OK' ? '<span class="badge badge-success">OK</span>' : i.estado === 'PENDIENTE' ? '<span class="badge">Pendiente</span>' : `<span class="badge badge-danger">${this.esc(i.estado === 'DANADO' ? 'Dañado' : 'Faltante')}</span>`}</td>
            </tr>`).join('');

        const linea = d.eventos.slice().reverse().map(e => {
            const ev = e.evidencia ? Object.entries(e.evidencia).map(([k, v]) => {
                const etq = { numeroGuia: 'Guía', urlFoto: 'Foto', firma: 'Firma' }[k] || k;
                return k === 'urlFoto' && /^https?:\/\//i.test(v)
                    ? `${etq}: <a href="${this.esc(v)}" target="_blank" rel="noopener noreferrer">ver</a>`
                    : `${etq}: ${this.esc(v)}`;
            }).join(' · ') : '';
            return `
            <li class="ped-tl-item">
                <div class="ped-tl-punto"></div>
                <div class="ped-tl-cuerpo">
                    <div class="ped-tl-titulo">
                        <span class="badge ${this.claseEstado(e.estadoNuevo)}">${this.esc(this.estado(e.estadoNuevo))}</span>
                        <small>${this.esc(this.fmt(e.fecha))}</small>
                    </div>
                    <div class="ped-tl-meta">${this.esc(e.actor)} · ${this.esc(this.rol(e.rol))} · ${this.esc(this.CANALES[e.canal] || e.canal)}${e.eta ? ` · Hora estimada ${this.esc(this.fmt(e.eta))}` : ''}</div>
                    ${e.observaciones ? `<div class="ped-tl-obs">${this.esc(e.observaciones)}</div>` : ''}
                    ${ev ? `<div class="ped-tl-meta">${ev}</div>` : ''}
                </div>
            </li>`;
        }).join('');

        document.getElementById('ped-detalle-cuerpo').innerHTML = `
            <div class="ped-cab">
                <span class="badge ${this.claseEstado(d.estado)}">${this.esc(this.estado(d.estado))}</span>
                <span class="badge ${this.claseRiesgo(d.riesgo)}">${this.textoRiesgo(d.riesgo)}</span>
                ${d.siguienteActor.length ? `<small>Espera a: <strong>${this.esc(d.siguienteActor.map(r => this.rol(r)).join(' / '))}</strong></small>` : ''}
            </div>
            ${alertas}
            <div class="ped-grid">
                <div><small>Obra</small><div>${this.esc(d.obra.nombre)}</div></div>
                <div><small>Proveedor</small><div>${this.esc(d.proveedor.nombre)}${d.proveedor.organizacion ? ` · ${this.esc(d.proveedor.organizacion)}` : ''}</div></div>
                <div><small>Ventana de entrega</small><div>${this.esc(this.fmt(d.ventanaDesde))} → ${this.esc(this.fmt(d.ventanaHasta))}</div></div>
                <div><small>Hora estimada de entrega</small><div>${this.esc(this.fmt(d.fechaEstimadaEntrega))}</div></div>
                <div><small>Responsable de recepción</small><div>${this.esc(d.responsableRecepcion)}</div></div>
                <div><small>Plazo de pago</small><div>${this.esc(d.plazoPagoDias)} días</div></div>
                ${d.tipo === 'RETIRO' ? `<div><small>Orden de compra</small><div><a href="#" data-ver="${Number(d.idOrdenCompraPadre)}">${this.esc(d.numeroPadre)}</a></div></div>` : ''}
                ${d.motivoCierre ? `<div><small>Motivo del cierre</small><div>${this.esc(d.motivoCierre)}</div></div>` : ''}
            </div>
            ${d.observaciones ? `<p class="ped-obs"><small>Observaciones</small><br>${this.esc(d.observaciones)}</p>` : ''}

            <h4 class="ped-sub">Líneas</h4>
            <div class="table-container"><table>
                <thead><tr><th>SKU</th><th>Descripción</th><th class="text-right">Solicitada</th><th class="text-right">Despachada</th><th class="text-right">Recibida</th><th>Estado</th></tr></thead>
                <tbody>${items}</tbody>
            </table></div>

            ${this.htmlRetiros(d)}

            ${(botones || editar || enlace) ? `<h4 class="ped-sub">Acciones</h4><div class="ped-botones">${botones} ${editar} ${enlace}</div>` : ''}
            <div id="ped-form"></div>

            <h4 class="ped-sub">Línea de tiempo <small>(registro inmutable)</small></h4>
            <ol class="ped-tl">${linea}</ol>`;
        if (typeof lucide !== 'undefined') lucide.createIcons();
        document.getElementById('ped-editar')?.addEventListener('click', () => this.abrirFormularioOc(d));
        document.getElementById('ped-enlace')?.addEventListener('click', () => this.abrirEnlace());
        document.getElementById('ped-retiro-nuevo')?.addEventListener('click', () => this.abrirFormularioRetiro());
        document.getElementById('ped-orden-cerrar')?.addEventListener('click', () => this.abrirFormularioCierre());
    },

    // ========================================================
    // ÓRDENES DE RETIRO (una orden de compra, varias entregas)
    // ========================================================
    /** Saldo por producto y retiros de una orden de compra (vacío si no corresponde). */
    htmlRetiros(d) {
        if (d.tipo === 'RETIRO' || !d.saldo) return '';
        const saldo = d.saldo.map(s => `
            <tr><td>${this.esc(s.sku)}</td><td>${this.esc(s.descripcion)}</td>
                <td class="text-right">${this.esc(this.num(s.pactada))}</td>
                <td class="text-right">${this.esc(this.num(s.programada))}</td>
                <td class="text-right">${this.esc(this.num(s.recibida))}</td>
                <td class="text-right"><strong>${this.esc(this.num(s.saldo))}</strong></td></tr>`).join('');
        const retiros = (d.retiros || []).map(r => `
            <tr class="ped-fila" data-ver="${Number(r.id)}" tabindex="0">
                <td><strong>${this.esc(r.numeroOC)}</strong></td>
                <td><small>${this.esc(this.fmt(r.ventanaDesde))}<br>→ ${this.esc(this.fmt(r.ventanaHasta))}</small></td>
                <td><span class="badge ${this.claseEstado(r.estado)}">${this.esc(this.estado(r.estado))}</span></td>
                <td><small>${this.esc(this.fmt(r.fechaEstimadaEntrega))}</small></td>
                <td><span class="badge ${this.claseRiesgo(r.riesgo)}">${this.textoRiesgo(r.riesgo)}</span></td>
            </tr>`).join('');
        const botones = [
            d.puedeProgramarRetiros && this.can('POST') ? '<button class="btn btn-primary btn-sm" id="ped-retiro-nuevo">+ Programar retiro</button>' : '',
            d.puedeCerrar && this.can('POST') ? '<button class="btn btn-sm" id="ped-orden-cerrar">Cerrar orden</button>' : '',
        ].filter(Boolean).join(' ');
        return `
            <h4 class="ped-sub">Entregas de esta orden <small>(cada retiro tiene su ventana, sus cantidades y su propio recorrido)</small></h4>
            <div class="table-container"><table>
                <thead><tr><th>SKU</th><th>Descripción</th><th class="text-right">Pactada</th><th class="text-right">Programada</th><th class="text-right">Recibida</th><th class="text-right">Por programar</th></tr></thead>
                <tbody>${saldo}</tbody>
            </table></div>
            ${retiros ? `<div class="table-container"><table>
                <thead><tr><th>Retiro</th><th>Ventana</th><th>Estado</th><th>Hora estimada</th><th>Riesgo</th></tr></thead>
                <tbody>${retiros}</tbody>
            </table></div>` : '<p class="ped-ayuda">Aún no hay retiros programados.</p>'}
            ${botones ? `<div class="ped-botones">${botones}</div>` : ''}`;
    },

    abrirFormularioRetiro() {
        const d = this.est.detalle;
        const cont = document.getElementById('ped-form');
        if (!cont) return;
        const filas = d.saldo.filter(s => s.saldo > 0).map(s => `
            <tr data-sku="${this.esc(s.sku)}"><td>${this.esc(s.sku)}</td><td>${this.esc(s.descripcion)}</td>
                <td class="text-right">${this.esc(this.num(s.saldo))}</td>
                <td><input type="number" class="form-control ped-ret-cant" min="0" max="${Number(s.saldo)}" step="any" placeholder="0"></td></tr>`).join('');
        cont.innerHTML = `
            <h4 class="ped-sub">Programar retiro de ${this.esc(d.numeroOC)}</h4>
            <p class="ped-ayuda">Indique cuándo se entrega y cuánto de cada producto. La obra valida su horario de recepción.</p>
            <div class="ped-grid-form">
                <div class="form-group"><label for="ped-ret-desde">Ventana: desde *</label><input type="datetime-local" id="ped-ret-desde" class="form-control"></div>
                <div class="form-group"><label for="ped-ret-hasta">Ventana: hasta *</label><input type="datetime-local" id="ped-ret-hasta" class="form-control"></div>
                <div class="form-group"><label for="ped-ret-resp">Responsable de la recepción</label><input type="text" id="ped-ret-resp" class="form-control" maxlength="150" value="${this.esc(d.responsableRecepcion)}"></div>
            </div>
            <div class="table-container"><table>
                <thead><tr><th>SKU</th><th>Descripción</th><th class="text-right">Por programar</th><th>Cantidad de este retiro</th></tr></thead>
                <tbody>${filas}</tbody>
            </table></div>
            <div class="form-group"><label for="ped-ret-obs">Observaciones</label><textarea id="ped-ret-obs" class="form-control" rows="2" maxlength="1000"></textarea></div>
            <div class="ped-errores" id="ped-f-errores" role="alert"></div>
            <div class="ped-botones"><button class="btn btn-primary btn-sm" id="ped-ret-guardar">Programar retiro</button>
                <button class="btn btn-sm" id="ped-ret-cancelar">Cancelar</button></div>`;
        document.getElementById('ped-ret-cancelar').addEventListener('click', () => { cont.innerHTML = ''; });
        document.getElementById('ped-ret-guardar').addEventListener('click', () => this.guardarRetiro());
        cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    },

    async guardarRetiro() {
        const d = this.est.detalle;
        const items = [...document.querySelectorAll('#ped-form tr[data-sku]')]
            .map(tr => ({ sku: tr.dataset.sku, cantidad: tr.querySelector('.ped-ret-cant').value }))
            .filter(i => i.cantidad !== '' && Number(i.cantidad) > 0);
        const body = {
            id: d.id, items,
            ventanaDesde: this.aIso(document.getElementById('ped-ret-desde').value),
            ventanaHasta: this.aIso(document.getElementById('ped-ret-hasta').value),
            responsableRecepcion: document.getElementById('ped-ret-resp').value.trim(),
            observaciones: document.getElementById('ped-ret-obs').value.trim(),
        };
        const btn = document.getElementById('ped-ret-guardar');
        btn.disabled = true;
        const r = await SGR.api('/api/pedidos/retiros', { method: 'POST', body });
        btn.disabled = false;
        if (r && r.success) {
            SGR.toast('Retiro programado: el proveedor recibió el aviso por correo.', 'success');
            await this.abrirDetalle(d.id);
            this.cargarLista(true);
        } else {
            this.mostrarErrores(r);
        }
    },

    abrirFormularioCierre() {
        const d = this.est.detalle;
        const cont = document.getElementById('ped-form');
        if (!cont) return;
        const pend = d.saldo.filter(s => s.pactada - s.recibida > 0);
        cont.innerHTML = `
            <h4 class="ped-sub">Cerrar ${this.esc(d.numeroOC)}</h4>
            <p class="ped-ayuda">${pend.length ? 'Queda sin recibir: ' + pend.map(s => this.esc(this.num(s.pactada - s.recibida)) + ' de ' + this.esc(s.sku)).join(', ') + '. ' : ''}Al cerrar no se podrán programar más retiros.</p>
            <div class="form-group"><label for="ped-cierre-motivo">Motivo del cierre *</label><textarea id="ped-cierre-motivo" class="form-control" rows="2" maxlength="500"></textarea></div>
            <div class="ped-errores" id="ped-f-errores" role="alert"></div>
            <div class="ped-botones"><button class="btn btn-primary btn-sm" id="ped-cierre-guardar">Cerrar orden</button>
                <button class="btn btn-sm" id="ped-cierre-cancelar">Cancelar</button></div>`;
        document.getElementById('ped-cierre-cancelar').addEventListener('click', () => { cont.innerHTML = ''; });
        document.getElementById('ped-cierre-guardar').addEventListener('click', async () => {
            const btn = document.getElementById('ped-cierre-guardar');
            btn.disabled = true;
            const r = await SGR.api('/api/pedidos/cierre', { method: 'POST', body: { id: d.id, motivo: document.getElementById('ped-cierre-motivo').value.trim() } });
            btn.disabled = false;
            if (r && r.success) {
                SGR.toast('Orden de compra cerrada.', 'success');
                await this.abrirDetalle(d.id);
                this.cargarLista(true);
            } else {
                this.mostrarErrores(r);
            }
        });
        cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    },

    // ========================================================
    // ENLACE AL CELULAR (check / chat / voz sin contraseña)
    // ========================================================
    async abrirEnlace() {
        const d = this.est.detalle;
        const cont = document.getElementById('ped-form');
        const r = await SGR.api('/api/pedidos/enlace/destinatarios?id=' + encodeURIComponent(d.id));
        if (!r || !r.success) { SGR.toast((r && r.message) || 'No se pudieron cargar los destinatarios.', 'error'); return; }
        const dest = r.data.destinatarios;
        if (!dest.length) { cont.innerHTML = '<div class="ped-form"><div class="ped-errores">Nadie puede recibir un enlace operativo de este pedido todavía (falta asignar proveedor, transportista o recepcionista).</div></div>'; return; }
        cont.innerHTML = `
            <div class="ped-form">
                <h4 class="ped-sub">Enlace al celular</h4>
                <p class="ped-ayuda">Genera un link <strong>sin contraseña</strong> para una persona. Al abrirlo ve el estado y, según el paso, un <strong>botón de check</strong> o un <strong>chat (texto o voz)</strong>. Sirve solo para pasos operativos de este pedido y vence en pocas horas. <strong>Trátelo como una contraseña: no lo reenvíe.</strong></p>
                <div class="form-group"><label for="ped-enl-dest">Para</label>
                    <select id="ped-enl-dest" class="form-control">${dest.map(x => `<option value="${this.esc(x.id)}">${this.esc(x.nombre)} · ${this.esc(this.rol(x.rol))}${x.soyYo ? ' (yo)' : ''}</option>`).join('')}</select></div>
                <div class="ped-botones"><button class="btn btn-primary" id="ped-enl-gen">Generar enlace</button><button class="btn" id="ped-enl-cerrar">Cerrar</button></div>
                <div id="ped-enl-res"></div>
            </div>`;
        document.getElementById('ped-enl-cerrar').addEventListener('click', () => { cont.innerHTML = ''; });
        document.getElementById('ped-enl-gen').addEventListener('click', async () => {
            const g = await SGR.api('/api/pedidos/enlace', { method: 'POST', body: { id: d.id, idDestino: document.getElementById('ped-enl-dest').value } });
            const out = document.getElementById('ped-enl-res');
            if (!g || !g.success) { out.innerHTML = `<div class="ped-errores">${this.esc((g && g.message) || 'No se pudo generar el enlace.')}</div>`; return; }
            out.innerHTML = `<div class="form-group" style="margin-top:10px"><label>Enlace para ${this.esc(g.data.destinatario || '')} (vale ${Number(g.data.horas)} h)</label>
                <input type="text" class="form-control" id="ped-enl-url" readonly value="${this.esc(g.data.url)}">
                <div class="ped-botones" style="margin-top:8px"><button class="btn btn-sm" id="ped-enl-copiar">Copiar</button><a class="btn btn-sm" href="${this.esc(g.data.url)}" target="_blank" rel="noopener noreferrer">Abrir</a></div>
                <small class="ped-ayuda">Se muestra una sola vez.</small></div>`;
            document.getElementById('ped-enl-copiar').addEventListener('click', async () => {
                const u = document.getElementById('ped-enl-url'); u.select();
                try { await navigator.clipboard.writeText(u.value); SGR.toast('Enlace copiado.', 'success'); } catch { document.execCommand('copy'); }
            });
        });
        cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    },

    // ========================================================
    // ACCIÓN (cambio de estado)
    // ========================================================
    mostrarAccion(estadoNuevo) {
        const d = this.est.detalle;
        const a = d.acciones.find(x => x.estadoNuevo === estadoNuevo);
        const cont = document.getElementById('ped-form');
        if (!a || !cont) return;
        const prop = this.est.propuesta && this.est.propuesta.estadoNuevo === estadoNuevo ? this.est.propuesta : null;

        const campoItems = a.items === 'RECEPCION' ? 'recibida' : 'despachada';
        let bloqueItems = '';
        if (a.items !== 'NINGUNO') {
            const filas = d.items.map(i => {
                const sug = prop ? prop.items.find(x => x.sku === i.sku) : null;
                const valor = sug ? sug.cantidad : (i[campoItems] ?? i.solicitada);
                return `<tr data-sku="${this.esc(i.sku)}">
                    <td>${this.esc(i.sku)}</td><td>${this.esc(i.descripcion)}</td>
                    <td class="text-right">${this.esc(this.num(i.solicitada))}</td>
                    <td><input type="number" class="form-control ped-cant" min="0" max="${Number(i.solicitada)}" step="0.01" value="${this.esc(valor)}"></td>
                    ${a.items === 'RECEPCION' ? `<td><label class="ped-check"><input type="checkbox" class="ped-danado" ${sug && sug.danado ? 'checked' : ''}> Dañado</label></td>` : ''}
                </tr>`;
            }).join('');
            bloqueItems = `
            <div class="form-group">
                <label>${a.items === 'RECEPCION' ? 'Cantidades recibidas' : 'Cantidades disponibles para despachar'} *</label>
                <div class="table-container"><table>
                    <thead><tr><th>SKU</th><th>Descripción</th><th class="text-right">Solicitada</th><th>${a.items === 'RECEPCION' ? 'Recibida' : 'Despachar'}</th>${a.items === 'RECEPCION' ? '<th></th>' : ''}</tr></thead>
                    <tbody id="ped-f-items">${filas}</tbody>
                </table></div>
            </div>`;
        }

        const bloqueRep = a.requiereRepartidor ? `
            <div class="form-group">
                <label for="ped-f-rep">Transportista (nombre de quien retira) *</label>
                <input type="text" id="ped-f-rep" class="form-control" maxlength="150" placeholder="Ej.: Juan Pérez o Transportes Rápido" value="${this.esc(d.transportista || '')}">
            </div>` : '';

        const eta = a.requiereEta ? `
            <div class="form-group">
                <label for="ped-f-eta">Hora estimada de entrega *</label>
                <input type="datetime-local" id="ped-f-eta" class="form-control" value="${this.esc(prop && prop.fechaEstimadaEntrega ? this.aInput(prop.fechaEstimadaEntrega) : '')}">
                <small class="ped-ayuda">Ventana comprometida: ${this.esc(this.fmt(d.ventanaDesde))} → ${this.esc(this.fmt(d.ventanaHasta))}. Si la hora estimada queda fuera, explique el motivo en las observaciones.</small>
            </div>` : '';

        const sugerencia = prop ? `
            <div class="ped-propuesta">
                ${SGR.getIcon('sparkles')} <strong>Propuesto por el asistente</strong> (confianza ${Math.round(prop.confianza * 100)}%). Revise cada dato: usted es quien confirma.
                ${prop.advertencias.map(w => `<div>⚠ ${this.esc(w)}</div>`).join('')}
            </div>` : '';

        cont.innerHTML = `
            <div class="ped-form">
                <h4 class="ped-sub">${this.esc(a.etiqueta)}</h4>
                ${sugerencia}
                ${eta}
                ${bloqueRep}
                ${bloqueItems}
                <div class="form-group">
                    <label for="ped-f-obs">Observaciones ${a.requiereObservacion ? '*' : ''}</label>
                    <textarea id="ped-f-obs" class="form-control" rows="2" maxlength="1000">${this.esc(prop && prop.observaciones ? prop.observaciones : '')}</textarea>
                </div>
                <details class="ped-evidencia" ${a.requiereEvidencia || (prop && prop.numeroGuia) ? 'open' : ''}>
                    <summary>Evidencia ${a.requiereEvidencia ? '(obligatoria: guía o foto)' : '(opcional)'}</summary>
                    <div class="ped-evi-grid">
                        <div class="form-group"><label for="ped-f-guia">N° de guía</label><input type="text" id="ped-f-guia" class="form-control" maxlength="50" value="${this.esc(prop && prop.numeroGuia ? prop.numeroGuia : '')}"></div>
                        <div class="form-group"><label for="ped-f-foto">Enlace a la foto</label><input type="url" id="ped-f-foto" class="form-control" maxlength="500" placeholder="https://..."></div>
                        <div class="form-group"><label for="ped-f-firma">Firma (nombre de quien recibe)</label><input type="text" id="ped-f-firma" class="form-control" maxlength="150"></div>
                    </div>
                </details>
                <div class="ped-errores" id="ped-f-errores" role="alert"></div>
                <div class="ped-botones">
                    <button class="btn btn-primary" id="ped-f-confirmar">Confirmar y registrar</button>
                    <button class="btn" id="ped-f-cancelar">Cancelar</button>
                </div>
            </div>`;
        document.getElementById('ped-f-cancelar').addEventListener('click', () => { cont.innerHTML = ''; this.est.propuesta = null; });
        document.getElementById('ped-f-confirmar').addEventListener('click', () => this.enviarAccion(a));
        cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    },

    mostrarErrores(r) {
        const caja = document.getElementById('ped-f-errores');
        if (!caja) return;
        const lista = r && r.errors ? Object.values(r.errors) : [];
        caja.innerHTML = `<strong>${this.esc((r && r.message) || 'No se pudo registrar el cambio.')}</strong>` +
            (lista.length ? `<ul>${lista.map(e => `<li>${this.esc(e)}</li>`).join('')}</ul>` : '');
    },

    async enviarAccion(a) {
        const d = this.est.detalle;
        const btn = document.getElementById('ped-f-confirmar');
        const body = { id: d.id, estadoNuevo: a.estadoNuevo, viaAgente: !!this.est.propuesta };

        const obs = document.getElementById('ped-f-obs').value.trim();
        if (obs) body.observaciones = obs;
        const eta = document.getElementById('ped-f-eta');
        if (eta) body.fechaEstimadaEntrega = this.aIso(eta.value);
        const rep = document.getElementById('ped-f-rep');
        if (rep && rep.value.trim()) body.transportista = rep.value.trim();

        if (a.items !== 'NINGUNO') {
            const campo = a.items === 'RECEPCION' ? 'cantidadRecibida' : 'cantidadDespachada';
            body.items = [...document.querySelectorAll('#ped-f-items tr')].map(tr => {
                const it = { sku: tr.dataset.sku, [campo]: tr.querySelector('.ped-cant').value };
                if (tr.querySelector('.ped-danado')?.checked) it.estadoItem = 'DANADO';
                return it;
            });
        }
        const evi = {
            numeroGuia: document.getElementById('ped-f-guia').value.trim(),
            urlFoto: document.getElementById('ped-f-foto').value.trim(),
            firma: document.getElementById('ped-f-firma').value.trim(),
        };
        if (evi.numeroGuia || evi.urlFoto || evi.firma) body.evidencia = evi;

        btn.disabled = true;
        const r = await SGR.api('/api/pedidos/transicion', { method: 'POST', body });
        btn.disabled = false;
        if (r && r.success) {
            SGR.toast('Cambio registrado.', 'success');
            this.est.propuesta = null;
            await this.abrirDetalle(d.id);
            this.cargarLista(true);
        } else {
            this.mostrarErrores(r);
        }
    },

    // ========================================================
    // ORDEN DE COMPRA (crear / editar)
    // ========================================================
    abrirFormularioOc(detalle) {
        this.est.edicion = detalle ? detalle.id : null;
        const c = this.est.cat;
        document.getElementById('ped-oc-titulo').textContent = detalle ? `Editar ${detalle.numeroOC}` : 'Nueva orden de compra';
        document.getElementById('ped-oc-guardar').textContent = detalle ? 'Guardar cambios' : 'Guardar borrador';

        const sel = (lista, actual, vacio) => `<option value="">${vacio}</option>` +
            lista.map(x => `<option value="${Number(x.id)}" ${Number(actual) === Number(x.id) ? 'selected' : ''}>${this.esc(x.nombre)}${x.organizacion ? ' · ' + this.esc(x.organizacion) : ''}</option>`).join('');

        const items = detalle ? detalle.items.map(i => ({ sku: i.sku, descripcion: i.descripcion, cantidad: i.solicitada })) : [{ sku: '', descripcion: '', cantidad: '' }];

        document.getElementById('ped-oc-cuerpo').innerHTML = `
            <p class="ped-ayuda">Estándar mínimo de una orden: fecha y <strong>ventana de entrega</strong>, <strong>responsable</strong> de la recepción y <strong>plazo de pago</strong> explícitos.</p>
            <div class="ped-grid-form">
                ${detalle ? '' : '<div class="form-group"><label for="ped-oc-numero">N° de orden (opcional)</label><input type="text" id="ped-oc-numero" class="form-control" maxlength="50" placeholder="Se genera automáticamente"></div>'}
                <div class="form-group"><label for="ped-oc-obra">Obra de destino *</label>
                    <select id="ped-oc-obra" class="form-control">${sel(c.obras, detalle ? detalle.obra.id : null, 'Seleccione...')}</select>
                    <div class="ped-obra-nueva"><input type="text" id="ped-oc-obra-nueva" class="form-control" maxlength="150" placeholder="o cree una obra nueva"><button type="button" class="btn btn-sm" id="ped-oc-obra-crear">Crear</button></div>
                    <small class="ped-ayuda" id="ped-oc-obra-hint"></small>
                    <small class="ped-ayuda" id="ped-oc-ocupado" style="display:block"></small>
                </div>
                <div class="form-group"><label for="ped-oc-prov">Proveedor *</label>
                    <select id="ped-oc-prov" class="form-control">${sel(c.proveedores, detalle ? detalle.proveedor.id : null, 'Seleccione...')}</select>
                    ${detalle ? '' : `<div class="ped-obra-nueva"><button type="button" class="btn btn-sm" id="ped-oc-prov-voz">${SGR.getIcon('mic')} ¿No existe? Agregar proveedor por voz</button></div>`}</div>
                <div class="form-group"><label for="ped-oc-desde">Ventana de entrega: desde *</label>
                    <input type="datetime-local" id="ped-oc-desde" class="form-control" value="${this.esc(detalle ? this.aInput(detalle.ventanaDesde) : '')}"></div>
                <div class="form-group"><label for="ped-oc-hasta">Ventana de entrega: hasta *</label>
                    <input type="datetime-local" id="ped-oc-hasta" class="form-control" value="${this.esc(detalle ? this.aInput(detalle.ventanaHasta) : '')}"></div>
                <div class="form-group"><label for="ped-oc-resp">Responsable de la recepción en obra *</label>
                    <input type="text" id="ped-oc-resp" class="form-control" maxlength="150" value="${this.esc(detalle ? detalle.responsableRecepcion : '')}"></div>
                <div class="form-group"><label for="ped-oc-pago">Plazo de pago (días) *</label>
                    <input type="number" id="ped-oc-pago" class="form-control" min="0" max="365" step="1" value="${this.esc(detalle ? detalle.plazoPagoDias : '30')}"></div>
            </div>
            <div class="form-group"><label for="ped-oc-obs">Observaciones</label>
                <textarea id="ped-oc-obs" class="form-control" rows="2" maxlength="1000">${this.esc(detalle ? (detalle.observaciones || '') : '')}</textarea></div>
            <div class="form-group"><label>Líneas *</label>
                <div class="table-container"><table>
                    <thead><tr><th>SKU</th><th>Descripción</th><th>Cantidad</th><th></th></tr></thead>
                    <tbody id="ped-oc-items"></tbody>
                </table></div>
                <button type="button" class="btn btn-sm" id="ped-oc-add">+ Agregar línea</button>
            </div>
            <div class="ped-errores" id="ped-oc-errores" role="alert"></div>`;

        items.forEach(i => this.agregarLinea(i));
        document.getElementById('ped-oc-add').addEventListener('click', () => this.agregarLinea({ sku: '', descripcion: '', cantidad: '' }));
        document.getElementById('ped-oc-obra-crear').addEventListener('click', () => this.crearObra());
        // Horarios de recepción de la obra elegida (la orden debe caber en ellos) y su responsable habitual
        const pintarObra = (aplicar) => {
            const o = this.est.cat.obras.find(x => Number(x.id) === Number(document.getElementById('ped-oc-obra').value));
            const hint = document.getElementById('ped-oc-obra-hint');
            hint.textContent = o ? (o.horarios ? 'La obra recibe: ' + o.horarios + '.' : 'La obra no tiene horarios de recepción definidos: cualquier ventana es válida.') : '';
            const resp = document.getElementById('ped-oc-resp');
            if (aplicar && o && o.responsable && !resp.value.trim()) resp.value = o.responsable;
        };
        // Recepciones ya reservadas en el día elegido (calendario de la obra): evita proponer una ventana que choca
        const pintarOcupado = async () => {
            const caja = document.getElementById('ped-oc-ocupado');
            const idObra = Number(document.getElementById('ped-oc-obra').value);
            const dia = (document.getElementById('ped-oc-desde').value || '').slice(0, 10);
            if (!caja) return;
            if (!idObra || !dia) { caja.textContent = ''; return; }
            const r = await SGR.api('/api/obras/calendario?id=' + idObra + '&semana=' + dia + (detalle ? '&excepto=' + Number(detalle.id) : ''));
            if (!document.getElementById('ped-oc-ocupado')) return;
            if (!r || !r.success) { caja.textContent = ''; return; }
            const del = r.data.reservas.filter(x => x.desde.slice(0, 10) === dia);
            const cap = r.data.obra.capacidad;
            caja.textContent = del.length
                ? 'Ya reservado ese día: ' + del.map(x => x.desde.slice(11, 16) + '–' + x.hasta.slice(11, 16) + ' ' + x.numeroOC + ' (' + x.proveedor + ')').join('; ') + (cap ? '. La obra recibe ' + cap + ' a la vez.' : '.')
                : (cap ? 'Sin recepciones reservadas ese día.' : '');
        };
        document.getElementById('ped-oc-obra').addEventListener('change', () => { pintarObra(!detalle); pintarOcupado(); });
        document.getElementById('ped-oc-desde').addEventListener('change', pintarOcupado);
        pintarObra(false);
        if (detalle) pintarOcupado();
        document.getElementById('ped-oc-prov-voz')?.addEventListener('click', () => this.abrirProveedorVoz({ desdeOc: true }));
        // Al elegir proveedor en una orden nueva se propone su condición de pago habitual (se puede cambiar)
        document.getElementById('ped-oc-prov').addEventListener('change', (ev) => {
            if (detalle) return;
            const p = this.est.cat.proveedores.find(x => Number(x.id) === Number(ev.target.value));
            if (p && p.condicionPagoDias !== null && p.condicionPagoDias !== undefined) {
                document.getElementById('ped-oc-pago').value = p.condicionPagoDias;
                SGR.toast(`Plazo de pago habitual de ${p.organizacion || p.nombre}: ${p.condicionPagoDias} días.`, 'info');
            }
        });
        document.getElementById('ped-oc-items').addEventListener('click', e => {
            const quitar = e.target.closest('[data-quitar]');
            if (quitar && document.querySelectorAll('#ped-oc-items tr').length > 1) quitar.closest('tr').remove();
        });
        this.cerrarModal('ped-modal-detalle');
        this.abrirModal('ped-modal-oc');
    },

    agregarLinea(i) {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><input type="text" class="form-control oc-sku" maxlength="50" value="${this.esc(i.sku)}"></td>
            <td><input type="text" class="form-control oc-desc" maxlength="200" value="${this.esc(i.descripcion)}"></td>
            <td><input type="number" class="form-control oc-cant" min="0.01" step="0.01" value="${this.esc(i.cantidad)}"></td>
            <td><button type="button" class="btn btn-sm btn-danger" data-quitar aria-label="Quitar línea">&times;</button></td>`;
        document.getElementById('ped-oc-items').appendChild(tr);
    },

    async crearObra() {
        const campo = document.getElementById('ped-oc-obra-nueva');
        const nombre = campo.value.trim();
        if (!nombre) return;
        const r = await SGR.api('/api/pedidos/obras', { method: 'POST', body: { nombre } });
        if (r && r.success) {
            await this.cargarCatalogos();
            const sel = document.getElementById('ped-oc-obra');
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
            idObra: v('ped-oc-obra'), idProveedor: v('ped-oc-prov'),
            ventanaDesde: this.aIso(v('ped-oc-desde')), ventanaHasta: this.aIso(v('ped-oc-hasta')),
            responsableRecepcion: v('ped-oc-resp').trim(), plazoPagoDias: v('ped-oc-pago'),
            observaciones: v('ped-oc-obs').trim(),
            items: [...document.querySelectorAll('#ped-oc-items tr')].map(tr => ({
                sku: tr.querySelector('.oc-sku').value.trim(),
                descripcion: tr.querySelector('.oc-desc').value.trim(),
                cantidad: tr.querySelector('.oc-cant').value,
            })),
        };
        const numero = v('ped-oc-numero').trim();
        if (numero) body.numeroOC = numero;
        if (this.est.edicion) body.id = this.est.edicion;

        const btn = document.getElementById('ped-oc-guardar');
        btn.disabled = true;
        const r = await SGR.api('/api/pedidos', { method: this.est.edicion ? 'PUT' : 'POST', body });
        btn.disabled = false;

        if (r && r.success) {
            SGR.toast(this.est.edicion ? 'Orden actualizada.' : 'Orden creada en borrador.', 'success');
            const id = this.est.edicion || r.data.id;
            this.cerrarModal('ped-modal-oc');
            await this.cargarLista(true);
            this.abrirDetalle(id);
        } else {
            const lista = r && r.errors ? Object.values(r.errors) : [];
            document.getElementById('ped-oc-errores').innerHTML =
                `<strong>${this.esc((r && r.message) || 'No se pudo guardar.')}</strong>` +
                (lista.length ? `<ul>${lista.map(e => `<li>${this.esc(e)}</li>`).join('')}</ul>` : '');
        }
    },

    // ========================================================
    // ASISTENTE DE IA
    // ========================================================
    abrirAsistente() {
        document.getElementById('ped-ia-resultado').innerHTML = '';
        document.getElementById('ped-ia-texto').value = '';
        this.abrirModal('ped-modal-ia');
        document.getElementById('ped-ia-texto').focus();
    },

    async interpretar() {
        const texto = document.getElementById('ped-ia-texto').value.trim();
        const out = document.getElementById('ped-ia-resultado');
        if (!texto) { out.innerHTML = '<div class="ped-errores">Escriba la novedad que quiere registrar.</div>'; return; }

        const btn = document.getElementById('ped-ia-enviar');
        btn.disabled = true;
        out.innerHTML = '<div class="ped-ayuda">Interpretando con el modelo de IA… la primera vez puede tardar un poco.</div>';
        const r = await SGR.api('/api/pedidos/interpretar', { method: 'POST', body: { texto } });
        btn.disabled = false;

        if (!r || !r.success) {
            out.innerHTML = `<div class="ped-errores"><strong>${this.esc((r && r.message) || 'No se pudo interpretar el mensaje.')}</strong></div>`;
            return;
        }
        const p = r.data;
        const items = p.items.map(i => `${this.esc(i.sku)}: ${this.esc(i.cantidad)}${i.danado ? ' (dañado)' : ''}`).join(' · ');
        out.innerHTML = `
            <div class="ped-propuesta">
                <div><strong>Propuesta</strong> · confianza ${Math.round(p.confianza * 100)}%</div>
                <div>Orden: <strong>${this.esc(p.numeroOC || 'no identificada')}</strong></div>
                <div>Cambio: <strong>${this.esc(p.etiqueta || 'ninguno')}</strong></div>
                ${p.fechaEstimadaEntrega ? `<div>Hora estimada: ${this.esc(this.fmt(this.aIso(p.fechaEstimadaEntrega.slice(0, 16))))}</div>` : ''}
                ${items ? `<div>Cantidades: ${items}</div>` : ''}
                ${p.observaciones ? `<div>Observaciones: ${this.esc(p.observaciones)}</div>` : ''}
                ${p.faltan.length ? `<div>Faltan datos: ${p.faltan.map(f => this.esc(f)).join(', ')}</div>` : ''}
                ${p.advertencias.map(w => `<div>⚠ ${this.esc(w)}</div>`).join('')}
                ${p.errores.length ? `<div class="ped-errores"><ul>${p.errores.map(e => `<li>${this.esc(e)}</li>`).join('')}</ul></div>` : ''}
                ${p.idOrdenCompra && p.estadoNuevo ? '<button class="btn btn-primary" id="ped-ia-usar">Revisar y confirmar</button>' : ''}
            </div>`;
        document.getElementById('ped-ia-usar')?.addEventListener('click', () => {
            this.cerrarModal('ped-modal-ia');
            this.abrirDetalle(p.idOrdenCompra, p);
        });
    },

    // ========================================================
    // ALTA DE PROVEEDORES POR VOZ (agente)
    // ========================================================
    cargarScript(src) {
        return new Promise((ok) => {
            if (document.querySelector(`script[src^="${src}"]`)) { ok(); return; }
            const s = document.createElement('script');
            s.src = src + '?v=' + Date.now();
            s.onload = ok;
            s.onerror = ok;
            document.body.appendChild(s);
        });
    },

    async abrirProveedorVoz(opc = {}) {
        await this.cargarScript('/assets/js/voz-cliente.js');
        const cat = this.est.cat;
        const e = this.est.prov = { hist: [], propuesta: null, voz: null, ocupado: false, desdeOc: !!opc.desdeOc };
        document.getElementById('ped-prov-msgs').innerHTML = '';
        document.getElementById('ped-prov-propuesta').innerHTML = '';
        document.getElementById('ped-prov-estado').textContent = '';
        document.getElementById('ped-prov-texto').value = '';

        if (typeof ObraVoz !== 'undefined') {
            e.voz = ObraVoz.crear({
                api: (r, o) => SGR.api(r, o), rutaHablar: '/api/pedidos/voz/hablar', rutaEscuchar: '/api/pedidos/voz/escuchar',
                modelo: !!cat.vozModelo,
                onTexto: (t) => this.provEntrada(t),
                onEstado: (t) => { const x = document.getElementById('ped-prov-estado'); if (x) x.textContent = t; },
                onError: (m) => this.provBurbuja('bot', m),
            });
        }
        const puedeVoz = e.voz && e.voz.micDisponible();
        document.getElementById('ped-prov-mic').style.display = puedeVoz ? '' : 'none';
        document.getElementById('ped-prov-voz').style.display = e.voz ? '' : 'none';
        this.provPintarBotonVoz(false);
        if (e.desdeOc) this.provBurbuja('bot', 'Lo registro y lo dejo seleccionado en la orden de compra que está armando.');
        this.provBurbuja('bot', 'Dígame los datos del proveedor: el nombre de la empresa, el nombre del contacto y su correo. También puede decirme su rubro y cómo paga. Por ejemplo: "Agrega a Ferretería Los Andes, contacto Juan Pérez, correo juan arroba losandes punto cl".');
        this.abrirModal('ped-modal-prov');
        document.getElementById('ped-prov-texto').focus();
    },

    cerrarProveedorVoz() {
        const e = this.est.prov;
        if (e && e.voz) e.voz.apagar();
    },

    provBurbuja(quien, texto) {
        const m = document.getElementById('ped-prov-msgs');
        if (!m) return;
        const d = document.createElement('div');
        d.className = 'msj-msg ' + (quien === 'yo' ? 'saliente' : 'entrante');
        d.innerHTML = '<div class="msj-msg-cuerpo"></div>';
        d.firstChild.textContent = texto;
        m.appendChild(d);
        m.scrollTop = m.scrollHeight;
    },

    /** Botón de voz con el mismo formato (ícono + texto) que el resto de los botones. */
    provPintarBotonVoz(activa) {
        const b = document.getElementById('ped-prov-voz');
        if (!b) return;
        b.innerHTML = activa ? SGR.getIcon('volume-x') + ' Voz activada (toque para apagar)' : SGR.getIcon('volume-2') + ' Conversar por voz';
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    provAlternarVoz() {
        const e = this.est.prov;
        if (!e || !e.voz) return;
        if (e.voz.activa()) {
            e.voz.apagar();
            this.provPintarBotonVoz(false);
        } else {
            this.provPintarBotonVoz(true);
            e.voz.activar('Hola. Dígame el nombre de la empresa, el contacto y el correo del proveedor que quiere registrar.');
        }
    },

    /** Lo que dice o escribe la persona. Con una propuesta pendiente, "confirmo" o "cancela" la resuelven. */
    async provEntrada(texto) {
        const e = this.est.prov;
        if (!e || !texto) return;
        if (e.propuesta) {
            if (/^\s*(s[ií]|confirmo|confirmado|dale|ok|correcto|adelante|listo)\b/i.test(texto)) { this.provBurbuja('yo', texto); this.provConfirmar(); return; }
            if (/^\s*(no|cancela|cancelar|espera|descarta)\b/i.test(texto)) { this.provBurbuja('yo', texto); this.provCancelar(); return; }
        }
        this.provBurbuja('yo', texto);
        e.hist.push(texto);
        e.propuesta = null;
        const espera = document.createElement('div');
        espera.className = 'msj-msg entrante';
        espera.innerHTML = '<div class="msj-msg-cuerpo">Pensando…</div>';
        document.getElementById('ped-prov-msgs').appendChild(espera);

        const r = await SGR.api('/api/pedidos/proveedores/interpretar', { method: 'POST', body: { mensajes: e.hist } });
        espera.remove();
        if (!r || !r.success) {
            const m = (r && r.message) || 'No pude procesar el mensaje.';
            this.provBurbuja('bot', m);
            if (e.voz) e.voz.hablar(m);
            return;
        }
        const d = r.data;
        this.provBurbuja('bot', d.respuesta);
        if (d.propuesta) {
            this.provPintarPropuesta(d.propuesta);
            if (d.tipo === 'propuesta') e.propuesta = d.propuesta;
        }
        if (e.voz) e.voz.hablar(d.tipo === 'propuesta' ? d.respuesta + ' Diga confirmo o cancela.' : d.respuesta);
    },

    provPintarPropuesta(p) {
        const admin = (this.est.cat.permisos.actores || []).includes('ADMIN');
        const v = x => this.esc(x ?? '');
        document.getElementById('ped-prov-propuesta').innerHTML = `
            <div class="ped-propuesta">
                <strong>Revise los datos antes de confirmar</strong>
                <div class="ped-grid-form">
                    <div class="form-group"><label for="ped-prov-org">Empresa</label><input id="ped-prov-org" class="form-control" maxlength="150" value="${v(p.organizacion)}"></div>
                    <div class="form-group"><label for="ped-prov-nom">Contacto *</label><input id="ped-prov-nom" class="form-control" maxlength="150" value="${v(p.nombre)}"></div>
                    <div class="form-group"><label for="ped-prov-email">Correo</label><input id="ped-prov-email" type="email" class="form-control" maxlength="254" value="${v(p.email)}"></div>
                </div>
                ${admin ? `<label class="ped-check"><input type="checkbox" id="ped-prov-acceso" ${p.crearAcceso || p.pidioAcceso ? 'checked' : ''}> Darle acceso al portal (se crea un usuario con clave temporal)</label>`
                        : '<small class="ped-ayuda">El acceso al portal lo crea un administrador; aquí se registra solo el contacto.</small>'}
                ${p.advertencias.map(w => `<div>⚠ ${this.esc(w)}</div>`).join('')}
                ${p.errores.length ? `<div class="ped-errores"><ul>${p.errores.map(x => `<li>${this.esc(x)}</li>`).join('')}</ul></div>` : ''}
                <div class="ped-botones"><button class="btn btn-primary" id="ped-prov-confirmar">✔ Confirmar y registrar</button><button class="btn" id="ped-prov-cancelar">Cancelar</button></div>
            </div>`;
        document.getElementById('ped-prov-confirmar').addEventListener('click', () => this.provConfirmar());
        document.getElementById('ped-prov-cancelar').addEventListener('click', () => this.provCancelar());
    },

    provCancelar() {
        const e = this.est.prov;
        e.propuesta = null;
        e.hist = [];
        document.getElementById('ped-prov-propuesta').innerHTML = '';
        this.provBurbuja('bot', 'Listo, no registré nada. Dígame otro proveedor cuando quiera.');
        if (e.voz) e.voz.hablar('Listo, no registré nada.');
    },

    async provConfirmar() {
        const e = this.est.prov;
        const campo = id => document.getElementById(id);
        if (!campo('ped-prov-nom') || e.ocupado) return;
        e.ocupado = true;
        const body = {
            nombre: campo('ped-prov-nom').value.trim(), organizacion: campo('ped-prov-org').value.trim(),
            email: campo('ped-prov-email').value.trim(), crearAcceso: !!campo('ped-prov-acceso')?.checked,
        };
        // Datos de la ficha que el agente entendió (se editan después en el módulo Proveedores)
        const pr = e.propuesta || {};
        for (const k of ['telefono', 'rubro', 'rut', 'condicionPagoDias', 'plazoEntregaDias']) {
            if (pr[k] !== null && pr[k] !== undefined && pr[k] !== '') body[k] = pr[k];
        }
        const r = await SGR.api('/api/pedidos/proveedores', { method: 'POST', body });
        e.ocupado = false;
        if (!r || !r.success) {
            const lista = r && r.errors ? Object.values(r.errors) : [];
            const m = ((r && r.message) || 'No se pudo registrar el proveedor.') + ' ' + lista.join(' ');
            this.provBurbuja('bot', m);
            if (e.voz) e.voz.hablar(m);
            return;
        }
        e.propuesta = null;
        e.hist = [];
        const d = r.data;
        document.getElementById('ped-prov-propuesta').innerHTML = `
            <div class="ped-propuesta">
                <strong>✔ Proveedor registrado: ${this.esc(d.nombre)}</strong>
                ${d.acceso ? `<div>Usuario: <code>${this.esc(d.email)}</code></div>
                    <div>Clave temporal: <code id="ped-prov-clave">${this.esc(d.passwordTemporal)}</code> <button class="btn btn-sm" id="ped-prov-copiar">Copiar</button></div>
                    <small class="ped-ayuda">Se muestra una sola vez y no se lee en voz alta. Deberá cambiarla al ingresar.</small>`
                    : '<small class="ped-ayuda">Quedó como contacto, sin acceso al portal.</small>'}
            </div>`;
        document.getElementById('ped-prov-copiar')?.addEventListener('click', async () => {
            try { await navigator.clipboard.writeText(document.getElementById('ped-prov-clave').textContent); SGR.toast('Clave copiada.', 'success'); } catch { /* nada */ }
        });
        if (e.desdeOc) {
            await this.cargarCatalogos();
            const sel = document.getElementById('ped-oc-prov');
            if (sel) {
                const c = this.est.cat;
                sel.innerHTML = '<option value="">Seleccione...</option>' + c.proveedores.map(x =>
                    `<option value="${Number(x.id)}">${this.esc(x.nombre)}${x.organizacion ? ' · ' + this.esc(x.organizacion) : ''}</option>`).join('');
                sel.value = String(d.idContacto);
                sel.dispatchEvent(new Event('change'));   // propone su condición de pago habitual
            }
            document.getElementById('ped-prov-propuesta').insertAdjacentHTML('beforeend',
                '<div class="ped-botones" style="margin-top:8px"><button class="btn btn-primary" id="ped-prov-volver">Volver a la orden</button></div>');
            document.getElementById('ped-prov-volver').addEventListener('click', () => this.cerrarModal('ped-modal-prov'));
        }
        this.provBurbuja('bot', 'Listo: proveedor registrado.' + (e.desdeOc ? ' Quedó seleccionado en la orden.' : '') + (d.acceso ? ' La clave temporal está en pantalla.' : ''));
        if (e.voz) e.voz.hablar('Listo, el proveedor quedó registrado.' + (d.acceso ? ' La clave temporal está en pantalla.' : ''));
        if (!e.desdeOc) this.cargarCatalogos();
    },

    // ========================================================
    // INDICADORES
    // ========================================================
    async cargarIndicadores() {
        const panel = document.getElementById('ped-panel');
        panel.innerHTML = '<div class="ped-ayuda">Calculando indicadores…</div>';
        const r = await SGR.api('/api/pedidos/indicadores');
        if (!r || !r.success) {
            panel.innerHTML = `<div class="ped-errores">${this.esc((r && r.message) || 'No se pudieron calcular los indicadores.')}</div>`;
            return;
        }
        const g = r.data.general;
        const pct = v => v === null || v === undefined ? '—' : v + '%';
        const tarjeta = (valor, etiqueta) => `<div class="stat-card"><div><div class="stat-card-value">${this.esc(valor)}</div><div class="stat-card-label">${etiqueta}</div></div></div>`;
        const tabla = (titulo, filas) => `
            <h4 class="ped-sub">${titulo}</h4>
            <div class="table-container"><table>
                <thead><tr><th>${titulo.includes('proveedor') ? 'Proveedor' : 'Obra'}</th><th class="text-right">Pedidos</th><th class="text-right">Entregados</th>
                    <th class="text-right">A tiempo</th><th class="text-right">Con diferencias</th><th class="text-right">Reprogramaciones</th>
                    <th class="text-right">Incidencias</th><th class="text-right">Disputas</th><th class="text-right">Días medios de disputa</th></tr></thead>
                <tbody>${filas.map(f => `<tr>
                    <td>${this.esc(f.nombre)}${f.organizacion ? `<br><small>${this.esc(f.organizacion)}</small>` : ''}</td>
                    <td class="text-right">${f.pedidos}</td><td class="text-right">${f.entregados}</td>
                    <td class="text-right"><strong>${pct(f.pctATiempo)}</strong></td><td class="text-right">${pct(f.pctConDiferencias)}</td>
                    <td class="text-right">${f.reprogramaciones}</td><td class="text-right">${f.incidencias}</td>
                    <td class="text-right">${f.disputas}</td><td class="text-right">${f.diasMediosDisputa ?? '—'}</td>
                </tr>`).join('') || '<tr><td colspan="9" class="text-center">Aún no hay pedidos despachados.</td></tr>'}</tbody>
            </table></div>`;
        panel.innerHTML = `
            <p class="ped-ayuda">Lo que se aprende en cada pedido vuelve a la evaluación del proveedor y a la próxima orden de compra.
            "A tiempo" = entregado dentro de la ventana comprometida.</p>
            <div class="stat-cards">
                ${tarjeta(pct(g.pctATiempo), 'Entregas a tiempo')}
                ${tarjeta(pct(g.pctConDiferencias), 'Recepciones con diferencias')}
                ${tarjeta(g.reprogramaciones, 'Reprogramaciones')}
                ${tarjeta(g.incidencias, 'Incidencias en ruta')}
                ${tarjeta(g.diasMediosDisputa ?? '—', 'Días medios de disputa')}
            </div>
            ${tabla('Por proveedor', r.data.proveedores)}
            ${tabla('Por obra', r.data.obras)}`;
    },
};
