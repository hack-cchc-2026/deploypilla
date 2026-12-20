# Tareas: Columna de fecha de registro en pedidos

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## pedidos
- [x] pedidos.1 Backend: `PedidosService::resumenPedido` expone `registro` (ISO) desde `FechaCreacion`
- [x] pedidos.2 Frontend: `pedidos.js` — columna "Registro" en la tabla del listado (formato local `DD-MM-YYYY HH:mm`, colspan 9)

## Cierre
- [x] Aplicar el delta a `openspec/specs/pedidos/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-columna-registro-pedidos/`
- [x] Verificación en Docker: `/api/pedidos` devuelve `registro`; la tabla muestra la fecha de creación
