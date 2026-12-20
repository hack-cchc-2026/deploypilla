# Design
## Context
`ordenes-compra` usa el enlace general de `pedidos`, que devuelve el detalle y habilita conversación.

## Goals / Non-Goals
Restringir solo los nuevos QR de retiro. Conservar los enlaces generales y Telegram.

## Decisions
- `pedidos`: incluir `ventanaDesde` y `ventanaHasta` del retiro con zona horaria en la respuesta mínima. Mostrar ambas fechas y horas sin edición antes de la ETA. Al cambiar la ETA, actualizar el aviso textual y su color. El servidor compara con la ventana almacenada, con límites inclusivos, y exige motivo para anticipos y atrasos.
- `pedidos`: persistir el propósito del token en `prc.PedidosEnlaces` con valor general por defecto. Validarlo en el servidor, no mediante un parámetro visual. Separar la respuesta mínima del detalle y excluir el QR de los servicios generales.
- `pedidos`: validar vigencia, asignación y estado bajo bloqueo al confirmar. Delegar en `PedidosService` con destino fijo `EN_RUTA`, canal `ENLACE` y auditoría. No mutar al escanear.
- `ordenes-compra`: emitir con propósito exclusivo y conservar la generación local del QR.

## Risks / Trade-offs
Los QR anteriores son indistinguibles de enlaces generales. Regenerar el de prueba; los viejos conservan su alcance hasta vencer o revocarse.
