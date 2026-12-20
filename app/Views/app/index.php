<?php
/**
 * SGR - Vista principal (Shell SPA)
 * Carga el layout y el contenido se inyecta dinámicamente via JS
 */
$title = 'ObraSync - Trazabilidad de pedidos en obra';
$pageTitle = 'Inicio';
$extraJs = ['/assets/js/router.js'];

ob_start();
?>
<div id="dynamic-content">
    <!-- El contenido de cada módulo se carga aquí via Fetch -->
    <div class="welcome-card">
        <h3>Bienvenido a ObraSync</h3>
        <p>Seleccione un módulo del menú lateral para comenzar.</p>
    </div>
</div>
<?php
$content = ob_get_clean();
require BASE_PATH . '/app/Views/layouts/main.php';
