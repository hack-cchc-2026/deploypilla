# Tareas: Documento imprimible de la orden de retiro

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## ordenes-compra
- [x] ordenes-compra.1 Backend: `OrdenesCompraModel::documento` agrega `Transportista` y nombre del repartidor (`sis.Usuarios`+`UsuariosPerfiles` por `IdRepartidor`, LEFT JOIN); `OrdenesCompraController::documento` elige la vista `retiro` cuando `Tipo='RETIRO'`
- [x] ordenes-compra.2 Vista `app/Views/ordenes-compra/retiro.php`: formato de orden de retiro (número `<OC>-R<n>`, OC padre, origen, destino, ventana, transporte, productos del retiro, estado, tres firmas), CSS de impresión, `<title>` = número del retiro, botón `window.print()`

## pedidos
- [x] pedidos.1 `pedidos.js::htmlRetiros`: botón "Documento" por retiro que abre `/ordenes-compra/documento?id=<idRetiro>` en pestaña nueva

## Cierre
- [x] Aplicar deltas a `openspec/specs/ordenes-compra/spec.md` y `openspec/specs/pedidos/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-documento-retiro/`
- [x] Verificación en Docker: retiro existente renderiza el formato con sus cantidades y OC padre; 403/404/401 igual que el documento de OC
