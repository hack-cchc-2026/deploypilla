<?php
/**
 * ObraSync - Documento imprimible de la orden de retiro
 *
 * Formato del retiro: número (<OC>-R<n>) y OC padre, bodega/proveedor de origen,
 * obra de destino, ventana de retiro, transporte (repartidor o transportista),
 * productos con las cantidades del retiro y firmas de entrega/retiro/recepción.
 * El PDF se genera con el diálogo de impresión del navegador.
 *
 * Variables: $oc (cabecera enriquecida del retiro), $items (líneas del retiro).
 */

$e = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

$MES = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$DIA = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

$dt = function ($v) {
    if ($v instanceof \DateTimeInterface) {
        return \DateTimeImmutable::createFromInterface($v);
    }
    try {
        return $v ? new \DateTimeImmutable((string) $v) : null;
    } catch (\Throwable) {
        return null;
    }
};
$fechaLarga = function ($v) use ($dt, $MES, $DIA) {
    $d = $dt($v);
    if (!$d) {
        return '';
    }
    return $DIA[(int) $d->format('w')] . ' ' . $d->format('j') . ' de ' . $MES[(int) $d->format('n')] . ' de ' . $d->format('Y');
};
$hora = fn($v) => ($d = $dt($v)) ? $d->format('H:i') : '';
$cant = function ($v) {
    $n = rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    return str_replace('.', ',', $n);
};

