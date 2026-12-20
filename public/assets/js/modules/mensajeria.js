/**
 * ObraSync - Módulo: Mensajería (correo y Telegram)
 *
 * - Bandeja de conversaciones con hilo y cuadro de respuesta.
 * - Nuevo mensaje a un contacto registrado (correo o Telegram).
 * - Directorio de contactos y vinculación de Telegram por código.
 *
 * Los envíos quedan en cola y los procesa el servicio `mensajeria_worker`;
 * la pantalla se actualiza sola cada pocos segundos.
 */

'use strict';

const SGR_Mensajeria = {
    RUTA: '/mensajeria',
    data: {
        tab: 'conversaciones',
        canales: { EMAIL: false, TELEGRAM: false, WEB: true, AGENTE: false },
        sync: {},
        conversaciones: [],
        contactos: [],
        filtroCanal: '',
        activa: null,   // id de la conversación abierta
        hilo: null,
    },
    timer: null,

    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        }[c]));
    },

    nombreCanal(c) {
        return { EMAIL: 'Correo', TELEGRAM: 'Telegram', WEB: 'Chat web' }[c] || c;
    },

    claseCanal(c) {
        return { EMAIL: 'badge-info', TELEGRAM: 'badge-success', WEB: 'badge-warning' }[c] || 'badge-info';
    },

    can(metodo) {
        return SGR.hasPermission(this.RUTA, metodo);
    },

    // ========================================================
    // CICLO DE VIDA
    // ========================================================
    async init() {
        if (this.timer) clearInterval(this.timer);
        this.data.activa = null;
        this.data.hilo = null;
        this.render();
        this.bindEvents();
        await Promise.all([this.cargarEstado(), this.cargarContactos()]);
        await this.cargarConversaciones();
        this.pintarEstado();

        // Actualización automática mientras la pantalla siga abierta
        this.timer = setInterval(() => {
            if (!document.getElementById('msj-root')) {
                clearInterval(this.timer);
                this.timer = null;
                return;
            }
            this.refrescar();
        }, 8000);
    },

    async refrescar() {
        await this.cargarConversaciones(true);
        if (this.data.activa) await this.cargarHilo(this.data.activa, true);
    },

    // ========================================================
    // RENDER BASE
    // ========================================================
    render() {
        const el = document.getElementById('dynamic-content') || document.getElementById('app-content');
        el.innerHTML = `
        <div id="msj-root">
            <div class="card">
                <div class="card-header">
                    <h3>${SGR.getIcon('mail')} Mensajería</h3>
                    ${this.can('POST') ? '<div style="display:flex;gap:8px"><button class="btn" id="msj-consulta">Consulta de seguimiento</button><button class="btn btn-primary" id="msj-nuevo">+ Nuevo mensaje</button></div>' : ''}
                </div>
                <div class="card-body">
                    <div class="msj-canales" id="msj-canales"></div>
                    <div class="nav-tabs">
                        <button class="nav-tab active" data-tab="conversaciones">${SGR.getIcon('mail')} Conversaciones</button>
                        <button class="nav-tab" data-tab="contactos">${SGR.getIcon('users')} Contactos</button>
                    </div>
                    <div id="msj-panel"></div>
                </div>
            </div>

            <div class="modal-overlay" id="msj-modal-mensaje">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Nuevo mensaje</h3>
                        <button class="modal-close" data-cerrar="msj-modal-mensaje" aria-label="Cerrar">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="msj-m-contacto">Contacto *</label>
                            <select id="msj-m-contacto" class="form-control"></select>
                        </div>
                        <div class="form-group">
                            <label for="msj-m-canal">Canal *</label>
                            <select id="msj-m-canal" class="form-control"></select>
                            <small id="msj-m-ayuda" style="color:var(--gray-500)"></small>
                        </div>
                        <div class="form-group" id="msj-m-asunto-grupo">
                            <label for="msj-m-asunto">Asunto *</label>
                            <input type="text" id="msj-m-asunto" class="form-control" maxlength="200">
                        </div>
                        <div class="form-group">
                            <label for="msj-m-cuerpo">Mensaje *</label>
                            <textarea id="msj-m-cuerpo" class="form-control" rows="6" maxlength="10000"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn" data-cerrar="msj-modal-mensaje">Cancelar</button>
                        <button class="btn btn-primary" id="msj-m-enviar">Enviar</button>
                    </div>
                </div>
            </div>

            <div class="modal-overlay" id="msj-modal-consulta">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Consulta de seguimiento</h3>
                        <button class="modal-close" data-cerrar="msj-modal-consulta" aria-label="Cerrar">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p style="color:var(--gray-500);margin-bottom:12px">Envía un correo al proveedor con preguntas sobre un pedido y un botón para que confirme sin iniciar sesión.</p>
                        <div class="form-group">
                            <label for="msj-q-contacto">Proveedor (contacto con correo) *</label>
                            <select id="msj-q-contacto" class="form-control"></select>
                        </div>
                        <div class="form-group">
                            <label for="msj-q-ref">Referencia del pedido *</label>
                            <input type="text" id="msj-q-ref" class="form-control" maxlength="100" placeholder="Ej: OC-2026-0042">
                        </div>
                        <div class="form-group">
                            <label>Preguntas *</label>
                            <div id="msj-q-preguntas"></div>
                        </div>
                        <div class="form-group">
                            <label for="msj-q-nota">Nota (opcional)</label>
                            <textarea id="msj-q-nota" class="form-control" rows="3" maxlength="500"></textarea>
                        </div>
                        <div id="msj-q-previas"></div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn" data-cerrar="msj-modal-consulta">Cancelar</button>
                        <button class="btn btn-primary" id="msj-q-enviar">Enviar consulta</button>
                    </div>
                </div>
            </div>

            <div class="modal-overlay" id="msj-modal-contacto">
                <div class="modal">
                    <div class="modal-header">
                        <h3 id="msj-c-titulo">Nuevo contacto</h3>
                        <button class="modal-close" data-cerrar="msj-modal-contacto" aria-label="Cerrar">&times;</button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="msj-c-id">
                        <div class="form-group">
                            <label for="msj-c-nombre">Nombre *</label>
                            <input type="text" id="msj-c-nombre" class="form-control" maxlength="150">
                        </div>
                        <div class="form-group">
                            <label for="msj-c-org">Organización</label>
                            <input type="text" id="msj-c-org" class="form-control" maxlength="150" placeholder="Ej: Proveedor, mandante...">
                        </div>
                        <div class="form-group">
                            <label for="msj-c-email">Correo electrónico</label>
                            <input type="email" id="msj-c-email" class="form-control" maxlength="254">
                        </div>
                        <div class="form-group" id="msj-c-usuario-grupo">
                            <label for="msj-c-usuario">Cuenta del portal (chat web)</label>
                            <select id="msj-c-usuario" class="form-control"></select>
                            <small style="color:var(--gray-500)">Solo usuarios con rol «Proveedor» que aún no tienen contacto. Se crean en Administración → Usuarios.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn" data-cerrar="msj-modal-contacto">Cancelar</button>
                        <button class="btn btn-primary" id="msj-c-guardar">Guardar</button>
                    </div>
                </div>
            </div>

            <div class="modal-overlay" id="msj-modal-vinculo">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Vincular Telegram</h3>
                        <button class="modal-close" data-cerrar="msj-modal-vinculo" aria-label="Cerrar">&times;</button>
                    </div>
                    <div class="modal-body" id="msj-vinculo-cuerpo"></div>
                    <div class="modal-footer">
                        <button class="btn btn-primary" data-cerrar="msj-modal-vinculo">Listo</button>
                    </div>
                </div>
            </div>
        </div>`;
        this.iconos();
        this.pintarPanel();
    },

    iconos() {
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    bindEvents() {
        const root = document.getElementById('msj-root');

        root.addEventListener('click', (e) => {
            const tab = e.target.closest('[data-tab]');
            if (tab) return this.cambiarTab(tab.dataset.tab);

            const cerrar = e.target.closest('[data-cerrar]');
            if (cerrar) return this.cerrarModal(cerrar.dataset.cerrar);

            if (e.target.classList.contains('modal-overlay')) {
                e.target.classList.remove('active');
            }
        });

        document.getElementById('msj-nuevo')?.addEventListener('click', () => this.abrirNuevoMensaje());
        document.getElementById('msj-consulta')?.addEventListener('click', () => this.abrirConsulta());
        document.getElementById('msj-q-enviar').addEventListener('click', () => this.enviarConsulta());
        document.getElementById('msj-q-contacto').addEventListener('change', () => this.cargarConsultasPrevias());
        document.getElementById('msj-m-enviar').addEventListener('click', () => this.enviarNuevo());
        document.getElementById('msj-m-contacto').addEventListener('change', () => this.actualizarCanales());
        document.getElementById('msj-m-canal').addEventListener('change', () => this.actualizarCanales(true));
        document.getElementById('msj-c-guardar').addEventListener('click', () => this.guardarContacto());
    },

    abrirModal(id) { document.getElementById(id).classList.add('active'); },
    cerrarModal(id) { document.getElementById(id).classList.remove('active'); },

    cambiarTab(tab) {
        this.data.tab = tab;
        document.querySelectorAll('#msj-root .nav-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
        this.pintarPanel();
    },

    // ========================================================
    // CARGA DE DATOS
    // ========================================================
    async cargarEstado() {
        const r = await SGR.api('/api/mensajeria/estado');
        if (r && r.success) {
            this.data.canales = r.data.canales;
            this.data.sync = r.data.sincronizacion;
        }
    },

    async cargarContactos() {
        const r = await SGR.api('/api/mensajeria/contactos');
        if (r && r.success) this.data.contactos = r.data.contactos;
    },

    async cargarConversaciones(silencioso = false) {
        const q = this.data.filtroCanal ? `?canal=${encodeURIComponent(this.data.filtroCanal)}` : '';
        const r = await SGR.api('/api/mensajeria/conversaciones' + q);
        if (r && r.success) {
            this.data.conversaciones = r.data.conversaciones;
            if (this.data.tab === 'conversaciones') this.pintarLista();
        } else if (!silencioso) {
            SGR.toast((r && r.message) || 'No se pudieron cargar las conversaciones.', 'error');
        }
    },

    async cargarHilo(id, silencioso = false) {
        const r = await SGR.api('/api/mensajeria/mensajes?conversacion=' + encodeURIComponent(id));
        if (r && r.success) {
            const cambio = !this.data.hilo || this.data.hilo.mensajes.length !== r.data.mensajes.length
                || JSON.stringify(this.data.hilo.mensajes.map(m => m.estado)) !== JSON.stringify(r.data.mensajes.map(m => m.estado));
            this.data.hilo = r.data;
            if (this.data.tab === 'conversaciones' && (cambio || !silencioso)) this.pintarHilo(!silencioso);
        } else if (!silencioso) {
            SGR.toast((r && r.message) || 'No se pudo cargar la conversación.', 'error');
        }
    },

    // ========================================================
    // ESTADO DE CANALES
    // ========================================================
    pintarEstado() {
        const el = document.getElementById('msj-canales');
        if (!el) return;
        const chip = (nombre, canal) => {
            const ok = this.data.canales[canal];
            const err = this.data.sync[canal] && this.data.sync[canal].error;
            const cls = !ok ? 'badge-danger' : (err ? 'badge-warning' : 'badge-success');
            const txt = !ok ? 'no configurado' : (err ? 'con errores' : 'activo');
            const tip = err ? ` title="${this.esc(err)}"` : '';
            return `<span class="badge ${cls}"${tip}>${nombre}: ${txt}</span>`;
        };
        const agente = this.data.canales.AGENTE;
        const errAg = this.data.sync.AGENTE && this.data.sync.AGENTE.error;
        const chipAgente = `<span class="badge ${!agente ? 'badge-danger' : (errAg ? 'badge-warning' : 'badge-success')}"${errAg ? ` title="${this.esc(errAg)}"` : ''}>Agente IA: ${!agente ? 'no configurado' : (errAg ? 'con errores' : 'activo')}</span>`;
        el.innerHTML = chip('Correo', 'EMAIL') + ' ' + chip('Telegram', 'TELEGRAM') + ' ' + chipAgente;
    },

    // ========================================================
    // PANEL: CONVERSACIONES
    // ========================================================
    pintarPanel() {
        const panel = document.getElementById('msj-panel');
        if (!panel) return;
        if (this.data.tab === 'contactos') {
            this.pintarContactos();
            return;
        }
        panel.innerHTML = `
            <div class="msj-layout">
                <div class="msj-lista-wrap">
                    <select id="msj-filtro" class="form-control" aria-label="Filtrar por canal">
                        <option value="">Todos los canales</option>
                        <option value="EMAIL">Correo</option>
                        <option value="TELEGRAM">Telegram</option>
                        <option value="WEB">Chat web</option>
                    </select>
                    <div id="msj-lista" class="msj-lista"></div>
                </div>
                <div class="msj-hilo-wrap" id="msj-hilo"></div>
            </div>`;
        const filtro = document.getElementById('msj-filtro');
        filtro.value = this.data.filtroCanal;
        filtro.addEventListener('change', async () => {
            this.data.filtroCanal = filtro.value;
            await this.cargarConversaciones();
        });
        this.pintarLista();
        this.pintarHilo(true);
    },

    pintarLista() {
        const el = document.getElementById('msj-lista');
        if (!el) return;
        if (!this.data.conversaciones.length) {
            el.innerHTML = '<div class="msj-vacio">Aún no hay conversaciones.<br>Usa «Nuevo mensaje» para escribir a un contacto.</div>';
            return;
        }
        el.innerHTML = this.data.conversaciones.map(c => {
            const canal = this.nombreCanal(c.canal);
            const titulo = c.canal === 'EMAIL' && c.asunto ? c.asunto : canal;
            const fecha = c.ultimoMensajeEn ? new Date(c.ultimoMensajeEn).toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }) : '';
            return `
            <button type="button" class="msj-item ${c.id === this.data.activa ? 'activa' : ''}" onclick="SGR_Mensajeria.abrir(${Number(c.id)})">
                <span class="msj-item-top">
                    <strong>${this.esc(c.contacto)}</strong>
                    <span class="badge ${this.claseCanal(c.canal)}">${canal}</span>
                </span>
                <span class="msj-item-asunto">${this.esc(titulo)}</span>
                <span class="msj-item-vista">${this.esc(c.vista || '')}</span>
                <span class="msj-item-fecha">${this.esc(fecha)}</span>
            </button>`;
        }).join('');
    },

    async abrir(id) {
        this.data.activa = id;
        this.data.hilo = null;
        this.pintarLista();
        await this.cargarHilo(id);
    },

    pintarHilo(irAlFinal) {
        const el = document.getElementById('msj-hilo');
        if (!el) return;
        const h = this.data.hilo;
        if (!h) {
            el.innerHTML = '<div class="msj-vacio">Selecciona una conversación.</div>';
            return;
        }
        const c = h.conversacion;
        const canal = this.nombreCanal(c.canal);

        const mensajes = h.mensajes.map(m => {
            const saliente = m.direccion === 'SALIENTE';
            const fecha = m.fecha ? new Date(m.fecha).toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }) : '';
            const quien = saliente
                ? (m.remitente === 'AGENTE' ? 'Agente' : (m.usuario || 'Usuario'))
                : c.contacto;
            let estado = '';
            if (saliente) {
                const mapa = {
                    EN_COLA:  ['badge-warning', 'En cola'],
                    ENVIANDO: ['badge-warning', 'Enviando'],
                    ENVIADO:  ['badge-success', 'Enviado'],
                    FALLIDO:  ['badge-danger', 'Falló'],
                };
                const [cls, txt] = mapa[m.estado] || ['badge-info', m.estado];
                estado = `<span class="badge ${cls}">${txt}</span>`;
                if (m.estado === 'FALLIDO' && m.error) estado += `<small class="msj-error">${this.esc(m.error)}</small>`;
            }
            const adjuntos = (m.adjuntos || []).map(a =>
                `<a class="msj-adjunto" href="/correo-ai/adjunto?id=${+a.id}" target="_blank" rel="noopener">📎 ${this.esc(a.nombre)}</a>`
            ).join(' ');
            return `
            <div class="msj-msg ${saliente ? 'saliente' : 'entrante'}">
                <div class="msj-msg-meta">${this.esc(quien)} · ${this.esc(fecha)} ${estado}</div>
                <div class="msj-msg-cuerpo">${this.esc(m.cuerpo)}</div>
                ${adjuntos ? `<div class="msj-msg-adjuntos">${adjuntos}</div>` : ''}
            </div>`;
        }).join('') || '<div class="msj-vacio">Sin mensajes.</div>';

        el.innerHTML = `
            <div class="msj-hilo-cab">
                <div>
                    <strong>${this.esc(c.contacto)}</strong>
                    <span class="badge ${this.claseCanal(c.canal)}">${canal}</span>
                    ${this.controlAtencion(c)}
                </div>
                ${c.asunto ? `<div class="msj-hilo-asunto">${this.esc(c.asunto)}</div>` : ''}
            </div>
            <div class="msj-mensajes" id="msj-mensajes">${mensajes}</div>
            ${this.can('POST') ? `
            <div class="msj-responder">
                <textarea id="msj-resp" class="form-control" rows="3" maxlength="10000" placeholder="${c.canal === 'WEB' && c.atencion !== 'PERSONA' ? 'Al responder tomas la conversación y el agente deja de contestar.' : 'Escribe tu respuesta (Enter para enviar, Shift+Enter para salto de línea)'}"></textarea>
                <button class="btn btn-primary" id="msj-resp-enviar">Enviar</button>
            </div>` : ''}`;

        const caja = document.getElementById('msj-mensajes');
        if (caja && irAlFinal) caja.scrollTop = caja.scrollHeight;
        document.getElementById('msj-resp-enviar')?.addEventListener('click', () => this.responder());
        document.getElementById('msj-resp')?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                this.responder();
            }
        });
    },

    /** Chat web: quién atiende y botón para tomar la conversación o devolverla al agente. */
    controlAtencion(c) {
        if (c.canal !== 'WEB') return '';
        const persona = c.atencion === 'PERSONA';
        const sinAgente = !persona && !this.data.canales.AGENTE;
        let html = `<span class="badge ${persona ? 'badge-success' : (sinAgente ? 'badge-warning' : 'badge-info')}">${persona ? 'Atiende una persona' : (sinAgente ? 'Sin atender (agente no configurado)' : 'Atiende el agente')}</span>`;
        if (this.can('PUT')) {
            html += persona
                ? (this.data.canales.AGENTE ? ` <button class="btn btn-sm" onclick="SGR_Mensajeria.cambiarAtencion(${Number(c.id)}, 'AGENTE')">Devolver al agente</button>` : '')
                : ` <button class="btn btn-sm btn-primary" onclick="SGR_Mensajeria.cambiarAtencion(${Number(c.id)}, 'PERSONA')">Tomar conversación</button>`;
        }
        return html;
    },

    async cambiarAtencion(id, atencion) {
        const r = await SGR.api('/api/mensajeria/conversaciones', { method: 'PUT', body: { id, atencion } });
        if (r && r.success) {
            SGR.toast(atencion === 'PERSONA' ? 'Tomaste la conversación.' : 'Conversación devuelta al agente.', 'success');
            await this.cargarHilo(id);
            await this.cargarConversaciones(true);
        } else {
            SGR.toast((r && r.message) || 'No se pudo cambiar la atención.', 'error');
        }
    },

    async responder() {
        const h = this.data.hilo;
        const caja = document.getElementById('msj-resp');
        const cuerpo = caja.value.trim();
        if (!h || !cuerpo) {
            SGR.toast('Escribe un mensaje antes de enviar.', 'warning');
            return;
        }
        const btn = document.getElementById('msj-resp-enviar');
        btn.disabled = true;
        const r = await SGR.api('/api/mensajeria/mensajes', {
            method: 'POST',
            body: {
                idContacto: h.conversacion.idContacto,
                canal: h.conversacion.canal,
                idConversacion: h.conversacion.id,
                cuerpo,
            },
        });
        btn.disabled = false;
        if (r && r.success) {
            caja.value = '';
            await this.cargarHilo(h.conversacion.id);
            await this.cargarConversaciones(true);
        } else {
            SGR.toast((r && r.message) || 'No se pudo enviar el mensaje.', 'error');
        }
    },

    // ========================================================
    // NUEVO MENSAJE
    // ========================================================
    abrirNuevoMensaje() {
        if (!this.data.contactos.length) {
            SGR.toast('Primero crea un contacto en la pestaña «Contactos».', 'warning');
            this.cambiarTab('contactos');
            return;
        }
        const sel = document.getElementById('msj-m-contacto');
        sel.innerHTML = this.data.contactos.map(c =>
            `<option value="${Number(c.id)}">${this.esc(c.nombre)}${c.organizacion ? ' — ' + this.esc(c.organizacion) : ''}</option>`).join('');
        document.getElementById('msj-m-asunto').value = '';
        document.getElementById('msj-m-cuerpo').value = '';
        this.actualizarCanales();
        this.abrirModal('msj-modal-mensaje');
    },

    /** Canales disponibles según el contacto elegido y la configuración del servidor. */
    actualizarCanales(soloAsunto = false) {
        const canalSel = document.getElementById('msj-m-canal');
        if (!soloAsunto) {
            const c = this.data.contactos.find(x => x.id === Number(document.getElementById('msj-m-contacto').value));
            const opciones = [];
            if (c && c.email && this.data.canales.EMAIL) opciones.push(['EMAIL', 'Correo']);
            if (c && c.telegram && this.data.canales.TELEGRAM) opciones.push(['TELEGRAM', 'Telegram']);
            if (c && c.idUsuario) opciones.push(['WEB', 'Chat web']);
            canalSel.innerHTML = opciones.map(([v, t]) => `<option value="${v}">${t}</option>`).join('');

            const ayuda = document.getElementById('msj-m-ayuda');
            if (!opciones.length) {
                const motivos = [];
                if (c && !c.email) motivos.push('no tiene correo');
                else if (!this.data.canales.EMAIL) motivos.push('el correo no está configurado');
                if (c && !c.idUsuario) motivos.push('no tiene cuenta del portal');
                if (c && !c.telegram) motivos.push('no vinculó Telegram');
                else if (!this.data.canales.TELEGRAM) motivos.push('Telegram no está configurado');
                ayuda.textContent = 'Sin canales disponibles: ' + motivos.join(' y ') + '.';
            } else {
                ayuda.textContent = '';
            }
        }
        document.getElementById('msj-m-asunto-grupo').style.display = canalSel.value === 'EMAIL' ? '' : 'none';
    },

    async enviarNuevo() {
        const canal = document.getElementById('msj-m-canal').value;
        const cuerpo = document.getElementById('msj-m-cuerpo').value.trim();
        const asunto = document.getElementById('msj-m-asunto').value.trim();
        if (!canal) return SGR.toast('El contacto no tiene un canal disponible.', 'warning');
        if (canal === 'EMAIL' && !asunto) return SGR.toast('El asunto es obligatorio.', 'warning');
        if (!cuerpo) return SGR.toast('Escribe el mensaje.', 'warning');

        const btn = document.getElementById('msj-m-enviar');
        btn.disabled = true;
        const r = await SGR.api('/api/mensajeria/mensajes', {
            method: 'POST',
            body: {
                idContacto: Number(document.getElementById('msj-m-contacto').value),
                canal, cuerpo,
                asunto: canal === 'EMAIL' ? asunto : undefined,
            },
        });
        btn.disabled = false;
        if (r && r.success) {
            this.cerrarModal('msj-modal-mensaje');
            SGR.toast('Mensaje en cola de envío.', 'success');
            this.cambiarTab('conversaciones');
            await this.cargarConversaciones();
            await this.abrir(r.data.idConversacion);
        } else {
            SGR.toast((r && r.message) || 'No se pudo enviar el mensaje.', 'error');
        }
    },

    // ========================================================
    // CONSULTA DE SEGUIMIENTO (correo con botón de confirmación)
    // ========================================================
    async abrirConsulta() {
        const conCorreo = this.data.contactos.filter(c => c.email);
        if (!this.data.canales.EMAIL) return SGR.toast('El correo no está configurado en el servidor.', 'warning');
        if (!conCorreo.length) {
            SGR.toast('Necesitas un contacto con correo en la pestaña «Contactos».', 'warning');
            return this.cambiarTab('contactos');
        }
        const r = await SGR.api('/api/mensajeria/consultas');
        if (!r || !r.success) return SGR.toast((r && r.message) || 'No se pudo cargar el catálogo.', 'error');
        this.data.catalogo = r.data.catalogo;
        document.getElementById('msj-q-contacto').innerHTML = conCorreo.map(c =>
            `<option value="${Number(c.id)}">${this.esc(c.nombre)} — ${this.esc(c.email)}</option>`).join('');
        document.getElementById('msj-q-preguntas').innerHTML = Object.entries(r.data.catalogo).map(([cod, txt], i) =>
            `<label style="display:flex;gap:8px;align-items:center;margin:4px 0"><input type="checkbox" name="msj-q-preg" value="${this.esc(cod)}" ${i < 2 ? 'checked' : ''}> ${this.esc(txt)}</label>`).join('');
        document.getElementById('msj-q-ref').value = '';
        document.getElementById('msj-q-nota').value = '';
        this.abrirModal('msj-modal-consulta');
        this.cargarConsultasPrevias();
    },

    async cargarConsultasPrevias() {
        const box = document.getElementById('msj-q-previas');
        const id = document.getElementById('msj-q-contacto').value;
        box.innerHTML = '';
        const r = await SGR.api('/api/mensajeria/consultas?contacto=' + encodeURIComponent(id));
        if (!r || !r.success || !r.data.consultas.length) return;
        const cat = r.data.catalogo;
        const estados = { PENDIENTE: 'Pendiente', RESPONDIDA: 'Respondida', VENCIDA: 'Vencida' };
        box.innerHTML = '<label>Consultas anteriores</label>' + r.data.consultas.map(c => {
            const detalle = c.respuestas
                ? ' — ' + c.preguntas.map(p => `${this.esc(cat[p] || p).replace(/^¿El pedido ya fue |\?$/g, '')}: ${c.respuestas[p] ? 'Sí' : 'No'}`).join(', ')
                : '';
            return `<div style="font-size:13px;margin:3px 0"><strong>${this.esc(c.referencia)}</strong> · ${estados[c.estado] || this.esc(c.estado)}${detalle}</div>`;
        }).join('');
    },

    async enviarConsulta() {
        const preguntas = [...document.querySelectorAll('input[name="msj-q-preg"]:checked')].map(i => i.value);
        const referencia = document.getElementById('msj-q-ref').value.trim();
        if (!referencia) return SGR.toast('Indica la referencia del pedido.', 'warning');
        if (!preguntas.length) return SGR.toast('Elige al menos una pregunta.', 'warning');
        const btn = document.getElementById('msj-q-enviar');
        btn.disabled = true;
        const r = await SGR.api('/api/mensajeria/consultas', {
            method: 'POST',
            body: {
                idContacto: Number(document.getElementById('msj-q-contacto').value),
                referencia, preguntas,
                nota: document.getElementById('msj-q-nota').value.trim() || undefined,
            },
        });
        btn.disabled = false;
        if (r && r.success) {
            this.cerrarModal('msj-modal-consulta');
            SGR.toast('Consulta en cola de envío.', 'success');
            this.cambiarTab('conversaciones');
            await this.cargarConversaciones();
            await this.abrir(r.data.idConversacion);
        } else {
            SGR.toast((r && r.message) || 'No se pudo enviar la consulta.', 'error');
        }
    },

    // ========================================================
    // PANEL: CONTACTOS
    // ========================================================
    pintarContactos() {
        const panel = document.getElementById('msj-panel');
        if (!panel) return;
        const filas = this.data.contactos.map(c => {
            const tg = c.telegram
                ? '<span class="badge badge-success">Vinculado</span>'
                : (c.codigoVigente ? '<span class="badge badge-warning">Código pendiente</span>' : '<span class="badge badge-info">Sin vincular</span>');
            const id = Number(c.id);
            return `
            <tr>
                <td>${this.esc(c.nombre)}</td>
                <td>${this.esc(c.organizacion || '-')}</td>
                <td>${this.esc(c.email || '-')}</td>
                <td>${tg}</td>
                <td>${c.usuarioEmail ? `<span class="badge badge-success" title="${this.esc(c.usuarioEmail)}">Con acceso</span>` : '<span class="badge badge-info">Sin acceso</span>'}</td>
                <td>
                    ${SGR.permBtn(this.RUTA, 'PUT', `<button class="btn btn-sm btn-primary btn-icon" onclick="SGR_Mensajeria.editarContacto(${id})" title="Editar">✎</button>`)}
                    ${this.can('POST') && this.data.canales.TELEGRAM && !c.telegram
                        ? `<button class="btn btn-sm btn-icon" style="background:var(--gray-700);color:white;" onclick="SGR_Mensajeria.vincular(${id})" title="Vincular Telegram">🔗</button>` : ''}
                    ${SGR.permBtn(this.RUTA, 'DELETE', `<button class="btn btn-sm btn-danger btn-icon" onclick="SGR_Mensajeria.baja(${id})" title="Dar de baja">✕</button>`)}
                </td>
            </tr>`;
        }).join('') || '<tr><td colspan="6" style="text-align:center;padding:32px;color:var(--gray-400);">Sin contactos todavía.</td></tr>';

        panel.innerHTML = `
            <div style="display:flex;justify-content:flex-end;margin-bottom:12px;">
                ${this.can('POST') ? '<button class="btn btn-primary" id="msj-nuevo-contacto">+ Nuevo contacto</button>' : ''}
            </div>
            <div class="table-container">
                <table>
                    <thead><tr><th>Nombre</th><th>Organización</th><th>Correo</th><th>Telegram</th><th>Portal</th><th>Acciones</th></tr></thead>
                    <tbody>${filas}</tbody>
                </table>
            </div>`;
        document.getElementById('msj-nuevo-contacto')?.addEventListener('click', () => this.nuevoContacto());
    },

    /** Carga las cuentas Proveedor disponibles; `actual` es la ya vinculada (si hay). */
    async cargarUsuariosPortal(idContacto, actual) {
        const sel = document.getElementById('msj-c-usuario');
        const r = await SGR.api('/api/mensajeria/usuarios-portal' + (idContacto ? '?contacto=' + encodeURIComponent(idContacto) : ''));
        const lista = (r && r.success) ? r.data.usuarios : [];
        sel.innerHTML = '<option value="">Sin acceso al portal</option>' + lista.map(u =>
            `<option value="${this.esc(u.id)}">${this.esc(u.email)}${u.nombre ? ' — ' + this.esc(u.nombre) : ''}</option>`).join('');
        sel.value = actual || '';
        // Sin permiso PUT no se puede cambiar el vínculo
        sel.disabled = !this.can('PUT') && !!idContacto;
    },

    async nuevoContacto() {
        document.getElementById('msj-c-titulo').textContent = 'Nuevo contacto';
        ['msj-c-id', 'msj-c-nombre', 'msj-c-org', 'msj-c-email'].forEach(i => document.getElementById(i).value = '');
        await this.cargarUsuariosPortal(null, '');
        this.abrirModal('msj-modal-contacto');
    },

    async editarContacto(id) {
        const c = this.data.contactos.find(x => x.id === id);
        if (!c) return;
        document.getElementById('msj-c-titulo').textContent = 'Editar contacto';
        document.getElementById('msj-c-id').value = c.id;
        document.getElementById('msj-c-nombre').value = c.nombre || '';
        document.getElementById('msj-c-org').value = c.organizacion || '';
        document.getElementById('msj-c-email').value = c.email || '';
        await this.cargarUsuariosPortal(c.id, c.idUsuario || '');
        this.abrirModal('msj-modal-contacto');
    },

    async guardarContacto() {
        const id = document.getElementById('msj-c-id').value;
        const body = {
            nombre: document.getElementById('msj-c-nombre').value.trim(),
            organizacion: document.getElementById('msj-c-org').value.trim(),
            email: document.getElementById('msj-c-email').value.trim(),
            idUsuario: document.getElementById('msj-c-usuario').value,
        };
        if (!body.nombre) return SGR.toast('El nombre es obligatorio.', 'warning');
        if (id) body.id = Number(id);

        const r = await SGR.api('/api/mensajeria/contactos', { method: id ? 'PUT' : 'POST', body });
        if (r && r.success) {
            this.cerrarModal('msj-modal-contacto');
            SGR.toast(r.message || 'Contacto guardado.', 'success');
            await this.cargarContactos();
            this.pintarContactos();
        } else {
            SGR.toast((r && r.message) || 'No se pudo guardar el contacto.', 'error');
        }
    },

    async baja(id) {
        const c = this.data.contactos.find(x => x.id === id);
        if (!c || !confirm(`¿Dar de baja a "${c.nombre}"? Sus conversaciones se conservan.`)) return;
        const r = await SGR.api('/api/mensajeria/contactos', { method: 'DELETE', body: { id } });
        if (r && r.success) {
            SGR.toast('Contacto dado de baja.', 'success');
            await this.cargarContactos();
            this.pintarContactos();
        } else {
            SGR.toast((r && r.message) || 'No se pudo dar de baja.', 'error');
        }
    },

    async vincular(id) {
        const r = await SGR.api('/api/mensajeria/contactos/vinculo-telegram', { method: 'POST', body: { id } });
        if (!r || !r.success) {
            SGR.toast((r && r.message) || 'No se pudo generar el código.', 'error');
            return;
        }
        const d = r.data;
        document.getElementById('msj-vinculo-cuerpo').innerHTML = `
            <p>Pide al contacto que abra el bot de Telegram y envíe este comando (vale ${Number(d.horas)} horas y se usa una sola vez):</p>
            <p><code style="font-size:1.1rem;padding:6px 10px;background:var(--gray-100);border-radius:6px;display:inline-block;">${this.esc(d.comando)}</code></p>
            ${d.enlace ? `<p>O que abra este enlace:<br><a href="${this.esc(d.enlace)}" target="_blank" rel="noopener noreferrer">${this.esc(d.enlace)}</a></p>` : ''}
            <p style="color:var(--gray-500);font-size:0.85rem;">Cuando el contacto lo envíe, el estado pasará a «Vinculado» en unos segundos.</p>`;
        this.abrirModal('msj-modal-vinculo');
        await this.cargarContactos();
    },
};
