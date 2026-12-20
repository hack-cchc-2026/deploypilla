# Design

## Context
Pedidos calcula alertas y ya emite enlaces. Mensajería lee IMAP y entrega correos mediante una cola persistente. No hay parámetros editables de seguimiento.

## Goals / Non-Goals
Facilitar que cada responsable termine su paso sin aprobar ni confirmar por él. No cambiar el flujo inicial ni contactar las órdenes de la demo.

## Decisions
- admin-agente: política global persistida, inicialmente pausada con 180 minutos y dos reenvíos. Conservar el corte de primera activación al pausar y reanudar. GET y PUT bajo Administración, permisos para Admin, validación de enteros y auditoría. Mostrar habilidades y mejoras separadas.
- pedidos: usar la creación de la OC raíz y el evento efectivo de etapa, no el último comentario. Reutilizar los enlaces restringidos. Excluir etapas sin acción. Sin cuenta del chofer no buscar por nombre. Informar omisiones sin repetir registros en cada ciclo.
- mensajeria: evaluar periódicamente sin IA, enlazar avisos originales y recordatorios con el evento, correlacionar respuestas IMAP por remitente e identificador de mensaje y excluir automáticas. La respuesta detiene la etapa, no la siguiente. Revalidar al entregar, separar reintentos técnicos del contador y evitar duplicados mediante unicidad persistida.

## Risks / Trade-offs
Una contestación fuera del hilo no identifica inequívocamente la etapa. No atribuirla por asunto. Si no hay datos de destinatario no se reenvía. Probar sin SMTP real ni cambios en pedidos históricos.
