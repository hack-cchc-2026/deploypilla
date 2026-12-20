# Diseño: Módulo de órdenes de compra en PDF

**Módulo:** `ordenes-compra`

## Contexto
Las OC ya existen en `prc.OrdenesCompra` con los campos del estándar mínimo CChC-Gemines 2026 cap. 19 (`VentanaDesde/Hasta`, `ResponsableRecepcion`, `PlazoPagoDias`), sus líneas en `prc.OrdenesCompraDetalle`, el proveedor en `prc.Contactos`, la obra en `prc.Obras` y el emisor en `sis.Usuarios`/`sis.UsuariosPerfiles`. La visibilidad por fila ya está resuelta en `PedidosService` (`contexto()` + `visible($ctx, $p)`). Stack sin Composer/npm: no hay librería PDF disponible y el usuario optó por la vista imprimible del navegador.

## Decisiones
- **Documento como vista independiente renderizada en el servidor**: `GET /ordenes-compra/documento?id=<id>` → `Response::view('ordenes-compra.documento', $datos)` (mismo patrón que `enlace.php` y `orquestador.php`) — porque una página dedicada controla el papel completo (`@page`, `@media print`) y fija `<title>` = número de OC, que es el nombre que sugiere el navegador al guardar como PDF. Alternativas descartadas: panel dentro de la SPA ocultando el shell con CSS (frágil: el sidebar y toasts quedan en el DOM de impresión) y PDF generado en servidor (sin Composer; escribir PDF a mano o vendorizar FPDF quedó descartado por el usuario).
- **Datos resueltos en el controlador, no por fetch JS**: el controlador carga cabecera, líneas, proveedor, obra y emisor, y la vista los imprime escapados con `htmlspecialchars` — evita un segundo endpoint, un spinner y superficie XSS.
- **Visibilidad por fila reutilizada**: el controlador pide a `PedidosService` el contexto del usuario y valida `visible($ctx, $orden)` antes de renderizar (403 si no la ve, 404 si no existe o está inactiva). La ruta hereda el permiso GET del módulo por prefijo (`/ordenes-compra/documento` ⊂ `/ordenes-compra`), como hacen las subrutas de `/api/pedidos`.
- **Sin tablas nuevas**: el documento es una proyección de datos existentes; la migración solo registra el módulo y el permiso GET asignado a los mismos roles que tienen GET en `/pedidos` (admin; operador y auditor; Comprador; Aprobador, Proveedor, Repartidor y Recepcionista).
- **Emisor = usuario emisor**: no hay entidad empresa; el documento muestra `Nombres + Apellidos` del emisor (`sis.UsuariosPerfiles`) y el encabezado lleva la marca de la app. Si más adelante se agrega la ficha de la empresa emisora, el layout la recibe sin cambiar el contrato.
- **Unidad de medida**: `OrdenesCompraDetalle` no guarda unidad; el documento muestra `CantidadSolicitada` + `SKU` + `Descripcion` (la descripción ya suele incluir material y formato). Limitación registrada, no bloquea el estándar mínimo.
- **Retiros**: el listado filtra `Tipo = 'COMPRA'` (o NULL en BD sin la migración 021 aplicada). El documento admite cualquier `IdOrdenCompra`; si es `RETIRO` muestra su número (`...-R1`) y referencia la OC padre.

## Modelo de datos
Sin tablas nuevas. Lectura: `prc.OrdenesCompra` JOIN `prc.OrdenesCompraDetalle` (activas), `prc.Obras`, `prc.Contactos`, `sis.Usuarios` + `sis.UsuariosPerfiles` (emisor). Migración `025_ordenes_compra.sql`: entrada en `sis.ModulosRutas` (`/ordenes-compra`, endpoint `/api/ordenes-compra`, icono, orden) y permiso GET en `sis.PermisosAcciones` con `sis.RolesPermisos` para los roles indicados.

## API
| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| GET | `/api/ordenes-compra` | GET de `/ordenes-compra` | Lista OC visibles (número, obra, proveedor, estado, ventana) |
| GET | `/ordenes-compra/documento?id=<id>` | GET por prefijo | Página imprimible de la OC |

## UI
- `/ordenes-compra` (SPA, `modules/ordenes-compra.js`): tabla de OC con buscador y botón "Documento" que abre `/ordenes-compra/documento?id=<id>` en pestaña nueva.
- `app/Views/ordenes-compra/documento.php`: hoja con secciones ORDEN DE COMPRA (número, fecha, estado) → emisor → proveedor → obra de destino → entrega (ventana + responsable) → productos → condiciones (plazo de pago, observaciones) → firma del comprador. Botón fijo "Imprimir / Guardar como PDF" (`window.print()`) oculto en `@media print`.

## Riesgos
- El PDF final depende del motor del navegador (márgenes, fuentes) → CSS de impresión austero (una columna, tablas con bordes, `@page size: letter`) y prueba en Chrome/Edge.
- Cambios futuros en `PedidosService::visible` afectan al documento → se usa el mismo método, no una copia de la regla.
