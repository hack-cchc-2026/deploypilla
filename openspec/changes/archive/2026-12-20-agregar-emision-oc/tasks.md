# Tareas: Emitir orden de compra desde Órdenes de compra

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## ordenes-compra
- [x] ordenes-compra.1 BD: migración `026_ordenes_compra_emitir.sql` idempotente — permiso POST del módulo en `sis.PermisosAcciones` asignado a admin y Comprador
- [x] ordenes-compra.2 Backend: `OrdenesCompraController::catalogos` (`GET /api/ordenes-compra/catalogos` → `PedidosService::catalogos`) y `store` (`POST /api/ordenes-compra` → `PedidosService::crear`); rutas en `Router`
- [x] ordenes-compra.3 Frontend: modal "Nueva orden de compra" en `ordenes-compra.js` (obra+alta puntual, proveedor, ventana, responsable, plazo, observaciones, editor de líneas, errores 422) con las ayudas de horarios y condición de pago; abrir el documento tras crear
- [x] ordenes-compra.4 Verificación: emitir con datos válidos crea en BORRADOR, 422 por campo inválido, 403 sin rol emisor, documento de la OC nueva se abre

## Cierre
- [x] Aplicar deltas a `openspec/specs/ordenes-compra/spec.md`
- [x] Actualizar `openspec/modules.md` (sin cambios de índice: el módulo ya figura Implementado)
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-emision-oc/`
