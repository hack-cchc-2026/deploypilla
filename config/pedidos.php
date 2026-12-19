<?php
/**
 * ObraSync - Configuración del módulo Pedidos (umbrales de alerta / SLA)
 *
 * Valores por defecto razonables; se pueden ajustar por entorno. No hay secretos aquí.
 * Referencias al informe CChC-Gemines 2026: el distribuidor debe resolver en ~1 semana (cap. 11);
 * el aviso debe llegar ANTES del atraso (cap. 10).
 */

return [
    // Horas antes del inicio de la ventana de entrega en que un pedido que aún no sale en ruta se marca "en riesgo"
    'aviso_sin_despacho_horas' => (int) (getenv('PEDIDOS_AVISO_SIN_DESPACHO_HORAS') ?: 24),

    // Horas sin ningún evento, por estado, antes de marcar inactividad. 'default' aplica al resto de los estados abiertos.
    'inactividad_horas' => [
        'PENDIENTE_APROBACION' => 24,
        'APROBADA'             => 24,
        'EN_REVISION_ORIGEN'   => 24,
        'default'              => 48,
    ],

    // Seguimiento (tracking) de pedidos en ruta: horas sin ninguna novedad antes de alertar "sin respuesta del seguimiento"
    'seguimiento_silencio_horas' => (int) (getenv('PEDIDOS_SEGUIMIENTO_SILENCIO_HORAS') ?: 3),
    // Un pedido en ruta sin hora estimada de llegada se marca en riesgo cuando faltan estas horas (o menos) para la ventana
    'aviso_sin_eta_horas' => (int) (getenv('PEDIDOS_AVISO_SIN_ETA_HORAS') ?: 4),

    // Días máximos de una disputa o reposición antes de alertar (el distribuidor debe resolver en ~1 semana)
    'disputa_dias_max' => (int) (getenv('PEDIDOS_DISPUTA_DIAS_MAX') ?: 7),

    // Límite de interpretaciones de texto libre por usuario y minuto (el modelo local es costoso)
    'interpretar_por_minuto' => 6,
    'texto_max'              => 1500,

    // Enlaces de acción (check / chat / voz): vigencia en horas y usos del chat por minuto
    'enlace_horas'           => (int) (getenv('PEDIDOS_ENLACE_HORAS') ?: 48),
    'enlace_chat_por_minuto' => 24,   // un turno de voz = escuchar + chat + hablar

    // Orquestador conversacional por enlace: vigencia (el enlace da poderes de Comprador sin contraseña: corta) y usos por minuto
    'orquestador_horas'      => (int) (getenv('PEDIDOS_ORQUESTADOR_HORAS') ?: 12),
    'orquestador_por_minuto' => 20,

    // Cada cuántos segundos el worker evalúa las alertas
    'alertas_intervalo_seg' => 60,

    // Estados finales (no generan alertas ni pendientes)
    'estados_finales' => ['RECHAZADA', 'INGRESADO_A_BODEGA', 'CERRADA'],

    // Estados previos a la salida en ruta (para "sin despacho a tiempo")
    'estados_pre_ruta' => [
        'PENDIENTE_APROBACION', 'DEVUELTA_EMISOR', 'APROBADA', 'EN_REVISION_ORIGEN',
        'REVISION_CON_DIFERENCIAS', 'EN_PREPARACION', 'EMPACADO', 'LISTO_PARA_RETIRO',
        'ENTREGADO_A_TRANSPORTISTA',
    ],

    'estados_en_ruta' => ['EN_RUTA', 'REPROGRAMADO', 'INCIDENCIA_RUTA'],
];
