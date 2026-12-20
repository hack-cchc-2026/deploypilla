# Propuesta: Aprobación automática de las OC ingresadas por correo

## Módulos afectados
- `pedidos` — existente
- `correo-ai` — existente
- `mensajeria` — existente

## Por qué
En el flujo por correo el emisor/comprador **envía** la orden de compra al proveedor (con el buzón del sistema en copia): el correo verificado ya es la autorización. Exigir además el paso `PENDIENTE_APROBACION` → `APROBADA` por un aprobador humano bloquea la cadena: el proveedor no puede informar estados hasta que alguien apruebe a mano. El flujo deseado: OC por correo → directamente disponible para el proveedor.

## Qué cambia
- `pedidos`: nueva transición `PENDIENTE_APROBACION → APROBADA` con rol `SISTEMA` ("Aprobación automática al ingresar por correo"), ejecutable solo por el contexto interno de sistema (`PedidosService::contextoSistema()`); la interfaz web sigue exigiendo un aprobador (BR-07 intacta para OCs creadas por UI).
- `correo-ai` (`bridge.php`): tras `crear` + `PENDIENTE_APROBACION`, la OC se aprueba sola con canal `CORREO` — el evento registra `SISTEMA`/`CORREO` y `IdAprobador` queda NULL.
- `mensajeria` (`OrquestadorService`, ingreso de OC por correo IMAP): misma auto-aprobación tras el paso a `PENDIENTE_APROBACION`.

## Impacto
- BD: migración `031_aprobacion_automatica_correo.sql` — una fila en `prc.PedidosTransiciones` (idempotente).
- Backend: `PedidosService` (match arm `SISTEMA` en `puedeActuarComo` + `contextoSistema()`), `agent/bridge.php`, `OrquestadorService`.
- Frontend: sin cambios — en el detalle el evento figura como "Aprobación automática" actor SISTEMA.
- Seguridad/RBAC: solo el canal `CORREO` del pipeline auto-aprueba; la UI/API siguen pidiendo `APROBADOR`. El remitente sigue exigiendo `trusted` + `OC_BUYERS` + actor `EMISOR`.

## Fuera de alcance
- OCs creadas por UI/orquestador-enlace siguen pasando por aprobación humana.
- Rechazo/devolución por correo (sigue en revisión humana).
