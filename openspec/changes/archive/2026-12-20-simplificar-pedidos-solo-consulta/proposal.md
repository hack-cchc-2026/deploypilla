# Proposal

## Why
Pedidos mezcla seguimiento, administración y operación. Para consultar el avance de una compra o un retiro no se necesitan formularios de gestión ni datos comerciales.

## What Changes
- Dejar `/pedidos` en modo de consulta para todos los roles, con búsqueda, filtros, alertas, ventana, llegada estimada e historial de estados.
- Retirar indicadores analíticos, altas, edición, programación, cambios de estado, inspección directa, cierre, asistentes y documentos.
- Dejar como única acción del detalle «Generar URL» para la etapa vigente. El sistema determina si corresponde al proveedor, al transportista o al recepcionista, sin selector de destinatario. Permitir copiar o abrir la URL generada.
- Diferenciar la bandeja sin pedidos de una búsqueda sin resultados.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
Módulos afectados:
- `pedidos`: seguimiento de órdenes y retiros con emisión manual de la URL de la etapa.

## Impact
La pantalla no opera sobre el estado del pedido. Generar la URL solo emite y audita el enlace temporal; no dispara correos ni avisos. Se conservan los flujos externos, los permisos, las notificaciones automáticas, los documentos y los datos de la demo.
