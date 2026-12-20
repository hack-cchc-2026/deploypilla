# Proposal

## Why
El proveedor necesita confirmar la preparación desde el correo y entregar el inicio del despacho al transportista. Hoy un contacto sin cuenta de portal no recibe enlace y el QR de inicio requiere un retiro y un repartidor registrado.

## What Changes
- Enviar al correo del proveedor un botón «Gestionar pedido» al validarse una OC simple o programarse cada retiro, incluso sin cuenta de portal.
- Mostrar el avance en una página móvil con una acción para confirmar la etapa actual y un comentario opcional. Conservar cantidades y validaciones de stock.
- Finalizar en «Entregado al transportista» con nombre o repartidor registrado y guía opcional. Mostrar el QR exclusivo de inicio al transportista, sin habilitar acciones de ruta al proveedor desde ese enlace.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
Módulos afectados:
- `mensajeria`: aviso HTML con botón y alternativa de texto mediante la cola existente.
- `pedidos`: acceso temporal por contacto, avance de etapas y entrega de QR para OC simple o retiro, con o sin cuenta del chofer.

## Impact
Cambian emisión y resolución de enlaces, trazabilidad de actores externos, página móvil y correo. Se conservan los canales generales, el documento imprimible, Telegram, la ventana de entrega y la redirección tras recepción. No se reenvían avisos históricos automáticamente.
