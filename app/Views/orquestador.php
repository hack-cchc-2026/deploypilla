<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#2563eb">
    <title>ObraSync · Órdenes de compra</title>
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <link rel="stylesheet" href="/assets/css/enlace.css?v=<?= (int) @filemtime(BASE_PATH . '/public/assets/css/enlace.css') ?>">
</head>
<body>
    <div id="or-raiz" class="en-raiz" aria-live="polite">
        <div class="en-cargando">Abriendo el orquestador…</div>
    </div>
    <script src="/assets/js/voz-cliente.js?v=<?= (int) @filemtime(BASE_PATH . '/public/assets/js/voz-cliente.js') ?>"></script>
    <script src="/assets/js/orquestador.js?v=<?= (int) @filemtime(BASE_PATH . '/public/assets/js/orquestador.js') ?>"></script>
</body>
</html>
