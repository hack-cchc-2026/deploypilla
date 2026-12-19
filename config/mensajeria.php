<?php
/**
 * ObraSync - Configuración del módulo de mensajería (correo y Telegram)
 *
 * Los secretos vienen SOLO de variables de entorno (.env). Si faltan, el canal
 * queda deshabilitado (fail-closed): nunca se asumen valores por defecto para
 * usuario, contraseña ni token.
 */

$mailUser = trim((string) getenv('MAIL_USER'));
$mailPass = (string) getenv('MAIL_APP_PASSWORD');
$tgToken  = trim((string) getenv('TELEGRAM_BOT_TOKEN'));
// Agente de IA. Proveedores: ollama (local) y openrouter (API estándar de chat, con LLM_*) o gemini y anthropic
// (con GEMINI_API_KEY / ANTHROPIC_API_KEY y AGENTE_PROVEEDOR). Fail-closed: sin clave o modelo, el agente no responde.
$llmProveedor = strtolower(trim((string) getenv('LLM_PROVIDER')));
$llmModelo    = trim((string) getenv('LLM_MODEL'));
$llmClave     = trim((string) getenv('LLM_API_KEY'));
$llmUrl       = trim((string) getenv('LLM_BASE_URL'));
if ($llmUrl === '') {
    $llmUrl = $llmProveedor === 'openrouter'
        ? 'https://openrouter.ai/api/v1'
        : 'http://host.docker.internal:11434/v1';
}
$ollamaModelo = trim((string) getenv('LLM_FALLBACK_MODEL'));
$usaLlm = in_array($llmProveedor, ['ollama', 'openrouter'], true);

$geminiKey = trim((string) getenv('GEMINI_API_KEY'));
$claudeKey = trim((string) getenv('ANTHROPIC_API_KEY'));
// Proveedor clásico: AGENTE_PROVEEDOR=gemini|anthropic; si no se indica, el que tenga clave (gemini primero)
$agenteProv = strtolower(trim((string) getenv('AGENTE_PROVEEDOR')));
if (!in_array($agenteProv, ['gemini', 'anthropic'], true)) {
    $agenteProv = $geminiKey !== '' || $claudeKey === '' ? 'gemini' : 'anthropic';
}
$agenteKey = $agenteProv === 'gemini' ? $geminiKey : $claudeKey;
$agenteModeloDef = $agenteProv === 'gemini' ? 'gemini-3.5-flash-lite' : 'claude-haiku-5-5';

// Voz con un modelo de audio (solo OpenRouter): con clave y LLM_VOZ_MODEL; si no, la página usa la voz del navegador
$vozModelo = trim((string) getenv('LLM_VOZ_MODEL'));
$vozStt    = trim((string) getenv('LLM_STT_MODEL'));   // opcional: modelo que transcribe lo que dice la persona (si falta, el de voz)
$vozVoz    = preg_match('/^[a-z]{3,12}$/', (string) getenv('LLM_VOZ_VOZ')) ? (string) getenv('LLM_VOZ_VOZ') : 'alloy';

