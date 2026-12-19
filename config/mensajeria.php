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

// Agente de IA: Ollama (local) u OpenRouter, ambos por la API compatible con OpenAI.
// Fail-closed: sin proveedor explícito y modelo, el agente no responde (y OpenRouter exige clave).
$llmProveedor = strtolower(trim((string) getenv('LLM_PROVIDER')));
$llmModelo    = trim((string) getenv('LLM_MODEL'));
$llmClave     = trim((string) getenv('LLM_API_KEY'));
$llmUrl       = trim((string) getenv('LLM_BASE_URL'));
if ($llmUrl === '') {
    $llmUrl = $llmProveedor === 'openrouter'
        ? 'https://openrouter.ai/api/v1'
        : 'http://host.docker.internal:11434/v1';
}
// Voz con un modelo de audio (OpenRouter): solo con clave y LLM_VOZ_MODEL; si no, la página usa la voz del navegador
$vozModelo = trim((string) getenv('LLM_VOZ_MODEL'));
$vozVoz    = preg_match('/^[a-z]{3,12}$/', (string) getenv('LLM_VOZ_VOZ')) ? (string) getenv('LLM_VOZ_VOZ') : 'alloy';
$llmHabilitado = in_array($llmProveedor, ['ollama', 'openrouter'], true)
    && $llmModelo !== ''
    && ($llmProveedor !== 'openrouter' || $llmClave !== '');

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
    // Fail-closed: sin LLM_PROVIDER + LLM_MODEL (y clave en OpenRouter) no responde nadie automáticamente.
    'agente' => [
        'habilitado'  => $llmHabilitado,
        'proveedor'   => $llmProveedor,
        'base_url'    => $llmUrl,
        'api_key'     => $llmProveedor === 'openrouter' ? $llmClave : '',
        'modelo'      => $llmModelo,
        'max_tokens'  => 700,
        'timeout_seg' => max(10, (int) (getenv('LLM_TIMEOUT') ?: 120)),   // un modelo local puede tardar
        'contexto'    => 20,   // últimos mensajes que se envían como contexto
        'max_intentos' => 3,
        'voz' => [
            'habilitado' => $llmProveedor === 'openrouter' && $llmClave !== '' && $vozModelo !== '',
            'modelo'     => $vozModelo,
            'voz'        => $vozVoz,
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
