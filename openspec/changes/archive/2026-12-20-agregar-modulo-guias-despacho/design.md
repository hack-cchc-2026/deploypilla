# Diseño: Módulo de guías de despacho recibidas

**Módulo:** `guias-despacho`

## Contexto
El flujo de correo (`agent/main.py` + `bridge.php`) ya clasifica adjuntos PDF: cada guía de despacho detectada se registra en `prc.DocumentosCorreo` con `Tipo='GUIA'`, `Folio` (número de guía) y `Huella` (SHA-256 del PDF), asociada a `IdOrdenCompra` (puede ser una fila `COMPRA` o `RETIRO`). El mensaje completo queda en `prc.CorreosAI.Datos` (JSON), donde `$.attachments[]` trae `{hash, text}` — el texto extraído del PDF, enlazable a la guía por `hash = Huella`. No existe binario del archivo: solo huella y texto. La visibilidad por fila de la OC ya está resuelta en `PedidosService::visible`.

## Decisiones
- **Revisión sobre documento normalizado, no sobre el PDF**: como el sistema no guarda el archivo, el "formato de guía de despacho" es una vista estándar renderizada en servidor con los datos registrados (folio, OC/retiro, proveedor, obra, correo de origen, texto extraído, huella). Sirve para revisar en pantalla y para imprimir una copia de verificación en terreno. Descartado: almacenar el PDF (cambia el pipeline del agente y la BD; fuera de alcance).
- **Documento como vista independiente**: `GET /guias-despacho/documento?id=<idDocumentoCorreo>` → `Response::view('guias-despacho.documento', $datos)`, mismo patrón que `ordenes-compra/documento.php` (página dedicada controla `@page`/`@media print` y fija `<title>` = folio, nombre que sugiere el navegador al guardar el PDF).
- **Enlace guía ↔ texto extraído en PHP**: el modelo trae `CorreosAI.Datos` y en PHP se busca en `attachments` el elemento cuyo `hash` coincide con `Huella` (JSON_QUERY por hash dentro del array no es directo en SQL Server; el volumen por correo es mínimo). Si no hay match, el documento indica "sin contenido extraído".
- **Retiros**: si `IdOrdenCompra` apunta a una fila `Tipo='RETIRO'`, el documento muestra el número del retiro (`...-R1`) y referencia la OC padre; el listado muestra ambas columnas (documento y OC). Las guías llegan al hilo de la OC, pero nada impide que se registren sobre el retiro.
- **Visibilidad por fila reutilizada**: el controlador valida `PedidosService::visible($ctx, $ordenAsociada)` (403 si no la ve, 404 si la guía no existe o está inactiva). La ruta hereda el permiso GET del módulo por prefijo.
- **Permisos**: migración registra el módulo y asigna GET a los mismos roles que tienen GET en `/pedidos` (mismo patrón que la migración 025 de `ordenes-compra`).
- **Solo lectura**: no hay estados ni acciones sobre la guía (la revisión del correo sigue en `correo-ai`); `Audit::log('GUIA_DOCUMENTO_ABIERTO', ...)` al abrir el documento.

## Modelo de datos
Sin tablas nuevas. Lectura: `prc.DocumentosCorreo` (Tipo='GUIA', Activo=1) JOIN `prc.OrdenesCompra` (+ OC padre si es retiro) JOIN `prc.CorreosAI` (remitente, asunto, fecha, `Datos` para el texto) JOIN `prc.Obras` JOIN `prc.Contactos`. Migración `028_guias_despacho.sql`: `sis.ModulosRutas` (`/guias-despacho`, endpoint `/api/guias-despacho`), permiso GET y `sis.RolesPermisos` por copia de los roles con GET en `/pedidos`.

## API
| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| GET | `/api/guias-despacho` | GET de `/guias-despacho` | Lista guías visibles (folio, OC/retiro, proveedor, obra, remitente, fecha) |
| GET | `/guias-despacho/documento?id=<id>` | GET por prefijo | Página imprimible de la guía en formato estándar |

## UI
- `/guias-despacho` (SPA, `modules/guias-despacho.js`): tabla con buscador (folio, número de documento, proveedor, obra, remitente, fecha) y botón "Documento" que abre la vista en pestaña nueva.
- `app/Views/guias-despacho/documento.php`: GUÍA DE DESPACHO — folio → origen (proveedor + remitente/asunto/fecha del correo) → destino (obra + dirección) → documento asociado (OC o retiro + estado) → contenido extraído (texto del PDF) → verificación (huella SHA-256 + nota de integridad) → líneas de recepción (recibí conforme / nombre / fecha). Botón "Imprimir / Guardar como PDF" oculto en `@media print`.

## Riesgos
- **Datos semilla vacíos**: hoy no hay guías registradas (el pipeline de correo no ha procesado ninguna) → verificación con un fixture (inserción directa en `DocumentosCorreo`/`CorreosAI`) y prueba del documento.
- **Texto extraído variable**: el parseo del PDF depende del agente → el formato no asume estructura de ítems; muestra el texto tal cual en bloque preformateado (cuando existe) más los campos registrados.
- **Guías sobre retiros vs OC**: `IdOrdenCompra` puede ser retiro u OC → el modelo resuelve ambos casos con el mismo JOIN + join al padre.