return [
    'email' => [
        'habilitado'       => $mailUser !== '' && $mailPass !== '',
        'smtp_host'        => getenv('MAIL_SMTP_HOST') ?: 'smtp.gmail.com',
        'smtp_port'        => (int) (getenv('MAIL_SMTP_PORT') ?: 587),
        'imap_host'        => getenv('MAIL_IMAP_HOST') ?: 'imap.gmail.com',
        'imap_port'        => (int) (getenv('MAIL_IMAP_PORT') ?: 993),
        'usuario'          => $mailUser,
        'password'         => $mailPass,
        'remitente_nombre' => getenv('MAIL_FROM_NAME') ?: 'ObraSync',
    ],

    'telegram' => [
        'habilitado' => $tgToken !== '',
        'token'      => $tgToken,
    ],

    // Agente de IA (chat web e interpretación de novedades de pedidos).
    // Fail-closed: sin proveedor, modelo (y clave) no responde nadie automáticamente.
    'agente' => [
        'habilitado'  => $usaLlm ? ($llmModelo !== '' && ($llmProveedor !== 'openrouter' || $llmClave !== '' || $ollamaModelo !== '')) : $agenteKey !== '',
        'proveedor'   => $usaLlm ? $llmProveedor : $agenteProv,
        'base_url'    => $usaLlm ? $llmUrl : '',
        'api_key'     => $usaLlm ? ($llmProveedor === 'openrouter' ? $llmClave : '') : $agenteKey,
        'modelo'      => $usaLlm ? $llmModelo : (getenv('AGENTE_MODELO') ?: $agenteModeloDef),
        'ollama_modelo' => $ollamaModelo,
        'ollama_url' => getenv('LLM_FALLBACK_URL') ?: 'http://host.docker.internal:11434/v1',
        'max_tokens'  => 700,
        'timeout_seg' => $usaLlm ? max(10, (int) (getenv('LLM_TIMEOUT') ?: 120)) : 30,   // un modelo local puede tardar
        'contexto'    => 20,   // últimos mensajes que se envían como contexto
        'max_intentos' => 3,
        'voz' => [
            'habilitado' => $usaLlm && $llmProveedor === 'openrouter' && $llmClave !== '' && $vozModelo !== '',
            'modelo'     => $vozModelo,
            'modelo_stt' => $vozStt,
            'voz'        => $vozVoz,
        ],
    ],

    // Órdenes de compra recibidas por correo (el sistema va en copia). Lee PDF e imágenes con un modelo multimodal
    // (solo OpenRouter, con LLM_DOC_MODEL). Sin modelo se lee únicamente el cuerpo del correo.
    'oc_correo' => [
        'habilitado'      => filter_var(getenv('OC_CORREO') !== false && getenv('OC_CORREO') !== '' ? getenv('OC_CORREO') : '1', FILTER_VALIDATE_BOOLEAN),
        'modelo_doc'      => $usaLlm && $llmProveedor === 'openrouter' ? trim((string) getenv('LLM_DOC_MODEL')) : '',
        'exigir_auth'     => filter_var(getenv('OC_CORREO_EXIGIR_AUTH') !== false && getenv('OC_CORREO_EXIGIR_AUTH') !== '' ? getenv('OC_CORREO_EXIGIR_AUTH') : '1', FILTER_VALIDATE_BOOLEAN),
        // Servidor que verificó SPF/DKIM (Gmail agrega "Authentication-Results: mx.google.com; ..."). Vacío = cualquiera
        'auth_servidor'   => strtolower(trim((string) (getenv('OC_CORREO_AUTH_SERVIDOR') !== false && getenv('OC_CORREO_AUTH_SERVIDOR') !== '' ? getenv('OC_CORREO_AUTH_SERVIDOR') : 'mx.google.com'))),
        'por_hora_usuario' => 20,
    ],

    // Consultas de seguimiento al proveedor (enlace de confirmación por correo)
    'seguimiento' => [
        'url_base'     => rtrim(getenv('APP_URL') ?: 'http://localhost:8081', '/'),
        'vigencia_dias' => 7,
        'preguntas'    => [
            'PREPARADO'  => '¿El pedido ya fue preparado?',
            'DESPACHADO' => '¿El pedido ya fue despachado?',
            'ENTREGADO'  => '¿El pedido ya fue entregado en obra?',
        ],
    ],

    'cola' => [
        'max_intentos'           => (int) (getenv('MENSAJERIA_MAX_INTENTOS') ?: 3),
        'espera_reintento_seg'   => 60,
        'imap_intervalo_seg'     => (int) (getenv('MENSAJERIA_IMAP_INTERVALO') ?: 30),
        'lote_envio'             => 10,
        // Corto a propósito: mientras Telegram espera, la cola de envío no se procesa
        'telegram_long_poll_seg' => 5,
    ],

    'limites' => [
        'cuerpo_max'               => 10000,
        'asunto_max'               => 200,
        'envios_por_minuto_usuario' => 10,
        'codigo_vinculo_horas'     => 24,
        'cuerpo_web_max'           => 4000,
        'web_por_minuto_usuario'   => 10,
    ],
];
