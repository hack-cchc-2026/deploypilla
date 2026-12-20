<?php
/**
 * ObraSync - Documento de guía de despacho recibida (formato estándar)
 *
 * Renderiza la guía registrada desde el correo del proveedor: folio, proveedor
 * emisor, obra de destino, OC/retiro asociado, correo de origen, contenido
 * extraído del PDF y huella SHA-256 para verificación de integridad.
 * El PDF se genera con el diálogo de impresión del navegador.
 *
 * Variables: $g (guía enriquecida con OC, proveedor, obra y correo),
 *            $texto (texto extraído del PDF, o null si no hay),
 *            $adjunto (adjunto almacenado enlazado por huella, o null).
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
$fechaHora = function ($v) use ($dt, $fechaLarga) {
    $d = $dt($v);
    return $d ? $fechaLarga($v) . ', ' . $d->format('H:i') . ' hrs' : '';
};

$proveedor = $g['ProveedorNombre'] ?: $g['ProveedorContacto'];
$esRetiro  = ($g['Tipo'] ?? 'COMPRA') === 'RETIRO';
$tituloDoc = $esRetiro ? 'Retiro' : 'Orden de compra';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $e($g['Folio']) ?> · Guía de despacho</title>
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
        .contenido {
            font-family: 'Courier New', monospace;
            font-size: 12.5px;
            line-height: 1.45;
            white-space: pre-wrap;
            word-break: break-word;
            border: 1px solid var(--line);
            background: #f9fafb;
            padding: 14px 16px;
            max-height: none;
        }
        .sin-contenido { color: var(--muted); font-style: italic; font-size: 13px; }
        .huella {
            font-family: 'Courier New', monospace;
            font-size: 11px;
            word-break: break-all;
            color: var(--muted);
        }
        .firma { margin-top: 56px; display: flex; gap: 48px; }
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
        .barra a.btn-pdf {
            padding: 8px 18px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            background: #059669;
            color: #fff;
            text-decoration: none;
        }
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
        <?php if ($adjunto !== null): ?>
            <a class="btn-pdf" href="/correo-ai/adjunto?id=<?= (int) $adjunto['IdAdjuntoCorreo'] ?>" target="_blank" rel="noopener">Ver PDF original</a>
        <?php endif; ?>
        <button class="btn-close" onclick="window.close()">Cerrar</button>
    </div>

    <div class="hoja">
        <div class="doc-head">
            <div class="doc-titulo">
                <h1>GUÍA DE DESPACHO</h1>
                <div class="doc-sub">ObraSync — Revisión de guía recibida del proveedor</div>
            </div>
            <div class="doc-num">
                <span class="lbl">Folio</span>
                <strong><?= $e($g['Folio']) ?></strong>
            </div>
        </div>

        <div class="cols">
            <div class="bloque">
                <h2>Emisor (proveedor)</h2>
                <div class="campo"><strong><?= $e($proveedor) ?></strong></div>
                <?php if ($g['ProveedorNombre'] && $g['ProveedorContacto']): ?>
                    <div class="campo">Contacto: <?= $e($g['ProveedorContacto']) ?></div>
                <?php endif; ?>
                <?php if ($g['ProveedorRut']): ?><div class="campo">RUT: <?= $e($g['ProveedorRut']) ?></div><?php endif; ?>
            </div>
            <div class="bloque">
                <h2>Obra de destino</h2>
                <div class="campo"><strong><?= $e($g['ObraNombre']) ?></strong></div>
                <?php if ($g['ObraDireccion']): ?><div class="campo"><?= $e($g['ObraDireccion']) ?></div><?php endif; ?>
                <?php if ($g['ResponsableRecepcion']): ?>
                    <div class="campo"><span class="lbl">Recibe:</span> <?= $e($g['ResponsableRecepcion']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="cols">
            <div class="bloque">
                <h2>Documento asociado</h2>
                <div class="campo"><strong><?= $e($tituloDoc) ?> <?= $e($g['NumeroOC']) ?></strong>
                    <span class="doc-estado"><?= $e($g['EstadoActual']) ?></span></div>
                <?php if ($esRetiro && $g['NumeroPadre']): ?>
                    <div class="campo"><span class="lbl">Orden de compra:</span> <?= $e($g['NumeroPadre']) ?></div>
                <?php endif; ?>
            </div>
            <div class="bloque">
                <h2>Correo de origen</h2>
                <div class="campo"><span class="lbl">De:</span> <?= $e($g['Remitente']) ?></div>
                <div class="campo"><span class="lbl">Asunto:</span> <?= $e($g['Asunto']) ?></div>
                <div class="campo"><span class="lbl">Recibida:</span> <?= $e($fechaHora($g['FechaCorreo'])) ?></div>
            </div>
        </div>

        <div class="bloque">
            <h2>Contenido de la guía</h2>
            <?php if ($texto !== null && $texto !== ''): ?>
                <div class="contenido"><?= $e($texto) ?></div>
            <?php else: ?>
                <p class="sin-contenido">No hay contenido extraído del PDF: el correo no trajo texto legible del adjunto.</p>
            <?php endif; ?>
        </div>

        <div class="bloque">
            <h2>Verificación de integridad</h2>
            <div class="campo"><span class="lbl">Huella SHA-256 del PDF recibido:</span></div>
            <div class="huella"><?= $e($g['Huella']) ?></div>
            <div class="campo" style="margin-top:6px"><span class="lbl">
                Si el proveedor reenvía la guía, el sistema compara esta huella y detecta versiones distintas del mismo folio.
            </span></div>
        </div>

        <div class="firma">
            <div>Recibí conforme (nombre y firma)</div>
            <div>Fecha y hora de recepción</div>
        </div>
    </div>
</body>
</html>
