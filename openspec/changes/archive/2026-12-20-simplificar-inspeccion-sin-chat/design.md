# Design

## Context
`pedidos` admite cantidades despachadas nulas. El enlace precarga cantidades solicitadas y ofrece chat incluso en consulta. La matriz exige líneas para cualquier recepción parcial y conforme.

## Goals / Non-Goals
Inspeccionar la carga de la entrega actual con botones y formularios. No eliminar conversaciones guardadas, comentarios manuales, avisos ni funciones independientes de Mensajería. No adelantar la OC de demostración.

## Decisions
- `pedidos`: determinar las líneas informadas en el servidor con `CantidadDespachada IS NOT NULL`, nunca por el contenido del envío del cliente, la guía ni las cantidades solicitadas. Revalidar bajo bloqueo antes de guardar. Con líneas mixtas identificar la información incompleta sin llenar los faltantes.
- `pedidos`: compartir la decisión entre enlace de recepción y formulario operativo, respetando la futura vista de solo consulta. Confirmar conforme con los valores despachados o corregir cantidades y daños. Conservar motivo y evidencia para inconformidades detalladas.
- `pedidos`: sin detalle, aplicar una excepción limitada al recepcionista en inspección. Registrar la decisión global sin escribir cantidades ni daños ficticios. Conservar el tratamiento de diferencias, los saldos de la OC y las restricciones de ingreso a bodega.
- `pedidos`: sustituir la modalidad conversacional por formularios, retirar controles y rutas de chat/voz del enlace de pedido y rechazar marcas de acción conversacional. Mantener autorización por rol, accesos existentes, comentarios y notificaciones de correo y Telegram.

## Risks / Trade-offs
Una entrega puede estar conforme aunque no complete la OC. No usar ese resultado por sí solo para cerrar cantidades pendientes. Evitar que un cliente antiguo pueda invocar acciones de voz o saltar validaciones omitiendo las líneas.
