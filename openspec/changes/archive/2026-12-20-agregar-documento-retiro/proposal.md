# Propuesta: Documento imprimible de la orden de retiro

## Módulos afectados
<!-- OBLIGATORIO. Slugs de openspec/modules.md. Si es módulo nuevo, indicarlo y agregarlo a modules.md -->
- `ordenes-compra` — existente (el documento vive ahí)
- `pedidos` — existente (acceso desde la tabla de retiros del detalle)

## Por qué
Las órdenes de retiro (`prc.OrdenesCompra` con `Tipo='RETIRO'`, numeración `<OC>-R<n>`) son la entrega concreta que sale de bodega: tienen su propia ventana, sus cantidades y su transportista. El documento de `ordenes-compra` admite retiros pero los renderiza con el formato de **orden de compra** (condiciones de pago, firma del comprador), que no es el papel que acompaña al retiro: falta quién retira, la bodega/origen, y la referencia a la OC padre como documento de respaldo.

## Qué cambia
- `ordenes-compra`: `GET /ordenes-compra/documento?id=<id>` renderiza un **formato de orden de retiro** cuando la fila es `Tipo='RETIRO'`: número del retiro y su OC padre, bodega/proveedor de origen, obra de destino, ventana de retiro, transportista/repartidor, productos con las cantidades de ese retiro, estado y líneas de firma (entrega bodega / retira transportista / recibe en obra).
- `pedidos`: la tabla de retiros del detalle de una OC gana la acción "Documento" que abre el formato en pestaña nueva.

## Capabilities

### New Capabilities
<!-- Ninguna: ambas capacidades existen (documento de OC; tabla de retiros). -->

### Modified Capabilities
- `ordenes-compra`: el documento imprimible distingue el formato de retiro del formato de OC.
- `pedidos`: la tabla de retiros ofrece abrir el documento imprimible del retiro.

## Impacto
- BD: sin cambios (lee `prc.OrdenesCompra` + `Transportista`, `prc.OrdenesCompraDetalle`, `prc.Obras`, `prc.Contactos`, `sis.Usuarios` para el repartidor).
- Backend: `OrdenesCompraModel::documento` agrega `Transportista` y el nombre del repartidor; `OrdenesCompraController::documento` elige la vista según `Tipo`.
- Frontend: vista nueva `app/Views/ordenes-compra/retiro.php` (mismo CSS base que `documento.php`); botón "Documento" en `pedidos.js` (`htmlRetiros`).
- Seguridad/RBAC: sin cambios — misma ruta, mismo control de visibilidad por fila (403/404) y misma auditoría (`OC_DOCUMENTO_ABIERTO`).

## Fuera de alcance
- Guía de despacho del proveedor (es otro documento: el módulo `guias-despacho` revisa las recibidas por correo).
- Numeración propia de retiros ni cambios al flujo de retiros (sigue en `pedidos`).
- Envío del documento por correo.
