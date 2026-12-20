<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ObraSync · Logística para la construcción</title>
    <meta name="description" content="Coordina compras, despachos y recepción de materiales en obra desde un solo lugar.">
    <link rel="icon" href="/assets/img/logo-obrasync.svg">
    <link rel="stylesheet" href="/assets/css/obrasync.css">
</head>
<body>
    <header>
        <div class="marca"><img src="/assets/img/logo-obrasync.svg" width="44" height="44" alt="">ObraSync</div>
        <a href="/">Ingresar <span aria-hidden="true">↗</span></a>
    </header>
    <main>
        <section class="portada">
            <div>
                <p class="rubro">Logística para la construcción</p>
                <h1>Conectamos cada etapa <em>de tu obra.</em></h1>
                <p>Desde la orden de compra hasta la entrega de materiales, coordina a proveedores, transportistas y equipos de obra en un solo lugar.</p>
                <a class="boton" href="#recorrido">Conoce ObraSync <span aria-hidden="true">↓</span></a>
            </div>
            <svg viewBox="0 0 520 400" aria-hidden="true" fill="none" stroke-linejoin="round" stroke-linecap="round">
                <defs>
                    <pattern id="plano" width="22" height="22" patternUnits="userSpaceOnUse">
                        <path d="M22 0H0V22" stroke="#c2dcfb"/>
                    </pattern>
                    <g id="piso" stroke="#173763" stroke-width="3">
                        <path fill="#fff" d="M0 0H152V43H0Z"/>
                        <path stroke="#84b9ed" stroke-width="19" d="M21 14v20m37-20v20m37-20v20m37-20v20"/>
                        <path fill="#173763" d="M-6 0h164v6H-6Z"/>
                    </g>
                    <g id="rueda"><circle r="17" fill="#102e57"/><circle r="7" fill="#fff"/></g>
                </defs>
                <circle cx="264" cy="201" r="190" fill="#e2f0ff"/>
                <circle cx="264" cy="201" r="190" fill="url(#plano)"/>
                <circle cx="379" cy="102" r="42" fill="#ffc455"/>
                <path d="M20 326v-95h44v-45h44v140m304 0V167h42v56h36v103" fill="#bad8f7"/>
                <g stroke="#173763" stroke-width="3">
                    <path fill="#ffb735" d="M119 326V80l13-48 13 48v246Z"/>
                    <path d="M120 99l24 25-24 25 24 25-24 25 24 25-24 25 24 25-24 25M132 32L39 80m93-48 219 48"/>
                    <path fill="#ffb735" d="M28 80h345v16H28Z"/>
                    <path fill="#173763" d="M35 96h45v22H35Z"/>
                    <path fill="white" d="M145 96h24l10 17v17h-34Z"/>
                    <path d="M311 96v33l-36 22m36-22 36 22"/>
                    <path fill="#ffb735" d="M263 151h96v13h-96Z"/>
                </g>
                <use href="#piso" x="282" y="283"/><use href="#piso" x="282" y="240"/><use href="#piso" x="282" y="197"/>
                <path d="M12 327h496m-405 17h265" stroke="#173763" stroke-width="3"/>
                <g class="camion">
                    <path fill="#1457ca" stroke="#102e57" stroke-width="4" d="M55 221h148v87H55Z"/>
                    <path fill="#fff" stroke="#102e57" stroke-width="4" d="M203 248h46l25 34v26h-71Z"/>
                    <path fill="#84b9ed" d="M216 258h28l15 21h-43Z"/>
                    <path stroke="white" stroke-width="7" d="m110 262 13 13 25-28"/>
                    <use href="#rueda" x="90" y="310"/><use href="#rueda" x="235" y="310"/>
                </g>
            </svg>
        </section>
        <section id="recorrido" aria-label="Cómo funciona ObraSync">
            <article><h2>Compras</h2><p>Envía la orden por correo con copia a ObraSync. El asistente registra los datos y te avisa si falta información.</p></article>
            <article><h2>Despacho</h2><p>El transportista inicia la ruta con un QR o desde Telegram e informa a qué hora estima llegar.</p></article>
            <article><h2>Recepción</h2><p>El equipo de obra confirma la llegada y registra faltantes o daños. Cada novedad queda asociada a la orden.</p></article>
        </section>
    </main>
</body>
</html>
