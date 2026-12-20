/**
 * SGR - JavaScript principal
 * Gestión de estado, Fetch API wrapper, menú dinámico y utilidades.
 */

'use strict';

const SGR = {
    // Estado de la aplicación
    state: {
        token: localStorage.getItem('sgr_token') || null,
        user: JSON.parse(localStorage.getItem('sgr_user') || 'null'),
        menu: [],
        permisos: JSON.parse(localStorage.getItem('sgr_permisos') || '[]'),
        operacionesEnCurso: 0,       // contador — puede haber varias llamadas en vuelo a la vez (ej. detalle + dashboard)
        operacionEnCursoMensaje: null,
    },

    // ========================================================
    // INICIALIZACIÓN
    // ========================================================
    init() {
        if (!this.state.token || !this.state.user) {
            this.showLogin();
            return;
        }

        this.loadMenu();
        this.setupLogout();
        this.setupSidebarToggle();
        this.setupAvatarUpload();
        this.setupProfileModal();
        this.setupBloqueoNavegacion();
        this.updateUserInfo();
        this.actualizarFecha();
    },

    actualizarFecha() {
        const fecha = document.getElementById('fecha-panel');
        if (!fecha) return;
        const ahora = new Date();
        fecha.dateTime = ahora.toISOString();
        fecha.textContent = ahora.toLocaleDateString('es-CL', {
            timeZone: 'America/Santiago', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
        });
    },

    // ========================================================
    // VALIDADOR DE CARGA — bloquea la navegación (SPA y del
    // navegador) mientras un módulo tiene una o más operaciones en
    // curso (subir un archivo, procesar un lote, o simplemente
    // cargar datos: listados, detalle, dashboard) que quedarían a
    // medio terminar o se perderían si el usuario se va antes de
    // que terminen. Contador, no flag: pueden solaparse varias
    // llamadas (ej. detalle + dashboard en paralelo) y no debe
    // desbloquear hasta que TODAS terminen.
    // Uso: SGR.bloquearNavegacion('Cargando...') al empezar cada
    // llamada, SGR.desbloquearNavegacion() en su finally.
    // ========================================================
    bloquearNavegacion(mensaje) {
        this.state.operacionesEnCurso++;
        this.state.operacionEnCursoMensaje = mensaje || this.state.operacionEnCursoMensaje || 'Hay una operación en curso.';
    },

    desbloquearNavegacion() {
        this.state.operacionesEnCurso = Math.max(0, this.state.operacionesEnCurso - 1);
        if (this.state.operacionesEnCurso === 0) {
            this.state.operacionEnCursoMensaje = null;
        }
    },

    setupBloqueoNavegacion() {
        window.addEventListener('beforeunload', (e) => {
            if (this.state.operacionesEnCurso <= 0) return;
            e.preventDefault();
            e.returnValue = '';
        });
    },

    // ========================================================
    // FETCH API WRAPPER
    // ========================================================
    async api(endpoint, options = {}) {
        const config = {
            method: options.method || 'GET',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        };

        // Agregar token si existe
        if (this.state.token) {
            config.headers['Authorization'] = `Bearer ${this.state.token}`;
        }

        // Agregar body si no es GET
        if (options.body && config.method !== 'GET') {
            config.body = JSON.stringify(options.body);
        }

        // 1. Realizar la petición. Un fallo aquí es un problema real de red.
        let response;
        try {
            response = await fetch(endpoint, config);
        } catch (error) {
            console.error('Error de red en API:', error);
            this.toast('No se pudo conectar con el servidor. Verifique su conexión.', 'error');
            return null;
        }

        // 2. Sesión expirada (antes de intentar parsear)
        if (response.status === 401) {
            this.handleSessionExpired();
            return null;
        }

        // 3. Intentar parsear la respuesta como JSON.
        //    Si el servidor devolvió HTML (ej. error 500 fatal de PHP),
        //    esto falla y lo tratamos como error del servidor, no de conexión.
        const rawText = await response.text();
        let data;
        try {
            data = rawText ? JSON.parse(rawText) : {};
        } catch (parseError) {
            console.error(`Respuesta no-JSON (HTTP ${response.status}) en ${endpoint}:`, rawText);
            const msg = response.status >= 500
                ? `Error interno del servidor (HTTP ${response.status}).`
                : `Respuesta inválida del servidor (HTTP ${response.status}).`;
            this.toast(msg, 'error');
            return { success: false, message: msg, httpStatus: response.status };
        }

        // 4. Respuesta JSON válida pero con código de error HTTP:
        //    devolvemos el body (que trae {success:false, message}) para que
        //    el módulo pueda mostrar el mensaje real del backend.
        if (!response.ok) {
            console.warn(`API ${endpoint} respondió HTTP ${response.status}:`, data);
        }
        if (data && typeof data === 'object') {
            data.httpStatus = response.status;
        }
        return data;
    },

    // ========================================================
    // AUTENTICACIÓN
    // ========================================================
    loginBrand() {
        return `
            <div class="login-brand">
                <div class="login-logo-badge">
                    <img src="/assets/img/logo-obrasync.svg" alt="" class="login-logo-img">
                    <h1 class="login-brand-title">Obra<span>Sync</span></h1>
                </div>
                <div class="login-brand-inner">
                    <p class="login-brand-slogan">Del pedido a la obra<span>.</span></p>
                    <p class="login-brand-sub">Coordina el abastecimiento y sigue cada entrega desde la orden de compra hasta la recepción en obra.</p>
                </div>
                <img src="/assets/img/obra-plano.svg" alt="" class="login-scene">
            </div>`;
    },

    showLogin() {
        document.body.innerHTML = `
            <div class="login-page">
                ${this.loginBrand()}

                <div class="login-panel">
                    <div class="login-card">
                        <div class="login-logo-sm">
                            <img src="/assets/img/logo-obrasync-claro.svg" alt="Logo ObraSync" class="login-logo-sm-img">
                            <span>Obra<b>Sync</b></span>
                        </div>
                        <h2>Iniciar sesión</h2>
                        <p class="login-subtitle">Ingresa con tu cuenta de ObraSync.</p>

                        <form id="login-form" novalidate>
                            <div class="form-group">
                                <label for="email">Correo electrónico</label>
                                <div class="login-input-wrap">
                                    <span class="login-input-icon">${this.getIcon('mail')}</span>
                                    <input type="email" id="email" class="form-control login-input"
                                           placeholder="nombre@empresa.cl" required autocomplete="email">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="password">Contraseña</label>
                                <div class="login-input-wrap">
                                    <span class="login-input-icon">${this.getIcon('lock')}</span>
                                    <input type="password" id="password" class="form-control login-input login-input-pass"
                                           placeholder="••••••••" required autocomplete="current-password">
                                    <button type="button" class="login-toggle-pass" id="toggle-password" aria-label="Mostrar contraseña">
                                        ${this.getIcon('eye')}
                                    </button>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary login-submit">
                                Iniciar sesión
                            </button>

                            <div id="login-error" class="login-error" role="alert" hidden>
                                <span class="login-error-icon">${this.getIcon('alert')}</span>
                                <span id="login-error-text"></span>
                            </div>
                        </form>
                    </div>
                    <p class="login-footer">&copy; 2026 ipeDev · ObraSync v1.0</p>
                </div>
            </div>
            <div id="toast-container" class="toast-container" role="alert" aria-live="polite"></div>
        `;

        document.getElementById('login-form').addEventListener('submit', (e) => this.handleLogin(e));
        this.setupPasswordToggle();
        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    /**
     * Botón de "mostrar/ocultar contraseña" en el formulario de login.
     */
    setupPasswordToggle() {
        const btn = document.getElementById('toggle-password');
        const input = document.getElementById('password');
        if (!btn || !input) return;

        btn.addEventListener('click', () => {
            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            btn.innerHTML = this.getIcon(showing ? 'eye' : 'eye-off');
            btn.setAttribute('aria-label', showing ? 'Mostrar contraseña' : 'Ocultar contraseña');
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
    },

    async handleLogin(e) {
        e.preventDefault();

        const email = document.getElementById('email').value.trim();
        const password = document.getElementById('password').value;
        const errorEl = document.getElementById('login-error');
        const errorText = document.getElementById('login-error-text');
        const submitBtn = e.target.querySelector('.login-submit');

        errorEl.hidden = true;
        if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Ingresando...'; }

        const result = await this.api('/api/auth/login', {
            method: 'POST',
            body: { email, password },
        });

        if (result && result.success) {
            // Guardar en estado y localStorage
            this.state.token = result.data.token;
            this.state.user = result.data.user;
            localStorage.setItem('sgr_token', result.data.token);
            localStorage.setItem('sgr_user', JSON.stringify(result.data.user));

            // Si un admin restableció la contraseña de este usuario, debe
            // elegir una nueva antes de poder usar el sistema.
            if (result.data.user.debeCambiarPassword) {
                this.showForcedPasswordChange(password);
                return;
            }

            // Recargar aplicación
            window.location.reload();
        } else {
            errorText.textContent = result?.message || 'Error de autenticación.';
            errorEl.hidden = false;
            if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = 'Iniciar sesión'; }
        }
    },

    /**
     * Pantalla intermedia obligatoria: se muestra en vez del dashboard
     * cuando un admin restableció la contraseña del usuario
     * (RequiereCambioPassword). El token ya es válido en este punto
     * (login ya fue exitoso), así que la llamada a /api/auth/cambiar-password
     * ya va autenticada.
     */
    showForcedPasswordChange(currentPassword) {
        document.body.innerHTML = `
            <div class="login-page">
                ${this.loginBrand()}

                <div class="login-panel">
                    <div class="login-card">
                        <div class="login-logo-sm">
                            <img src="/assets/img/logo-obrasync-claro.svg" alt="Logo ObraSync" class="login-logo-sm-img">
                            <span>Obra<b>Sync</b></span>
                        </div>
                        <h2>Cambiar contraseña</h2>
                        <p class="login-subtitle">Un administrador restableció tu contraseña. Elige una nueva para continuar.</p>

                        <form id="force-password-form" novalidate>
                            <div class="form-group">
                                <label for="fp-new">Nueva contraseña</label>
                                <div class="login-input-wrap">
                                    <span class="login-input-icon">${this.getIcon('lock')}</span>
                                    <input type="password" id="fp-new" class="form-control login-input login-input-pass"
                                           placeholder="Mínimo 6 caracteres" required minlength="6" autocomplete="new-password">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="fp-confirm">Confirmar nueva contraseña</label>
                                <div class="login-input-wrap">
                                    <span class="login-input-icon">${this.getIcon('lock')}</span>
                                    <input type="password" id="fp-confirm" class="form-control login-input login-input-pass"
                                           placeholder="Repetí la contraseña" required minlength="6" autocomplete="new-password">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary login-submit">Guardar y continuar</button>

                            <div id="fp-error" class="login-error" hidden>
                                <span class="login-error-icon">${this.getIcon('alert')}</span>
                                <span id="fp-error-text"></span>
                            </div>
                        </form>
                    </div>
                    <p class="login-footer">&copy; 2026 ipeDev · ObraSync v1.0</p>
                </div>
            </div>
            <div id="toast-container" class="toast-container" role="alert" aria-live="polite"></div>
        `;

        document.getElementById('force-password-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const nueva = document.getElementById('fp-new').value;
            const confirmar = document.getElementById('fp-confirm').value;
            const errorEl = document.getElementById('fp-error');
            const errorText = document.getElementById('fp-error-text');
            const submitBtn = e.target.querySelector('.login-submit');

            errorEl.hidden = true;

            if (nueva !== confirmar) {
                errorText.textContent = 'Las contraseñas no coinciden.';
                errorEl.hidden = false;
                return;
            }

            if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Guardando...'; }

            const result = await this.api('/api/auth/cambiar-password', {
                method: 'POST',
                body: { password_actual: currentPassword, password_nueva: nueva },
            });

            if (result && result.success) {
                window.location.reload();
            } else {
                errorText.textContent = result?.message || 'No se pudo cambiar la contraseña.';
                errorEl.hidden = false;
                if (submitBtn) { submitBtn.disabled = false; submitBtn.textContent = 'Guardar y continuar'; }
            }
        });

        if (typeof lucide !== 'undefined') lucide.createIcons();
    },

    setupLogout() {
        const btn = document.getElementById('btn-logout');
        if (btn) {
            btn.addEventListener('click', () => this.handleLogout());
        }
    },

    setupSidebarToggle() {
        const toggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebar-overlay');

        if (!toggle || !sidebar) return;
        const movil = matchMedia('(max-width: 768px)');
        const mostrar = abierto => {
            sidebar.classList.toggle('open', abierto);
            sidebar.inert = movil.matches && !abierto;
            overlay?.classList.toggle('active', abierto);
            toggle.setAttribute('aria-expanded', String(abierto));
            toggle.setAttribute('aria-label', abierto ? 'Cerrar menú' : 'Abrir menú');
            if (abierto) sidebar.querySelector('.nav-link.active, .nav-link')?.focus();
        };
        mostrar(false);
        movil.addEventListener('change', () => mostrar(false));
        toggle.addEventListener('click', () => mostrar(!sidebar.classList.contains('open')));
        overlay?.addEventListener('click', () => mostrar(false));
        sidebar.addEventListener('click', e => {
            if (movil.matches && e.target.closest('.nav-link') && !e.target.closest('.nav-toggle')) mostrar(false);
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                mostrar(false);
                toggle.focus();
            }
        });
    },

    async handleLogout() {
        await this.api('/api/auth/logout', { method: 'POST' });

        localStorage.removeItem('sgr_token');
        localStorage.removeItem('sgr_user');
        localStorage.removeItem('sgr_permisos');
        this.state.token = null;
        this.state.user = null;
        this.state.permisos = [];

        window.location.reload();
    },

    handleSessionExpired() {
        this.toast('Sesión expirada. Redirigiendo al login...', 'warning');
        setTimeout(() => {
            localStorage.removeItem('sgr_token');
            localStorage.removeItem('sgr_user');
            window.location.reload();
        }, 1500);
    },

    // ========================================================
    // MENÚ DINÁMICO
    // ========================================================
    async loadMenu() {
        const result = await this.api('/api/auth/menu');

        if (result && result.success) {
            this.state.menu = result.data.menu;
            this.state.permisos = result.data.permisos || [];
            localStorage.setItem('sgr_permisos', JSON.stringify(this.state.permisos));
            this.renderMenu(result.data.menu);

            // Cuenta de proveedor (solo tiene el portal): entra directo a su chat
            if (this.hasPermission('/dashboard', 'GET') && document.querySelector('#dynamic-content > .welcome-card')) {
                this.navigate('/dashboard', '/api/dashboard');
            } else if (this.hasPermission('/portal', 'GET') && !this.hasPermission('/dashboard', 'GET')) {
                this.navigate('/portal', '/api/portal');
            }
        }
    },

    renderMenu(items) {
        const nav = document.getElementById('nav-menu');
        if (!nav) return;

        let html = '';
        let bloqueActual = undefined; // distinto de null/nombre para forzar el primer render
        items.forEach(item => {
            const bloque = item.bloque_nombre || null;
            if (bloque !== bloqueActual) {
                if (bloque) {
                    html += `<div class="nav-group-label">${SGR_Router.esc(bloque)}</div>`;
                } else if (bloqueActual !== undefined) {
                    // Vuelve a haber módulos sin bloque tras uno agrupado: separador neutro
                    html += `<div class="nav-group-divider"></div>`;
                }
                bloqueActual = bloque;
            }
            html += this.renderMenuItem(item);
        });

        nav.innerHTML = html;

        // Renderizar iconos Lucide
        if (typeof lucide !== 'undefined') lucide.createIcons();

        // Event listeners para navegación
        nav.querySelectorAll('.nav-link[data-ruta]').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                this.navigate(link.dataset.ruta, link.dataset.endpoint);
            });
        });

        // Event listeners para expandir/colapsar submenús
        nav.querySelectorAll('.nav-toggle').forEach(toggle => {
            toggle.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation(); // no navegar al link padre, solo plegar/desplegar
                toggle.closest('.nav-item')?.classList.toggle('collapsed');
            });
        });
    },

    renderMenuItem(item) {
        const hasChildren = item.hijos && item.hijos.length > 0;
        const icon = item.icono || 'folder';

        let html = `<div class="nav-item${hasChildren ? ' has-children' : ''}">
            <a class="nav-link" data-ruta="${SGR_Router.esc(item.ruta)}" data-endpoint="${SGR_Router.esc(item.endpoint || '')}" href="#">
                <span class="nav-icon">${this.getIcon(icon)}</span>
                <span class="nav-label">${item.ruta === '/dashboard' ? 'Inicio' : SGR_Router.esc(item.nombre)}</span>
                ${hasChildren ? `<span class="nav-toggle" title="Mostrar/ocultar submenú">${this.getIcon('chevron-right')}</span>` : ''}
            </a>`;

        if (hasChildren) {
            html += `<div class="nav-children">`;
            html += item.hijos.map(child => this.renderMenuItem(child)).join('');
            html += `</div>`;
        }

        html += `</div>`;
        return html;
    },

    getIcon(name) {
        const icons = {
            dashboard: 'layout-dashboard',
            settings: 'settings',
            users: 'users',
            key: 'key-round',
            grid: 'layout-grid',
            shield: 'shield-check',
            folder: 'folder',
            upload: 'upload',
            file: 'file-text',
            dollar: 'circle-dollar-sign',
            chart: 'bar-chart-3',
            mail: 'mail',
            check: 'check-circle',
            clock: 'clock',
            search: 'search',
            plus: 'plus',
            edit: 'pencil',
            trash: 'trash-2',
            eye: 'eye',
            download: 'download',
            alert: 'alert-triangle',
            info: 'info',
            x: 'x',
            menu: 'menu',
            'chevron-right': 'chevron-right',
            'chevron-down': 'chevron-down',
            logout: 'log-out',
            user: 'user',
        };
        const lucideName = icons[name] || name || 'circle';
        return `<i data-lucide="${/^[\w-]+$/.test(lucideName) ? lucideName : 'circle'}"></i>`;
    },

    // ========================================================
    // NAVEGACIÓN SPA
    // ========================================================
    navigate(ruta, endpoint) {
        // Validador de carga: si el módulo actual dejó una operación en
        // curso (subida, procesamiento), no navegar sin confirmar — se
        // perdería el seguimiento de esa operación.
        if (this.state.operacionesEnCurso > 0) {
            const salir = confirm(`${this.state.operacionEnCursoMensaje}\n\n¿Seguro que querés salir de esta página? Podés perder el progreso.`);
            if (!salir) return;
            this.state.operacionesEnCurso = 0;
            this.state.operacionEnCursoMensaje = null;
        }

        // Marcar link activo
        this.actualizarFecha();
        document.querySelectorAll('.nav-link').forEach(l => {
            l.classList.remove('active');
            l.removeAttribute('aria-current');
        });
        const active = document.querySelector(`.nav-link[data-ruta="${CSS.escape(ruta)}"]`);
        if (active) {
            active.classList.add('active');
            active.setAttribute('aria-current', 'page');
        }

        // Actualizar título
        const titleEl = document.getElementById('page-title');
        if (titleEl && active) {
            titleEl.textContent = active.querySelector('.nav-label')?.textContent || 'ObraSync';
        }

        // Si el link activo está dentro de un submenú colapsado, expandirlo
        // para que el usuario siempre vea resaltada la sección en la que está.
        let ancestor = active;
        while (ancestor) {
            const childrenWrap = ancestor.closest('.nav-children');
            if (!childrenWrap) break;
            const parentItem = childrenWrap.parentElement;
            parentItem?.classList.remove('collapsed');
            ancestor = parentItem;
        }

        // Cargar contenido del módulo
        if (typeof SGR_Router !== 'undefined' && SGR_Router.resolve) {
            SGR_Router.resolve(ruta);
        }

        // Refrescar iconos Lucide después de renderizar
        setTimeout(() => { if (typeof lucide !== 'undefined') lucide.createIcons(); }, 100);
    },

    // ========================================================
    // USER INFO
    // ========================================================
    updateUserInfo() {
        const nameEl = document.getElementById('user-name');
        const roleEl = document.getElementById('user-role');

        if (this.state.user) {
            if (nameEl) nameEl.textContent = `${this.state.user.nombres} ${this.state.user.apellidos}`;
            if (roleEl) roleEl.textContent = this.state.user.rol;
        }

        this.renderAvatar();
    },

    /**
     * Mostrar la foto de perfil del usuario, o sus iniciales si no tiene una.
     */
    renderAvatar() {
        const img = document.getElementById('user-avatar');
        const fallback = document.getElementById('user-avatar-fallback');
        if (!img || !fallback || !this.state.user) return;

        const url = this.state.user.avatarUrl;
        if (url) {
            // Cache-buster para que se vea el cambio inmediatamente tras subir una nueva.
            img.src = url + (url.includes('?') ? '&' : '?') + 'v=' + Date.now();
            img.hidden = false;
            fallback.hidden = true;
        } else {
            img.hidden = true;
            fallback.hidden = false;
            const nombres = this.state.user.nombres || '';
            const apellidos = this.state.user.apellidos || '';
            fallback.textContent = ((nombres[0] || '') + (apellidos[0] || '')) || (this.state.user.email || '?')[0];
        }
    },

    /**
     * Habilitar el clic en el avatar de la barra lateral para subir una nueva
     * foto de perfil (POST /api/auth/avatar, multipart/form-data).
     */
    setupAvatarUpload() {
        const btn = document.getElementById('user-avatar-wrap');
        const input = document.getElementById('user-avatar-input');
        if (!btn || !input) return;

        btn.addEventListener('click', () => input.click());

        input.addEventListener('change', async () => {
            const file = input.files && input.files[0];
            if (!file) return;

            const tiposPermitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!tiposPermitidos.includes(file.type)) {
                this.toast('Formato no permitido. Use JPG, PNG, GIF o WEBP.', 'error');
                input.value = '';
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                this.toast('La imagen no debe superar los 2MB.', 'error');
                input.value = '';
                return;
            }

            const formData = new FormData();
            formData.append('avatar', file);

            try {
                const resp = await fetch('/api/auth/avatar', {
                    method: 'POST',
                    headers: this.state.token ? { 'Authorization': `Bearer ${this.state.token}` } : {},
                    body: formData,
                });

                if (resp.status === 401) { this.handleSessionExpired(); return; }

                const data = await resp.json().catch(() => null);
                if (resp.ok && data && data.success) {
                    this.state.user.avatarUrl = data.data.avatarUrl;
                    localStorage.setItem('sgr_user', JSON.stringify(this.state.user));
                    this.renderAvatar();
                    this.toast('Foto de perfil actualizada.', 'success');
                } else {
                    this.toast((data && data.message) || 'No se pudo actualizar la foto de perfil.', 'error');
                }
            } catch (e) {
                console.error('Error subiendo avatar:', e);
                this.toast('No se pudo conectar con el servidor para subir la imagen.', 'error');
            } finally {
                input.value = '';
            }
        });
    },

    // ========================================================
    // MI PERFIL (self-service: editar teléfono, cambiar contraseña)
    // ========================================================
    setupProfileModal() {
        const trigger = document.getElementById('user-text-btn');
        const modal = document.getElementById('modal-mi-perfil');
        if (!trigger || !modal) return;

        trigger.addEventListener('click', () => this.openProfileModal());

        document.getElementById('perfil-cerrar').addEventListener('click', () => this.closeProfileModal());

        document.getElementById('btn-perfil-guardar-telefono').addEventListener('click', () => this.guardarTelefonoPerfil());
        document.getElementById('btn-perfil-cambiar-password').addEventListener('click', () => this.cambiarPasswordPerfil());
        document.getElementById('btn-perfil-telegram')?.addEventListener('click', () => this.vincularTelegramPerfil());

        // Cerrar con Escape
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') this.closeProfileModal();
        });

        // Cerrar al click fuera
        modal.addEventListener('click', (e) => {
            if (e.target.classList.contains('modal-overlay')) this.closeProfileModal();
        });
    },

    async openProfileModal() {
        const modal = document.getElementById('modal-mi-perfil');
        if (!modal) return;

        modal.classList.add('active');

        // Limpiar campos de contraseña en cada apertura
        document.getElementById('perfil-pass-actual').value = '';
        document.getElementById('perfil-pass-nueva').value = '';
        document.getElementById('perfil-pass-confirmar').value = '';

        const data = await this.api('/api/auth/perfil');
        if (data && data.success) {
            const p = data.data.perfil;
            document.getElementById('perfil-nombre-display').value = `${p.nombres || ''} ${p.apellidos || ''}`.trim();
            document.getElementById('perfil-email-display').value = p.email || '';
            document.getElementById('perfil-telefono').value = p.telefono || '';
            const tg = document.getElementById('perfil-telegram-estado');
            if (tg) tg.textContent = p.telegram_chat_id ? 'Tu Telegram está vinculado a ObraSync.' : 'Aún no vinculas tu Telegram: recibirías los avisos operativos (ruta, entregas) por el bot.';
            const tgCod = document.getElementById('perfil-telegram-codigo');
            if (tgCod) tgCod.style.display = 'none';
        } else {
            this.toast((data && data.message) || 'No se pudo cargar el perfil.', 'error');
        }
    },

    closeProfileModal() {
        const modal = document.getElementById('modal-mi-perfil');
        if (modal) modal.classList.remove('active');
    },

    async guardarTelefonoPerfil() {
        const telefono = document.getElementById('perfil-telefono').value.trim();
        const btn = document.getElementById('btn-perfil-guardar-telefono');

        btn.disabled = true;
        const data = await this.api('/api/auth/perfil', { method: 'PUT', body: { telefono } });
        btn.disabled = false;

        if (data && data.success) {
            this.toast('Teléfono actualizado correctamente.', 'success');
        } else {
            this.toast((data && data.message) || 'No se pudo actualizar el teléfono.', 'error');
        }
    },

    async vincularTelegramPerfil() {
        const btn = document.getElementById('btn-perfil-telegram');
        const caja = document.getElementById('perfil-telegram-codigo');
        btn.disabled = true;
        const data = await this.api('/api/auth/telegram', { method: 'POST' });
        btn.disabled = false;
        if (data && data.success) {
            caja.style.display = 'block';
            caja.innerHTML = '';
            const strong = document.createElement('strong');
            strong.textContent = 'Código: ';
            const code = document.createElement('code');
            code.textContent = data.data.codigo;
            caja.append(strong, code, document.createElement('br'), document.createTextNode(data.data.instrucciones));
        } else {
            this.toast((data && data.message) || 'No se pudo generar el código.', 'error');
        }
    },

    async cambiarPasswordPerfil() {
        const actual = document.getElementById('perfil-pass-actual').value;
        const nueva = document.getElementById('perfil-pass-nueva').value;
        const confirmar = document.getElementById('perfil-pass-confirmar').value;

        if (!actual || !nueva || !confirmar) {
            this.toast('Complete todos los campos de contraseña.', 'warning');
            return;
        }
        if (nueva.length < 6) {
            this.toast('La nueva contraseña debe tener al menos 6 caracteres.', 'warning');
            return;
        }
        if (nueva !== confirmar) {
            this.toast('Las contraseñas nuevas no coinciden.', 'warning');
            return;
        }

        const btn = document.getElementById('btn-perfil-cambiar-password');
        btn.disabled = true;
        const data = await this.api('/api/auth/cambiar-password', {
            method: 'POST',
            body: { password_actual: actual, password_nueva: nueva },
        });
        btn.disabled = false;

        if (data && data.success) {
            document.getElementById('perfil-pass-actual').value = '';
            document.getElementById('perfil-pass-nueva').value = '';
            document.getElementById('perfil-pass-confirmar').value = '';
            this.toast('Contraseña actualizada correctamente.', 'success');
        } else {
            this.toast((data && data.message) || 'No se pudo cambiar la contraseña.', 'error');
        }
    },

    // ========================================================
    // TOAST NOTIFICATIONS
    // ========================================================
    toast(message, type = 'success', duration = 4000) {
        const container = document.getElementById('toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.textContent = message;
        toast.setAttribute('role', 'status');

        container.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    },

    // ========================================================
    // PERMISOS - Control de UI según RBAC
    // ========================================================

    /**
     * Verificar si el usuario tiene permiso para un método HTTP en una ruta.
     * @param {string} ruta - Ruta del módulo (ej: '/admin/usuarios')
     * @param {string} metodo - Método HTTP (GET, POST, PUT, PATCH, DELETE)
     * @returns {boolean}
     */
    hasPermission(ruta, metodo) {
        return this.state.permisos.some(p =>
            (p.ruta === ruta || p.endpoint === '/api' + ruta) &&
            p.metodo_http === metodo.toUpperCase()
        );
    },

    /**
     * Retorna el HTML del botón si tiene permiso, o un placeholder gris si no.
     * @param {string} ruta 
     * @param {string} metodo 
     * @param {string} btnHtml - HTML del botón completo
     * @returns {string}
     */
    permBtn(ruta, metodo, btnHtml) {
        if (this.hasPermission(ruta, metodo)) {
            return btnHtml;
        }
        return '<span class="btn-ghost"></span>';
    },
};

// Inicializar cuando el DOM esté listo
// Evita cerrar modales al soltar el mouse sobre el fondo tras arrastrar
// (p. ej. seleccionar texto en un input y soltar fuera del formulario):
// el "click" solo cuenta si el mousedown también ocurrió sobre el overlay.
(() => {
    let downTarget = null;
    document.addEventListener('mousedown', e => { downTarget = e.target; }, true);
    document.addEventListener('click', e => {
        if (e.target.classList && e.target.classList.contains('modal-overlay') && downTarget !== e.target) {
            e.stopImmediatePropagation();
        }
    }, true);
})();

document.addEventListener('DOMContentLoaded', () => SGR.init());
