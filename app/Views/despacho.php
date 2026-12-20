<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Inicio de despacho · ObraSync</title>
    <style>
        :root { --ink:#132f47; --blue:#1654bc; --line:#cfdae3; }
        * { box-sizing:border-box }
        body { margin:0; color:var(--ink); font:16px/1.45 "Segoe UI",sans-serif;
            min-height:100vh; background:linear-gradient(165deg,#e1edf5,#f6f8fa 60%); padding:5vh 14px }
        main { max-width:460px; margin:auto; background:white; border-radius:20px;
            box-shadow:0 14px 42px #16355015; padding:clamp(18px,5vw,32px) }
        header { font-weight:800; color:var(--blue); letter-spacing:.03em }
        h1 { font-size:1.65rem; margin:8px 0 20px; letter-spacing:-.035em }
        section { padding:16px; background:#edf5ff; border-radius:12px; overflow-wrap:anywhere }
        section strong, label { display:block; font-weight:650 }
        section strong { font-size:1.15rem }
        label { margin-top:18px }
        small { color:#476078; font-weight:400 }
        #ventana { margin-top:12px; border-top:1px solid var(--line); padding-top:12px }
        input, textarea, button { display:block; width:100%; min-width:0; font:inherit; color:inherit;
            border:1px solid var(--line); border-radius:10px; padding:12px; background:white; margin-top:6px }
        textarea { resize:vertical }
        button { background:var(--blue); color:white; font-weight:700; border:none; margin-top:22px; cursor:pointer }
        button:disabled { opacity:.6; cursor:wait }
        output { display:block; margin-top:6px; font-weight:600; color:#107146 }
        output[data-estado="antes"] { color:#ad5000 }
        output[data-estado="tarde"], [role="alert"] { color:#b42330 }
        #mensaje:empty { display:none }
    </style>
    <script defer src="/assets/js/despacho.js?v=2"></script>
</head>
<body>
<main>
    <header>ObraSync</header>
    <h1>Inicio de despacho</h1>
    <p id="mensaje" role="status">Consultando el retiro…</p>
    <form hidden>
        <section>
            <small id="retiro"></small>
            <strong id="destino"></strong>
            <div id="ventana">Ventana de entrega comprometida</div>
            <strong id="horario"></strong>
            <small id="zona"></small>
        </section>
        <label for="eta">Fecha y hora estimada de llegada</label>
        <input required type="datetime-local" id="eta" aria-describedby="aviso">
        <output id="aviso" for="eta"></output>
        <label for="nota">Comentario <small id="requisito">(opcional)</small></label>
        <textarea id="nota" maxlength="1000" rows="2"></textarea>
        <p id="error" role="alert"></p>
        <button>Iniciar despacho</button>
    </form>
</main>
</body>
</html>
