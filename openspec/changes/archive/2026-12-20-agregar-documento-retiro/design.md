# Diseño: Documento imprimible de la orden de retiro

**Módulos:** `ordenes-compra` (documento), `pedidos` (acceso)

## Contexto
Un retiro es una fila de `prc.OrdenesCompra` con `Tipo='RETIRO'` e `IdOrdenCompraPadre` → OC; numeración `<OC>-R<n>`; sus líneas viven en `prc.OrdenesCompraDetalle` (misma tabla que la OC, cantidades propias del retiro); `Transportista` (texto, migración 023) e `IdRepartidor` (usuario) identifican quién retira. `OrdenesCompraController::documento` ya acepta cualquier `IdOrdenCompra` y valida visibilidad con `PedidosService::visible` — hoy un retiro se renderiza con el formato de OC, que no corresponde.

## Decisiones
- **Misma ruta, vista según tipo**: `GET /ordenes-compra/documento?id=` elige `ordenes-compra.retiro` cuando `Tipo='RETIRO'` y `ordenes-compra.documento` en caso contrario — una sola puerta de acceso, sin duplicar control de acceso ni auditoría. Descartado: endpoint propio (`/ordenes-compra/retiro`) que repetiría la validación.
- **Vista separada, mismo CSS base**: `app/Views/ordenes-compra/retiro.php` con layout propio (el formato de retiro no tiene condiciones de pago ni firma de comprador; sí tiene transportista y tres firmas: entrega bodega / retira / recibe). Se copia el bloque `<style>` del documento de OC — es pequeño y mantenerlos independientes evita acoplarlos.
- **Datos**: `OrdenesCompraModel::documento` agrega `oc.Transportista` y el nombre del repartidor (`sis.Usuarios` + `sis.UsuariosPerfiles` por `IdRepartidor`, LEFT JOIN — puede ser NULL). Las líneas ya salen de `PedidosModel::items($id)` con las cantidades del retiro.
- **Acceso**: botón "Documento" en la tabla de retiros de `pedidos.js::htmlRetiros` → `window.open('/ordenes-compra/documento?id=<idRetiro>')`. El listado de `ordenes-compra` sigue mostrando solo `COMPRA` (los retiros se acceden desde su OC).
- **`<title>`** = número del retiro → el navegador sugiere `OC-2026-00035-R1 · Orden de retiro.pdf` al guardar.

## Modelo de datos
Sin cambios. Lectura adicional: `oc.Transportista`, `sis.Usuarios`/`sis.UsuariosPerfiles` por `IdRepartidor` (LEFT JOIN). El resto ya lo trae `OrdenesCompraModel::documento` (incluye `NumeroPadre`).

## API
Sin rutas nuevas: `GET /ordenes-compra/documento?id=<id>` responde el formato según `Tipo` de la fila.

## UI
- `app/Views/ordenes-compra/retiro.php`: ORDEN DE RETIRO — número y estado → retiro de (OC padre) → origen (proveedor/bodega: organización, contacto, RUT, dirección) → destino (obra + dirección + quien recibe) → ventana de retiro → transporte (repartidor asignado o transportista informado, o línea en blanco) → productos (cantidades del retiro) → observaciones → tres firmas.
- `pedidos.js`: en `htmlRetiros` cada fila gana botón "Documento" (`window.open`, pestaña nueva).

## Riesgos
- Retiros sin transportista/repartidor: el documento deja la línea en blanco (el transportista se informa al entregar la carga, transición `ENTREGADO_A_TRANSPORTISTA`).
- El formato comparte la validación de visibilidad del documento de OC: cualquier cambio ahí aplica a ambos (deseable).
