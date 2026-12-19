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
        '/correo-ai': () => CorreoAI.init(),
        '/admin/modulos': () => SGR_Modulos.init(),
        '/admin/usuarios': () => SGR_Usuarios.init(),
        '/admin/roles': () => SGR_Roles.init(),
        '/dashboard': () => SGR_Router.loadDashboard(),
        '/auditoria': () => SGR_Auditoria.init(),
        '/pedidos': () => SGR_Pedidos.init('pedidos'),
        '/proveedores': () => SGR_Pedidos.init('proveedores'),
        '/mensajeria': () => SGR_Mensajeria.init(),
        '/pedidos': () => SGR_Pedidos.init(),
        '/orquestador': () => SGR_Orquestador.init(),
        '/proveedores': () => SGR_Proveedores.init(),
        '/obras': () => SGR_Obras.init(),
        '/portal': () => SGR_Portal.init(),
    },

    // Mapeo de rutas a archivos JS (carga perezosa)
    scriptMap: {
        '/correo-ai': '/assets/js/modules/correo-ai.js',
        '/admin/modulos': '/assets/js/modules/modulos.js',
        '/admin/usuarios': '/assets/js/modules/usuarios.js',
        '/admin/roles': '/assets/js/modules/roles.js',
        '/auditoria': '/assets/js/modules/auditoria.js',
        '/pedidos': '/assets/js/modules/pedidos.js',
        '/proveedores': '/assets/js/modules/pedidos.js',
        '/mensajeria': '/assets/js/modules/mensajeria.js',
        '/pedidos': '/assets/js/modules/pedidos.js',
        '/orquestador': '/assets/js/modules/orquestador.js',
        '/proveedores': '/assets/js/modules/proveedores.js',
        '/obras': '/assets/js/modules/obras.js',
        '/portal': '/assets/js/modules/portal.js',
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

        const atajos = [
            { ruta: '/admin/usuarios', api: '/api/admin/usuarios', icono: 'users', label: 'Gestionar Usuarios' },
            { ruta: '/admin/roles', api: '/api/admin/roles', icono: 'key', label: 'Gestionar Roles' },
            { ruta: '/admin/modulos', api: '/api/admin/modulos', icono: 'layout-grid', label: 'Gestor de Módulos' },
            { ruta: '/auditoria', api: '/api/auditoria', icono: 'shield', label: 'Auditoría' },
        ].filter(a => SGR.hasPermission(a.ruta, 'GET'));

        contentEl.innerHTML = `
            <div class="stat-cards">
                <div class="stat-card">
                    <span class="stat-card-icon is-success">${SGR.getIcon('users')}</span>
                    <div>
                        <div class="stat-card-value" id="dash-usuarios">-</div>
                        <div class="stat-card-label">Usuarios Activos</div>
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
                        <div class="stat-card-label">Módulos Habilitados</div>
                    </div>
                </div>
                <div class="stat-card">
                    <span class="stat-card-icon is-gray">${SGR.getIcon('shield')}</span>
                    <div>
                        <div class="stat-card-value" id="dash-eventos">-</div>
                        <div class="stat-card-label">Eventos de Auditoría Hoy</div>
                    </div>
                </div>
            </div>

            ${atajos.length ? `
            <div class="card">
                <div class="card-header"><h3>Accesos Rápidos</h3></div>
                <div class="card-body">
                    <div class="dash-shortcuts">
                        ${atajos.map(a => `
                        <a href="#" class="dash-shortcut" onclick="event.preventDefault();SGR.navigate('${a.ruta}','${a.api}')">
                            <span class="dash-shortcut-icon">${SGR.getIcon(a.icono)}</span>
                            <span class="dash-shortcut-label">${a.label}</span>
                        </a>`).join('')}
                    </div>
                </div>
            </div>` : ''}

            <div class="card">
                <div class="card-header"><h3>Actividad Reciente</h3></div>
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

        if (SGR.hasPermission('/correo-ai','GET')) {
            const aviso = document.createElement('button');
            aviso.className = 'btn btn-secondary';
            aviso.textContent = 'Correo y revisión';
            aviso.onclick = () => SGR.navigate('/correo-ai','/api/correo-ai');
            contentEl.prepend(aviso);
            const actualizar = async () => {
                const r=await SGR.api('/api/correo-ai?resumen=1');
                if (r?.success) aviso.textContent = `Correo · ${r.data.Pendientes} por revisar · ${r.data.alertas.length} pedidos con alertas`;
            };
            actualizar();
            const timer=setInterval(() => aviso.isConnected ? actualizar() : clearInterval(timer),30000);
        }
        if (typeof lucide !== 'undefined') lucide.createIcons();

        try {
            const r = await SGR.api('/api/dashboard');
            if (r && r.success) {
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
            console.error('Error cargando dashboard:', e);
        }
    },
};
