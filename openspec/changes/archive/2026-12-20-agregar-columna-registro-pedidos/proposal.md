# Propuesta: Columna de fecha de registro en el listado de pedidos

## Módulos afectados
<!-- OBLIGATORIO. Slugs de openspec/modules.md. Si es módulo nuevo, indicarlo y agregarlo a modules.md -->
- `pedidos` — existente

## Por qué
Para control interno se necesita ver cuándo se registró cada orden en el sistema (`prc.OrdenesCompra.FechaCreacion`). Hoy la tabla del módulo muestra la ventana de entrega y la hora estimada, pero no la fecha de ingreso del dato, que es la referencia para medir tiempos de ciclo (registro → aprobación → entrega) y detectar órdenes ingresadas con atraso.

## Qué cambia
- `pedidos`: la tabla del listado gana la columna **"Registro"** con la fecha (y hora) en que la orden se creó en el sistema — `FechaCreacion` de la fila, no la fecha de la ventana ni la del último evento.

## Capabilities

### New Capabilities
<!-- Ninguna: es un dato más del listado existente. -->

### Modified Capabilities
- `pedidos`: el listado incluye la fecha de registro de cada orden.

## Impacto
- BD: sin cambios (`oc.FechaCreacion` ya se selecciona en `PedidosModel::listar`).
- Backend: `PedidosService::resumenPedido` expone `registro` (ISO) a partir de `FechaCreacion`.
- Frontend: `pedidos.js` — columna "Registro" entre "Orden" y "Obra" (colspan 8→9); formato `DD-MM-YYYY HH:mm` local, mismo helper `fmt` de las otras fechas.
- Seguridad/RBAC: sin cambios — el dato viaja en la misma respuesta ya sujeta a visibilidad por fila.

## Fuera de alcance
- Ordenar/filtrar por fecha de registro (la tabla conserva su orden por riesgo).
- Columna en otras tablas (retiros del detalle, indicadores) — solo el listado principal.
