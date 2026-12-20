# Design
## Context
`pedidos` ya limita `/o/despacho/{token}` al inicio. El QR de R2 vence antes de su ventana de entrega.

## Goals / Non-Goals
Retirar el acceso operativo, no eliminar eventos ni alterar enlaces generales. No es posible modificar un QR impreso ni borrar el historial de otros dispositivos.

## Decisions
- `pedidos`: comprobar por hash, propósito `INICIO_DESPACHO` y evento de entrega del retiro, no solo por estado actual. Para QR recibidos, incluso históricos, denegar la operación y redirigir el GET a la ruta fija `/obrasync` sin parámetros. La comprobación de destino no concede permisos a tokens vencidos.
- `pedidos`: responder a la página abierta solo con la indicación de redirección, sin detalle. Revisar cada 20 segundos en primer plano y al recuperar visibilidad o conexión. Usar `location.replace`, `no-store` y `no-referrer`. No enviar el token a terceros.
- `pedidos`: servir la página pública con recursos locales sin consultar pedidos. Mantener condiciones de vigencia y revocación en todas las operaciones.

## Risks / Trade-offs
La redirección en una pestaña suspendida depende de que el navegador reanude la ejecución. Una página cerrada solo puede redirigir al volver a abrirla.
