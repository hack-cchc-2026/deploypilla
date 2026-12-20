# Diseño: Emitir orden de compra desde Órdenes de compra

**Módulo:** `ordenes-compra`

## Contexto
La emisión ya existe y está probada: `POST /api/pedidos` → `PedidosService::crear($ctx, $body)` valida el estándar mínimo (incluye choque de ventanas con el calendario de la obra), crea la OC en `BORRADOR` con su evento inicial y audita `PEDIDO_CREADA`. El formulario equivalente vive en `pedidos.js` (`abrirFormularioOc`). El módulo `ordenes-compra` solo tiene permiso GET.

## Decisiones
- **Delegar, no duplicar**: `POST /api/ordenes-compra` → `OrdenesCompraController::store` → `PedidosService::crear($ctx, $body)` — la regla de negocio (actor EMISOR desde la sesión, validación 422 por campo, número único, evento inicial, auditoría) es la misma y no se copia. Alternativa descartada: un servicio propio (divergiría de pedidos).
- **Catálogos propios del módulo**: `GET /api/ordenes-compra/catalogos` → `PedidosService::catalogos($ctx)` (obras con horarios, proveedores con condición de pago, `permisos.crear`) — así el módulo no depende del permiso de `/api/pedidos/catalogos` y hereda el GET del módulo por prefijo.
- **Permiso POST solo a emisores**: la migración asigna POST a admin y Comprador (los que cumplen el actor EMISOR); aunque otro rol recibiera el permiso, `crear` respondería 403 igual.
- **Formulario recortado del de pedidos**: mismo payload (`idObra`, `idProveedor`, `ventanaDesde/Hasta`, `responsableRecepcion`, `plazoPagoDias`, `observaciones`, `items[{sku, descripcion, cantidad}]`, `numeroOC` opcional) y las ayudas que ya aportan valor (hint de horarios de la obra, responsable habitual, condición de pago del proveedor, alta de obra puntual). Se omite el calendario de recepciones (`/api/obras/calendario` es de otro módulo) y el alta de proveedor por voz.
- **Tras crear**: se cierra el modal, se refresca el listado y se abre `/ordenes-compra/documento?id=<id>` en pestaña nueva (cierra el circuito emitir → imprimir).

## Modelo de datos
Sin tablas nuevas. Migración `026_ordenes_compra_emitir.sql`: `sis.PermisosAcciones` POST del módulo + `sis.RolesPermisos` para admin y Comprador (idempotente).

## API
| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| GET | `/api/ordenes-compra/catalogos` | GET por prefijo | Obras, proveedores y `permisos.crear` para el formulario |
| POST | `/api/ordenes-compra` | POST del módulo | Emitir OC (delega en `PedidosService::crear`; 403 si no es EMISOR, 422 por campo) |

## UI
- `/ordenes-compra`: botón "Nueva orden de compra" visible solo si `permisos.crear` y permiso POST del módulo. Modal con los campos del estándar + editor de líneas + caja de errores 422.
- Tras crear: toast con el número, listado refrescado y documento abierto en pestaña nueva.

## Riesgos
- Formulario duplicado respecto a `pedidos.js` puede divergir → se copia solo lo esencial y el contrato es el mismo endpoint de dominio (`PedidosService::crear`); la validación real sigue siendo del servidor.
- Proveedor sin usuario vinculado no recibe el documento automáticamente → fuera de alcance (el usuario lo imprime/descarga y lo envía).
