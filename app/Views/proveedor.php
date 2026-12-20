<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Preparación del pedido · ObraSync</title>
    <link rel="stylesheet" href="/assets/css/proveedor.css">
    <script defer src="/assets/js/vendor/qrcode.js"></script>
    <script defer src="/assets/js/proveedor.js"></script>
</head>
<body>
<main>
    <header><img src="/assets/img/logo-obrasync.svg" width="38" height="38" alt="">ObraSync</header>
    <p id="mensaje" role="status">Consultando pedido…</p>
    <div id="pedido" hidden>
        <h1 id="numero"></h1>
        <p id="obra"></p>
        <section><strong>Ventana de entrega</strong><div id="ventana"></div></section>
        <ol id="pasos" aria-label="Avance del pedido"></ol>
        <form id="form">
            <h2 id="titulo">Materiales</h2>
            <div id="items"></div>
            <fieldset id="entrega" hidden disabled>
                <legend>¿Quién retira la carga?</legend>
                <label id="seleccion">Repartidor<select id="repartidor"></select></label>
                <label id="nombre">Nombre del transportista<input id="chofer" required minlength="2" maxlength="150"></label>
                <label>Número de guía (opcional)<input id="guia" maxlength="50"></label>
            </fieldset>
            <label>Comentario (opcional)<textarea id="comentario" rows="2" maxlength="1000"></textarea></label>
            <p role="alert" id="error"></p>
            <button id="confirmar" type="submit"></button>
        </form>
        <section id="salida" hidden>
            <h2>Entregado al transportista</h2>
            <p>Muestre este QR al transportista para que inicie el despacho desde su celular.</p>
            <div id="qr"></div>
        </section>
    </div>
</main>
</body>
</html>
