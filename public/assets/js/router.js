/**
 * SGR Base - Router SPA del lado cliente
 * Carga los módulos de forma asíncrona según la ruta seleccionada.
 *
 * Para agregar un módulo: registrar la ruta en `modules` (qué función
 * inicializa la vista) y en `scriptMap` (qué archivo JS cargar bajo demanda).
 */

'use strict';

const SGR_Router = {
    // Mapeo de rutas a módulos JS
    modules: {
        '/admin/agente': () => SGR_Agente.init(),
        '/correo-ai': () => CorreoAI.init(),
        '/admin/modulos': () => SGR_Modulos.init(),
        '/admin/usuarios': () => SGR_Usuarios.init(),
        '/admin/roles': () => SGR_Roles.init(),
        '/dashboard': () => SGR_Router.loadDashboard(),
        '/auditoria': () => SGR_Auditoria.init(),
        '/mensajeria': () => SGR_Mensajeria.init(),
        '/pedidos': () => SGR_Pedidos.init(),
        '/chat-agente': () => SGR_ChatAgente.init(),
        '/orquestador': () => SGR_Orquestador.init(),
        '/proveedores': () => SGR_Proveedores.init(),
        '/obras': () => SGR_Obras.init(),
        '/portal': () => SGR_Portal.init(),
        '/ordenes-compra': () => SGR_OrdenesCompra.init(),
        '/guias-despacho': () => SGR_GuiasDespacho.init(),
    },

    // Mapeo de rutas a archivos JS (carga perezosa)
    scriptMap: {
        '/admin/agente': '/assets/js/modules/agente.js',
        '/correo-ai': '/assets/js/modules/correo-ai.js',
        '/admin/modulos': '/assets/js/modules/modulos.js',
        '/admin/usuarios': '/assets/js/modules/usuarios.js',
        '/admin/roles': '/assets/js/modules/roles.js',
        '/auditoria': '/assets/js/modules/auditoria.js',
        '/mensajeria': '/assets/js/modules/mensajeria.js',
        '/pedidos': '/assets/js/modules/pedidos.js',
        '/chat-agente': '/assets/js/modules/chat-agente.js',
        '/orquestador': '/assets/js/modules/orquestador.js',
        '/proveedores': '/assets/js/modules/proveedores.js',
        '/obras': '/assets/js/modules/obras.js',
        '/portal': '/assets/js/modules/portal.js',
        '/ordenes-compra': '/assets/js/modules/ordenes-compra.js',
        '/guias-despacho': '/assets/js/modules/guias-despacho.js',
    },

    /**
     * Resolver ruta y cargar módulo correspondiente
     */
    resolve(ruta) {
        const contentEl = document.getElementById('dynamic-content')
                       || document.getElementById('app-content');

        if (!contentEl) return;

        const loader = this.modules[ruta];

        if (loader) {
            this.ensureModuleLoaded(ruta, () => {
                loader();
            });
        } else {
            contentEl.innerHTML = `
                <div class="welcome-card">
                    <h3>Módulo en desarrollo</h3>
                    <p>El módulo para la ruta <code>${this.esc(ruta)}</code> está en construcción.</p>
                </div>
            `;
        }
    },

    /**
     * Cargar script de módulo dinámicamente
     */
    ensureModuleLoaded(ruta, callback) {
        const src = this.scriptMap[ruta];
        if (!src) {
            callback();
            return;
        }

        // Verificar si ya se cargó (buscar por inicio del src, sin query string)
        const existingScript = document.querySelector(`script[src^="${src}"]`);
        if (existingScript) {
            callback();
            return;
        }

        const script = document.createElement('script');
        script.src = src + '?v=' + Date.now();
        script.onload = callback;
        script.onerror = () => {
            console.error('Error cargando módulo:', src);
            SGR.toast('Error al cargar módulo.', 'error');
        };
        document.body.appendChild(script);
    },

    /** Escapar texto antes de insertarlo en innerHTML. */
    esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        }[c]));
    },

    /**
     * Dashboard principal: KPIs del sistema, accesos rápidos según permisos
     * y últimos eventos de auditoría.
     */
    async loadDashboard() {
        const contentEl = document.getElementById('dynamic-content')
                       || document.getElementById('app-content');

        const operacion = [
            { ruta: '/pedidos', icono: 'truck', label: 'Pedidos', detalle: 'Seguir despachos y entregas' },
            { ruta: '/ordenes-compra', icono: 'files', label: 'Órdenes de compra', detalle: 'Consultar documentos' },
            { ruta: '/obras', icono: 'building-2', label: 'Obras', detalle: 'Revisar horarios de recepción' },
            { ruta: '/chat-agente', icono: 'messages-square', label: 'Chat con el agente', detalle: 'Analizar el abastecimiento' },
        ].filter(a => SGR.hasPermission(a.ruta, 'GET'));
        const atajos = [
            { ruta: '/admin/usuarios', api: '/api/admin/usuarios', icono: 'users', label: 'Gestionar Usuarios' },
            { ruta: '/admin/roles', api: '/api/admin/roles', icono: 'key', label: 'Gestionar Roles' },
            { ruta: '/admin/modulos', api: '/api/admin/modulos', icono: 'layout-grid', label: 'Gestor de Módulos' },
            { ruta: '/auditoria', api: '/api/auditoria', icono: 'shield', label: 'Auditoría' },
        ].filter(a => SGR.hasPermission(a.ruta, 'GET'));

        const panel = document.createElement('section');
        panel.className = 'inicio-obra';
        contentEl.replaceChildren(panel);
        panel.innerHTML = `
            <header class="inicio-titulo">
                <h3>Panel general</h3>
            </header>
            ${operacion.length ? `
            <nav class="inicio-operacion" aria-label="Accesos de operación">
                ${operacion.map(a => `
                    <a href="#" class="dash-shortcut" data-ruta="${a.ruta}">
                        <span class="dash-shortcut-icon">${SGR.getIcon(a.icono)}</span>
                        <span class="dash-shortcut-label">${a.label}</span>
                        <span class="inicio-detalle">${a.detalle}</span>
                        ${SGR.getIcon('arrow-up-right')}
                    </a>`).join('')}
            </nav>` : ''}

            <div class="card inicio-sistema">
            <div class="card-header"><h3>Resumen del sistema</h3></div>
            <div class="stat-cards">
                <div class="stat-card">
                    <span class="stat-card-icon is-success">${SGR.getIcon('users')}</span>
                    <div>
                        <div class="stat-card-value" id="dash-usuarios">-</div>
                        <div class="stat-card-label">Usuarios activos</div>
                    </div>
                </div>
                <div class="stat-card">
                    <span class="stat-card-icon is-primary">${SGR.getIcon('key')}</span>
                    <div>
                        <div class="stat-card-value" id="dash-roles">-</div>
                        <div class="stat-card-label">Roles</div>
                    </div>
                </div>
                <div class="stat-card">
                    <span class="stat-card-icon is-warning">${SGR.getIcon('layout-grid')}</span>
                    <div>
                        <div class="stat-card-value" id="dash-modulos">-</div>
                        <div class="stat-card-label">Módulos habilitados</div>
                    </div>
                </div>
                <div class="stat-card">
                    <span class="stat-card-icon is-gray">${SGR.getIcon('shield')}</span>
                    <div>
                        <div class="stat-card-value" id="dash-eventos">-</div>
                        <div class="stat-card-label">Eventos de auditoría hoy</div>
                    </div>
                </div>
            </div>

            ${atajos.length ? `
            <nav class="inicio-admin" aria-label="Administración">
                ${atajos.map(a => `<a href="#" data-ruta="${a.ruta}">${SGR.getIcon(a.icono)}${a.label}</a>`).join('')}
            </nav>` : ''}
            </div>

            <div class="card">
                <div class="card-header"><h3>Actividad reciente</h3></div>
                <div class="card-body">
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th>IP</th></tr>
                            </thead>
                            <tbody id="dash-ultimos">
                                <tr><td colspan="5" class="text-center">Cargando...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        `;

        panel.querySelectorAll('a[data-ruta]').forEach(enlace => {
            enlace.onclick = e => {
                e.preventDefault();
                SGR.navigate(enlace.dataset.ruta, '/api' + enlace.dataset.ruta);
            };
        });
        if (SGR.hasPermission('/correo-ai','GET')) {
            const aviso = document.createElement('button');
            aviso.className = 'inicio-correo';
            aviso.innerHTML = `${SGR.getIcon('inbox')}<span>Correo y revisión</span>${SGR.getIcon('chevron-right')}`;
            aviso.onclick = () => SGR.navigate('/correo-ai','/api/correo-ai');
            panel.querySelector('.inicio-titulo').append(aviso);
            const actualizar = async () => {
                const r=await SGR.api('/api/correo-ai?resumen=1');
                const pendientes = Number(r?.data?.Pendientes);
                const alertas = r?.data?.alertas?.length;
                if (r?.success && Number.isFinite(pendientes) && Number.isInteger(alertas)) {
                    aviso.querySelector('span').textContent = `${pendientes} ${pendientes === 1 ? 'correo' : 'correos'} por revisar · ${alertas} ${alertas === 1 ? 'pedido con alertas' : 'pedidos con alertas'}`;
                    aviso.classList.toggle('con-pendientes', pendientes + alertas > 0);
                } else {
                    aviso.querySelector('span').textContent = 'Correo y revisión · Resumen no disponible';
                    aviso.classList.remove('con-pendientes');
                }
            };
            actualizar();
            const timer=setInterval(() => aviso.isConnected ? actualizar() : clearInterval(timer),30000);
        }
        if (typeof lucide !== 'undefined') lucide.createIcons();

        try {
            const r = await SGR.api('/api/dashboard');
            if (!panel.isConnected) return;
            if (!r?.success) {
                panel.querySelector('#dash-ultimos').innerHTML = '<tr><td colspan="5">Resumen no disponible. Vuelve a abrir Inicio para reintentar.</td></tr>';
                return;
            }
            if (r.success) {
                const d = r.data;
                document.getElementById('dash-usuarios').textContent = d.totalUsuariosActivos;
                document.getElementById('dash-roles').textContent = d.totalRoles;
                document.getElementById('dash-modulos').textContent = d.totalModulos;
                document.getElementById('dash-eventos').textContent = d.eventosHoy;

                const tbody = document.getElementById('dash-ultimos');
                if (d.ultimosEventos && d.ultimosEventos.length) {
                    tbody.innerHTML = d.ultimosEventos.map(e => {
                        const fecha = e.FechaCreacion ? new Date(e.FechaCreacion).toLocaleString('es-CL') : '-';
                        return `<tr><td><small>${this.esc(fecha)}</small></td><td>${this.esc(e.Email || '-')}</td><td><code>${this.esc(e.Accion)}</code></td><td>${this.esc(e.Entidad || '-')}</td><td>${this.esc(e.IpCliente || '-')}</td></tr>`;
                    }).join('');
                } else {
                    tbody.innerHTML = '<tr><td colspan="5" class="text-center">Sin actividad registrada.</td></tr>';
                }
            }
        } catch (e) {
            panel.querySelector('#dash-ultimos').innerHTML = '<tr><td colspan="5">No se pudo cargar la actividad.</td></tr>';
            console.error('Error cargando dashboard:', e);
        }
    },
};
