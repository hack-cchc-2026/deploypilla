# Proposal

## Why
Las alertas de inactividad no devuelven al responsable al paso pendiente. Administración necesita limitar la insistencia del agente y saber qué puede hacer.

## What Changes
- Configurar activación, intervalo y máximo de recordatorios por etapa para órdenes nuevas. Separar habilidades reales de mejoras posibles.
- Recordar al responsable su tarea con el enlace vigente. Detenerse ante respuesta, avance o límite, sin cambiar estados ni duplicar avisos.

## Capabilities
### New Capabilities
- `admin-agente`: configuración y catálogo en Administración.

### Modified Capabilities
- `pedidos`: determinar etapa pendiente y destinatario.
- `mensajeria`: programar recordatorios y reconocer respuestas.

## Impact
Módulos afectados: admin-agente, pedidos y mensajeria. Migración SQL Server, permisos, SPA y worker. No contactar órdenes anteriores ni modificar el envío inicial, QR, Telegram o la aprobación automática.
