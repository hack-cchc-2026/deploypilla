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
$agenteKey = trim((string) getenv('ANTHROPIC_API_KEY'));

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

    // Agente de IA del chat web (fail-closed: sin clave no responde nadie automáticamente)
    'agente' => [
        'habilitado'  => $agenteKey !== '',
        'api_key'     => $agenteKey,
        'modelo'      => getenv('AGENTE_MODELO') ?: 'claude-haiku-5-5',
        'max_tokens'  => 600,
        'timeout_seg' => 30,
        'contexto'    => 20,   // últimos mensajes que se envían como contexto
        'max_intentos' => 3,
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
