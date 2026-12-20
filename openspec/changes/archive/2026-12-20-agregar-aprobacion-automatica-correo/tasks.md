# Tareas: Aprobación automática de las OC ingresadas por correo

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## pedidos
- [x] pedidos.1 Migración `031_aprobacion_automatica_correo.sql`: fila idempotente `PENDIENTE_APROBACION → APROBADA` rol `SISTEMA` en `prc.PedidosTransiciones`
- [x] pedidos.2 `PedidosService`: match arm `SISTEMA` en `puedeActuarComo` + `contextoSistema()` (ctx interno con actor `SISTEMA`, `alcance.todos`, `idUsuario` null)

## correo-ai
- [x] correo-ai.1 `bridge.php`: tras `crear` + `PENDIENTE_APROBACION`, `transicionar(contextoSistema, APROBADA, canal CORREO)` con observación "Aprobación automática por ingreso por correo"; el acuse ya refleja `APROBADA`

## mensajeria
- [x] mensajeria.1 `OrquestadorService` (ingreso de OC por correo IMAP, ~línea 1415): tras `PENDIENTE_APROBACION`, auto-aprobar igual con `contextoSistema()` y canal `CORREO`

## Cierre
- [x] Aplicar los deltas a `openspec/specs/{pedidos,correo-ai,mensajeria}/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-aprobacion-automatica-correo/`
- [x] Verificación en Docker: correo del emisor → OC creada `APROBADA` de una vez + acuse; el proveedor informa `EN_REVISION_ORIGEN` sin esperar aprobación; la UI sigue sin mostrar acción de aprobar al emisor
