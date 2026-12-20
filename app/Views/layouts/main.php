<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="ObraSync - Trazabilidad de pedidos en obra">
    <link rel="stylesheet" href="/assets/css/inspeccion.css">
    <title><?= htmlspecialchars($title ?? 'ObraSync') ?></title>
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <!-- App instalable (PWA): ver public/manifest.json, public/sw.js, assets/js/pwa.js -->
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#0b223e">
    <link rel="preload" as="font" type="font/woff2" crossorigin href="/assets/fonts/manrope-latin.woff2">
    <link rel="apple-touch-icon" href="/assets/img/pwa/apple-touch-icon.png">
    <link rel="stylesheet" href="/assets/css/app.css?v=<?= @filemtime(BASE_PATH . '/public/assets/css/app.css') ?: time() ?>">
    <!-- Lucide Icons (versión fija vía jsDelivr, no unpkg @latest — unpkg no
         publica el .js.map de este build para ninguna versión, lo que da un
         404 de sourcemap en DevTools; jsDelivr sí lo sirve. Fijar versión
         además evita que un release nuevo de Lucide cambie el comportamiento
         sin aviso.) -->
    <script src="https://cdn.jsdelivr.net/npm/lucide@1.47.0/dist/umd/lucide.min.js"></script>
    <?php if (isset($extraCss)): ?>
        <?php foreach ($extraCss as $css): ?>
            <link rel="stylesheet" href="<?= $css ?>">
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body>
    <!-- Sidebar / Navegación -->
    <aside id="sidebar" class="sidebar" role="navigation" aria-label="Menú principal">
        <div class="sidebar-header">
            <img src="/assets/img/logo-obrasync.svg" alt="" class="sidebar-logo-img" width="32" height="32">
            <h1 class="sidebar-logo">Obra<span>Sync</span></h1>
            <span class="sidebar-version">v1.0</span>
        </div>
        <nav id="nav-menu" class="sidebar-nav">
            <!-- Menú se carga dinámicamente via JS -->
            <div class="nav-loading">Cargando menú...</div>
        </nav>
        <div class="sidebar-footer">
            <button type="button" id="btn-instalar-app" class="btn-instalar-app" hidden title="Instalar ObraSync como aplicación de escritorio">
                <i data-lucide="monitor-down"></i> Instalar app
            </button>
            <div class="user-info" id="user-info">
                <button type="button" class="user-avatar-wrap" id="user-avatar-wrap" title="Cambiar foto de perfil" aria-label="Cambiar foto de perfil">
                    <img id="user-avatar" class="user-avatar" alt="" hidden>
                    <span id="user-avatar-fallback" class="user-avatar user-avatar-fallback"></span>
                    <span class="user-avatar-edit"><i data-lucide="camera"></i></span>
                </button>
                <input type="file" id="user-avatar-input" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
                <button type="button" class="user-text" id="user-text-btn" title="Mi Perfil" aria-label="Mi Perfil">
                    <span class="user-name" id="user-name"></span>
                    <span class="user-role" id="user-role"></span>
                </button>
                <button type="button" id="btn-logout" class="btn-logout" title="Cerrar sesión" aria-label="Cerrar sesión">
                    <i data-lucide="log-out"></i>
                </button>
            </div>
        </div>
    </aside>

    <!-- Contenido principal -->
    <main id="main-content" class="main-content" role="main">
        <header class="content-header">
            <button id="sidebar-toggle" class="sidebar-toggle" aria-label="Abrir menú" aria-controls="sidebar" aria-expanded="false">
                <span></span><span></span><span></span>
            </button>
            <span class="section-brand" aria-hidden="true">ObraSync <i data-lucide="chevron-right"></i></span>
            <h2 id="page-title"><?= htmlspecialchars($pageTitle ?? 'Inicio') ?></h2>
            <div id="header-actions" class="header-actions"></div>
            <div class="header-date"><i data-lucide="calendar-days"></i><time id="fecha-panel"></time></div>
        </header>
        
        <section id="app-content" class="app-content">
            <?= $content ?? '' ?>
        </section>

        <footer class="app-footer">
            <p>&copy; 2026 ipeDev. Todos los derechos reservados.</p>
        </footer>
    </main>

    <!-- Toast notifications -->
    <div id="toast-container" class="toast-container" role="alert" aria-live="polite"></div>

    <!-- Sidebar overlay (mobile) -->
    <div id="sidebar-overlay" class="sidebar-overlay"></div>

    <!-- Modal: Mi Perfil (editar teléfono + cambiar contraseña, self-service) -->
    <div class="modal-overlay" id="modal-mi-perfil">
        <div class="modal">
            <div class="modal-header">
                <h3>Mi Perfil</h3>
                <button type="button" class="modal-close" id="perfil-cerrar" aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Nombre</label>
                    <input type="text" class="form-control" id="perfil-nombre-display" disabled>
                </div>
                <div class="form-group">
                    <label>Correo electrónico</label>
                    <input type="text" class="form-control" id="perfil-email-display" disabled>
                </div>
                <div class="form-group">
                    <label for="perfil-telefono">Teléfono</label>
                    <input type="text" id="perfil-telefono" class="form-control" placeholder="Ej: +56 9 1234 5678" maxlength="20">
                </div>
                <div class="form-actions" style="margin-bottom:4px;">
                    <button type="button" class="btn btn-primary" id="btn-perfil-guardar-telefono">Guardar teléfono</button>
                </div>

                <hr style="margin:20px 0;border:none;border-top:1px solid var(--gray-200);">

                <h4 style="font-size:0.9rem;margin-bottom:12px;color:var(--gray-700);">Telegram</h4>
                <p id="perfil-telegram-estado" style="font-size:0.85rem;color:var(--gray-600);margin-bottom:8px;"></p>
                <div class="form-actions" style="margin-bottom:8px;">
                    <button type="button" class="btn btn-secondary" id="btn-perfil-telegram">Vincular Telegram</button>
                </div>
                <div id="perfil-telegram-codigo" style="display:none;font-size:0.85rem;background:var(--gray-100);padding:10px;border-radius:6px;"></div>

                <hr style="margin:20px 0;border:none;border-top:1px solid var(--gray-200);">

                <h4 style="font-size:0.9rem;margin-bottom:12px;color:var(--gray-700);">Cambiar contraseña</h4>
                <div class="form-group">
                    <label for="perfil-pass-actual">Contraseña actual</label>
                    <input type="password" id="perfil-pass-actual" class="form-control" autocomplete="current-password">
                </div>
                <div class="form-group">
                    <label for="perfil-pass-nueva">Nueva contraseña</label>
                    <input type="password" id="perfil-pass-nueva" class="form-control" minlength="6" autocomplete="new-password">
                </div>
                <div class="form-group">
                    <label for="perfil-pass-confirmar">Confirmar nueva contraseña</label>
                    <input type="password" id="perfil-pass-confirmar" class="form-control" minlength="6" autocomplete="new-password">
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-primary" id="btn-perfil-cambiar-password">Cambiar contraseña</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts base -->
    <script src="/assets/js/inspeccion.js"></script>
    <script src="/assets/js/app.js?v=<?= time() ?>"></script>
    <script src="/assets/js/pwa.js?v=<?= time() ?>"></script>
    <?php if (isset($extraJs)): ?>
        <?php foreach ($extraJs as $js): ?>
            <script src="<?= $js ?>?v=<?= time() ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
