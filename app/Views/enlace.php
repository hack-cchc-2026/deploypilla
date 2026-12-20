<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#2563eb">
    <title>ObraSync · Mi pedido</title>
    <link rel="stylesheet" href="/assets/css/inspeccion.css">
    <script src="/assets/js/inspeccion.js"></script>
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <link rel="stylesheet" href="/assets/css/enlace.css?v=<?= (int) @filemtime(BASE_PATH . '/public/assets/css/enlace.css') ?>">
</head>
<body>
    <div id="en-raiz" class="en-raiz" aria-live="polite">
        <div class="en-cargando">Cargando tu pedido…</div>
    </div>
    <script src="/assets/js/enlace.js?v=<?= (int) @filemtime(BASE_PATH . '/public/assets/js/enlace.js') ?>"></script>
</body>
</html>
