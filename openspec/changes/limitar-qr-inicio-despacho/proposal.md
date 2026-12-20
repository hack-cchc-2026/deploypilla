# Proposal

## Why
El QR abre el pedido completo y el chat. El transportista solo necesita identificar el retiro y registrar la salida.

## What Changes
- Mostrar número de retiro, destino, ventana de entrega comprometida de solo lectura, fecha y hora estimada de llegada, comentario e «Iniciar despacho».
- Indicar si la llegada será anticipada, dentro de la ventana o atrasada. Exigir motivo solo fuera de la ventana.
- Autorizar exclusivamente el inicio, sin modificar los enlaces de Telegram.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
Módulos afectados:
- `ordenes-compra`: emitir el QR restringido en el documento del retiro.
- `pedidos`: aceptar solo el inicio de despacho desde ese QR.

## Impact
Cambian la emisión, la validación del enlace y la página móvil. Se debe regenerar el QR de prueba.
