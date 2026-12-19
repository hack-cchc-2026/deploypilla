# Tareas: Orden de compra asociada a cada enlace

## orquestador
- [x] orquestador.18 BD: migración `012_orquestador_orden.sql` (secuencia `prc.SeqNumeroOC`, `NumeroOC` e `IdOrdenCompra` en el enlace); la numeración de órdenes usa la secuencia y salta números ya usados
- [x] orquestador.19 Backend: al emitir se reserva un número nuevo o se asocia una orden existente (borrador/devuelta); la orden nace con el número reservado; una orden por enlace; "modifica / reenvía" sin decir el número se refieren a la del enlace; `GET /api/orquestador/ordenes`
- [x] orquestador.20 Frontend: selector de orden al generar, columna "Orden de compra" con su estado en vivo en la lista y encabezado con número y estado en la conversación
- [x] orquestador.21 Verificación: 29 comprobaciones de API (números únicos y reservados, un pedido de la web no toma el reservado, la conversación ingresa la orden con ese número, una orden por enlace, modificar sin número, reenviar, enlace sobre orden existente cargada, órdenes no editables, ajenas o inexistentes) y pantalla en navegador sin errores de JS

## Cierre
- [x] Delta aplicado a `openspec/specs/orquestador/spec.md`
