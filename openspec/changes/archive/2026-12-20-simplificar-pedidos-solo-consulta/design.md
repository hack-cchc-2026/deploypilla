# Design

## Context
`pedidos` combina listado, indicadores, detalle y formularios en `pedidos.js`. Los servicios también atienden a otros módulos y al transportista por enlace.

## Goals / Non-Goals
Simplificar la pantalla y sus solicitudes. No retirar capacidades del servidor ni alterar roles o automatizaciones.

## Decisions
- `pedidos`: conservar los filtros y resúmenes operativos, no las comparativas. Al consultar o refrescar no emitir enlaces ni inicializar catálogos de alta, asistentes o formularios ocultos.
- `pedidos`: resolver en el servidor la opción disponible y su etiqueta. Al pulsar «Generar URL», releer la OC o retiro y validar visibilidad, permiso de emisión, etapa y destinatario. Si cambió la etapa, pedir actualizar sin emitir otra URL. El cliente no elige identidad ni propósito.
- `pedidos`: para `APROBADA`, `EN_REVISION_ORIGEN`, `REVISION_CON_DIFERENCIAS`, `EN_PREPARACION`, `EMPACADO` y `LISTO_PARA_RETIRO`, usar el enlace restringido del proveedor, incluso sin cuenta de portal. Para `ENTREGADO_A_TRANSPORTISTA`, usar solo `INICIO_DESPACHO` como el QR, con chofer registrado o por nombre.
- `pedidos`: para `EN_RUTA`, `ENTREGADO_EN_DESTINO`, `EN_INSPECCION_RECEPCION` y `RECEPCION_CONFORME`, limitar el enlace al recepcionista activo asignado a la obra y revalidarlo al usarlo. Separar la emisión manual del evento único de correo para que funcione con o sin aviso anterior. En cualquier otro estado, incluida la recepción parcial, no ofrecer emisión.
- `pedidos`: mostrar «Copiar URL» y «Abrir URL» solo tras una emisión explícita. No reutilizar el resultado al cambiar de pedido o etapa. Conservar vigencia, revocación y auditoría sin registrar la credencial en claro.
- `pedidos`: conservar la navegación OC/retiro y filtrar la presentación de eventos por cambio efectivo de estado sin modificar el registro inmutable. Mantener escape de texto y visibilidad por fila.
- `pedidos`: comprobar si hay filtros activos antes de mostrar el mensaje de bandeja vacía. No sembrar datos al abrir la vista.

## Risks / Trade-offs
Poder consultar no habilita a emitir enlaces para terceros. Sin permiso o responsable válido, dejar solo seguimiento, sin recurrir al enlace general ni a otros destinatarios. Mantener las rutas compartidas y sus permisos. No cambiar órdenes ni historial de la demo.
