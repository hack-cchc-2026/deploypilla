# Proposal

## Why
Tras la recepción, el QR impreso sigue apuntando al formulario de salida. El transportista debe dejar de ver la dirección privada y encontrar una presentación de ObraSync.

## What Changes
- Al registrar `ENTREGADO_EN_DESTINO`, cerrar el acceso de todos los QR de inicio de ese retiro. Redirigir nuevos escaneos y pestañas abiertas a `/obrasync`.
- Presentar ObraSync sin datos del despacho, sin token y sin requerir sesión.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
Módulos afectados:
- `pedidos`: destino público del QR tras la recepción. No cambia Telegram ni el flujo de inspección.

## Impact
Enlaces de inicio, vista móvil y nueva página pública del módulo. Se conserva la auditoría y el QR físico sigue siendo utilizable para abrir la promoción.
