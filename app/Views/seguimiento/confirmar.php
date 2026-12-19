<?php
/** Vista pública de confirmación. Variables: $estado, $preguntas, $consulta, $token, $aviso */
$e = static fn($t): string => htmlspecialchars((string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$mensajes = [
    'invalida' => ['Enlace no válido', 'Este enlace no es válido. Revise que copió la dirección completa del correo.'],
    'usada'    => ['Ya fue respondida', 'Esta consulta ya fue respondida. ¡Gracias!'],
    'vencida'  => ['Enlace vencido', 'Este enlace venció. Solicite una nueva consulta a la obra.'],
    'error'    => ['No pudimos registrar su respuesta', 'Ocurrió un error. Intente nuevamente en unos minutos.'],
    'gracias'  => ['¡Gracias!', 'Registramos su respuesta. Ya puede cerrar esta ventana.'],
];
?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Consulta de seguimiento | ObraSync</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; background: #f9fafb; color: #1f2937; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; }
        .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 28px; width: 100%; max-width: 520px; }
        .logo { font-size: 20px; font-weight: 700; margin-bottom: 18px; } .logo span { color: #2563eb; }
        h1 { font-size: 19px; margin-bottom: 6px; } .ref { color: #6b7280; margin-bottom: 18px; }
        .preg { border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px 14px; margin-bottom: 10px; }
        .preg p { margin-bottom: 8px; font-weight: 600; }
        .opts label { display: inline-flex; align-items: center; gap: 6px; margin-right: 18px; cursor: pointer; }
        textarea { width: 100%; border: 1px solid #d1d5db; border-radius: 8px; padding: 10px; font: inherit; resize: vertical; min-height: 70px; margin: 6px 0 16px; }
        .nota { background: #f3f4f6; border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; color: #374151; }
        .aviso { background: #fef2f2; color: #b91c1c; border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; }
        button { width: 100%; background: #2563eb; color: #fff; border: 0; border-radius: 8px; padding: 13px; font-size: 16px; font-weight: 600; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .msg { color: #4b5563; line-height: 1.6; }
    </style>
</head>
<body>
<div class="card">
    <div class="logo">Obra<span>Sync</span></div>
<?php if ($estado === 'ok' && $consulta): ?>
    <h1>Consulta de seguimiento</h1>
    <p class="ref">Pedido <strong><?= $e($consulta['Referencia']) ?></strong></p>
    <?php if ($aviso): ?><div class="aviso"><?= $e($aviso) ?></div><?php endif; ?>
    <?php if (!empty($consulta['Nota'])): ?><div class="nota"><?= nl2br($e($consulta['Nota'])) ?></div><?php endif; ?>
    <form method="post" action="/seguimiento/confirmar">
        <input type="hidden" name="t" value="<?= $e($token) ?>">
        <?php foreach ($preguntas as $codigo => $texto): ?>
        <div class="preg">
            <p><?= $e($texto) ?></p>
            <div class="opts">
                <label><input type="radio" name="r[<?= $e($codigo) ?>]" value="si" required> Sí</label>
                <label><input type="radio" name="r[<?= $e($codigo) ?>]" value="no"> No</label>
            </div>
        </div>
        <?php endforeach; ?>
        <label for="comentario" class="msg">Comentario (opcional)</label>
        <textarea id="comentario" name="comentario" maxlength="500" placeholder="Ej: se despacha el lunes"></textarea>
        <button type="submit">Confirmar respuesta</button>
    </form>
<?php else:
    [$titulo, $texto] = $mensajes[$estado] ?? $mensajes['invalida']; ?>
    <h1><?= $e($titulo) ?></h1>
    <p class="msg" style="margin-top:8px;"><?= $e($texto) ?></p>
<?php endif; ?>
</div>
</body>
</html>