$proveedor   = $oc['ProveedorNombre'] ?: $oc['ProveedorContacto'];
$repartidor  = $oc['RepartidorNombre'] ?: $oc['RepartidorEmail'];
$quienRetira = $oc['Transportista'] ?: $repartidor;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $e($oc['NumeroOC']) ?> · Orden de retiro</title>
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <style>
        :root {
            --ink: #1f2937;
            --muted: #6b7280;
            --line: #9ca3af;
            --accent: #2563eb;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: Georgia, 'Times New Roman', serif;
            color: var(--ink);
            background: #e5e7eb;
            padding: 24px 12px 80px;
        }
        .hoja {
            background: #fff;
            max-width: 820px;
            margin: 0 auto;
            padding: 48px 56px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, .18);
        }
        .doc-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 3px double var(--ink);
            padding-bottom: 16px;
            margin-bottom: 24px;
        }
        .doc-titulo h1 { font-size: 26px; letter-spacing: 2px; }
        .doc-titulo .doc-sub { color: var(--muted); font-size: 13px; margin-top: 4px; }
        .doc-num { text-align: right; font-size: 15px; }
        .doc-num strong { font-size: 18px; display: block; }
        .doc-estado {
            display: inline-block;
            margin-top: 6px;
            padding: 2px 10px;
            border: 1px solid var(--line);
            border-radius: 10px;
            font-size: 11px;
            letter-spacing: 1px;
        }
        .bloque { margin-bottom: 20px; }
        .bloque h2 {
            font-size: 12px;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--accent);
            border-bottom: 1px solid var(--line);
            padding-bottom: 4px;
            margin-bottom: 8px;
        }
        .cols { display: flex; gap: 32px; }
        .cols > div { flex: 1; }
        .campo { font-size: 14px; line-height: 1.5; margin-bottom: 2px; }
        .campo .lbl { color: var(--muted); font-size: 12px; }
        table.items { width: 100%; border-collapse: collapse; font-size: 14px; }
        table.items th, table.items td { border: 1px solid var(--line); padding: 7px 10px; text-align: left; }
        table.items th { background: #f3f4f6; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; }
        table.items td.num { text-align: right; white-space: nowrap; }
        .firma { margin-top: 56px; display: flex; gap: 40px; }
        .firma > div { flex: 1; border-top: 1px solid var(--ink); padding-top: 6px; font-size: 13px; color: var(--muted); }
        .barra {
            position: fixed;
            top: 0; left: 0; right: 0;
            display: flex;
            justify-content: center;
            gap: 12px;
            padding: 10px;
            background: #111827;
            font-family: -apple-system, 'Segoe UI', Roboto, sans-serif;
        }
        .barra button {
            padding: 8px 18px;
            border: 0;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }
        .barra .btn-print { background: var(--accent); color: #fff; }
        .barra .btn-close { background: #374151; color: #e5e7eb; }
        body { padding-top: 64px; }

        @page { size: letter; margin: 16mm; }
        @media print {
            body { background: #fff; padding: 0; }
            .hoja { box-shadow: none; max-width: none; padding: 0; }
            .barra { display: none; }
        }
    </style>
</head>
<body>
    <div class="barra">
        <button class="btn-print" onclick="window.print()">Imprimir / Guardar como PDF</button>
        <button class="btn-close" onclick="window.close()">Cerrar</button>
    </div>

    <div class="hoja">
        <div class="doc-head">
            <div class="doc-titulo">
                <h1>ORDEN DE RETIRO</h1>
                <div class="doc-sub">ObraSync — Entrega parcial de una orden de compra</div>
            </div>
            <div class="doc-num">
                <span class="lbl">N° de retiro</span>
                <strong><?= $e($oc['NumeroOC']) ?></strong>
                <div class="doc-estado"><?= $e($oc['EstadoActual']) ?></div>
            </div>
        </div>

        <div class="cols">
            <div class="bloque">
                <h2>Orden de compra</h2>
                <div class="campo"><strong><?= $e($oc['NumeroPadre']) ?></strong></div>
                <div class="campo"><span class="lbl">Documento de respaldo de esta entrega.</span></div>
                <div class="campo"><span class="lbl">Retiro programado por:</span> <?= $e($oc['EmisorNombre'] ?: $oc['EmisorEmail']) ?></div>
                <div class="campo"><span class="lbl">Fecha de emisión:</span> <?= $e($fechaLarga($oc['FechaCreacion'])) ?></div>
            </div>
            <div class="bloque">
                <h2>Origen (bodega / proveedor)</h2>
                <div class="campo"><strong><?= $e($proveedor) ?></strong></div>
                <?php if ($oc['ProveedorNombre'] && $oc['ProveedorContacto']): ?>
                    <div class="campo">Contacto: <?= $e($oc['ProveedorContacto']) ?></div>
                <?php endif; ?>
                <?php if ($oc['ProveedorRut']): ?><div class="campo">RUT: <?= $e($oc['ProveedorRut']) ?></div><?php endif; ?>
                <?php if ($oc['ProveedorDireccion']): ?><div class="campo"><?= $e($oc['ProveedorDireccion']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="cols">
            <div class="bloque">
                <h2>Obra de destino</h2>
                <div class="campo"><strong><?= $e($oc['ObraNombre']) ?></strong></div>
                <?php if ($oc['ObraDireccion']): ?><div class="campo"><?= $e($oc['ObraDireccion']) ?></div><?php endif; ?>
            </div>
            <div class="bloque">
                <h2>Retiro y transporte</h2>
                <div class="campo">
                    <span class="lbl">Ventana de retiro:</span>
                    <?= $e($fechaLarga($oc['VentanaDesde'])) ?>,
                    entre las <?= $e($hora($oc['VentanaDesde'])) ?> y las <?= $e($hora($oc['VentanaHasta'])) ?> horas
                </div>
                <div class="campo"><span class="lbl">Recibe en obra:</span> <strong><?= $e($oc['ResponsableRecepcion']) ?></strong></div>
                <?php if ($quienRetira): ?>
                    <div class="campo"><span class="lbl">Retira:</span> <strong><?= $e($quienRetira) ?></strong></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="bloque">
            <h2>Productos de este retiro</h2>
            <table class="items">
                <thead>
                    <tr><th style="width:90px">Cant.</th><th style="width:130px">SKU</th><th>Descripción</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td class="num"><?= $e($cant($it['CantidadSolicitada'])) ?></td>
                            <td><?= $e($it['SKU']) ?></td>
                            <td><?= $e($it['Descripcion']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($oc['Observaciones']): ?>
            <div class="bloque">
                <h2>Observaciones</h2>
                <div class="campo"><?= $e($oc['Observaciones']) ?></div>
            </div>
        <?php endif; ?>

        <div class="firma">
            <div>Entrega en bodega (nombre y firma)</div>
            <div>Retira <?= $quienRetira ? '(' . $e($quienRetira) . ')' : '(nombre y firma)' ?></div>
            <div>Recibe en obra <?= $oc['ResponsableRecepcion'] ? '(' . $e($oc['ResponsableRecepcion']) . ')' : '(nombre y firma)' ?></div>
        </div>

        <?php if (!empty($qrEnlace)): ?>
        <div class="bloque" style="text-align:center">
            <h2>Inicio de ruta del transportista</h2>
            <div id="qr" style="display:inline-block;width:44mm"></div>
            <div class="campo" style="margin-top:6px">
                Escanee para consultar la ventana de entrega e iniciar el despacho, sin contraseña.<br>
                <small style="word-break:break-all"><?= $e($qrEnlace) ?></small>
            </div>
        </div>
        <script src="/assets/js/vendor/qrcode.js"></script>
        <script>
            (function () {
                var q = qrcode(0, 'M');
                q.addData(<?= json_encode($qrEnlace) ?>);
                q.make();
                document.getElementById('qr').innerHTML = q.createSvgTag({cellSize: 4, margin: 16, scalable: true});
            })();
        </script>
        <?php endif; ?>
    </div>
</body>
</html>
