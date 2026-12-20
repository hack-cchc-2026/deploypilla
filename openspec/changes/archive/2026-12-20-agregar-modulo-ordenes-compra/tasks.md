# Tareas: Módulo de órdenes de compra en PDF

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## ordenes-compra
- [x] ordenes-compra.1 BD: migración `025_ordenes_compra.sql` idempotente — `/ordenes-compra` en `sis.ModulosRutas` (endpoint `/api/ordenes-compra`), permiso GET en `sis.PermisosAcciones` y `sis.RolesPermisos` para los roles con GET en `/pedidos`
- [x] ordenes-compra.2 Backend: `OrdenesCompraModel` (listar OC visibles y cargar documento con líneas, proveedor, obra y emisor), `OrdenesCompraController` y rutas `GET /api/ordenes-compra` + `GET /ordenes-compra/documento` en `Router`
- [x] ordenes-compra.3 Backend: verificar visibilidad por fila con `PedidosService::visible` antes de renderizar el documento (403 si no la ve, 404 si no existe)
- [x] ordenes-compra.4 Frontend: `public/assets/js/modules/ordenes-compra.js` (tabla + acción "Documento") y registro en `router.js` (`modules` y `scriptMap`)
- [x] ordenes-compra.5 Frontend: vista `app/Views/ordenes-compra/documento.php` con layout del estándar CChC-Gemines (número, emisor, proveedor, obra, ventana, responsable, productos, plazo de pago, observaciones, firma), CSS `@media print`/`@page` y botón "Imprimir / Guardar como PDF"; escapar todo texto dinámico
- [x] ordenes-compra.6 Auditoría: `Audit::log` al abrir el documento de una OC
- [x] ordenes-compra.7 Verificación: listado respeta visibilidad por rol, documento completo con todos los campos, 403 con OC ajena, 404 con id inexistente, impresión/guardado PDF sin chrome de la app

## Cierre
- [x] Aplicar deltas a `openspec/specs/ordenes-compra/spec.md`
- [x] Actualizar `openspec/modules.md`
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-modulo-ordenes-compra/`
