# Proposal

## Why
La inspección precarga lo solicitado aunque no coincida con lo transportado. La alternativa conversacional complica el recorrido operativo.

## What Changes
- Mostrar únicamente cantidades de despacho informadas y permitir confirmar o corregir la recepción por producto.
- Sin detalle, presentar solo «Recibo conforme» y «Recibo inconforme»; este último registra diferencias, no un rechazo.
- Retirar el chat y la voz de las pantallas y enlaces del flujo logístico, no las notificaciones ni la mensajería independiente.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
Módulos afectados:
- `pedidos`: inspección, formularios de seguimiento y enlaces operativos.

## Impact
Cambian los formularios y las validaciones del servicio. Los comentarios manuales, los enlaces existentes, el QR, los avisos por Telegram y correo y la auditoría se conservan. No se transforman datos históricos.
