# Tareas: Módulo de guías de despacho recibidas

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## guias-despacho
- [x] guias-despacho.1 BD: migración `028_guias_despacho.sql` idempotente — módulo `/guias-despacho` en `sis.ModulosRutas` (endpoint `/api/guias-despacho`) + permiso GET en `sis.PermisosAcciones` asignado a los mismos roles que tienen GET en `/pedidos`
- [x] guias-despacho.2 Backend: `GuiasDespachoModel` (listado de guías `Tipo='GUIA'` con OC/retiro padre, proveedor, obra, correo; detalle con `CorreosAI.Datos`) y `GuiasDespachoController` (`index` → lista, `documento` → vista), validando `PedidosService::visible` sobre la OC asociada (403/404); rutas `GET /api/guias-despacho` y `GET /guias-despacho/documento` en `Router`
- [x] guias-despacho.3 Frontend: `public/assets/js/modules/guias-despacho.js` (tabla con buscador + botón "Documento" en pestaña nueva) y registro en `router.js`
- [x] guias-despacho.4 Vista `app/Views/guias-despacho/documento.php`: formato estándar de guía (folio, proveedor, obra, OC/retiro asociado, correo de origen, contenido extraído por `hash = Huella`, huella SHA-256, líneas de recepción), CSS de impresión (`@page`/`@media print`), `<title>` = folio, botón `window.print()`
- [x] guias-despacho.5 Auditoría: `Audit::log('GUIA_DOCUMENTO_ABIERTO', 'DocumentoCorreo', id, ...)` al abrir el documento
- [x] guias-despacho.6 Verificación en Docker: fixture de guía + correo con attachment `{hash,text}`; listado, documento con todos los campos, 403 guía de OC no visible, 404 inexistente, 401 sin sesión, menú visible solo con permiso

## Cierre
- [x] Aplicar deltas a `openspec/specs/guias-despacho/spec.md` (archivo nuevo)
- [x] Actualizar `openspec/modules.md` (`guias-despacho` → Implementado)
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-modulo-guias-despacho/`
