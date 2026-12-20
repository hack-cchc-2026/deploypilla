# Propuesta: Módulo de guías de despacho recibidas

## Módulos afectados
<!-- OBLIGATORIO. Slugs de openspec/modules.md. Si es módulo nuevo, indicarlo y agregarlo a modules.md -->
- `guias-despacho` — nuevo

## Por qué
Las guías de despacho que el proveedor envía por correo ya quedan registradas en `prc.DocumentosCorreo` (tipo `GUIA`, con folio y huella del PDF, asociadas a su orden de compra) y su texto extraído queda en `prc.CorreosAI.Datos`, pero **no hay forma de revisarlas**: el módulo `correo-ai` solo lista mensajes y `pedidos` muestra trazabilidad, no el documento. En obra la guía de despacho es el documento que acompaña la carga y contra el que se verifica la recepción — hoy solo sirve como "evidencia existe" (alerta `SinGuia`), sin poder verla.

## Qué cambia
- `guias-despacho` (nuevo): pantalla que lista las guías de despacho recibidas y visibles para el usuario (folio, OC/retiro asociado, proveedor, obra, remitente del correo y fecha de recepción), con acción "Revisar documento".
- `guias-despacho` (nuevo): página `GET /guias-despacho/documento?id=<idDocumentoCorreo>` que renderiza la guía en un **formato estándar de guía de despacho** (folio, proveedor emisor, obra de destino, OC/retiro asociado, fecha de recepción, ítems/cantidades del texto extraído, huella de integridad SHA-256 del PDF original y datos del correo de origen), imprimible para verificación en terreno.

## Capabilities

### New Capabilities
- `guias-despacho`: revisión de las guías de despacho recibidas del proveedor — listado por OC y documento en formato estándar imprimible con verificación de integridad.

### Modified Capabilities
<!-- Sin cambios de comportamiento en módulos existentes: correo-ai y pedidos siguen igual;
     el nuevo módulo solo lee sus tablas. -->

## Impacto
- BD: migración numerada que registra `/guias-despacho` en `sis.ModulosRutas` y su permiso GET en `sis.PermisosAcciones` asignado a los roles que tienen GET en `/pedidos` (sin tablas nuevas: lee `prc.DocumentosCorreo`, `prc.OrdenesCompra`, `prc.CorreosAI`, `prc.Obras`, `prc.Contactos`).
- Backend: `GuiasDespachoModel`, `GuiasDespachoController` y rutas (`GET /api/guias-despacho`, `GET /guias-despacho/documento`); reutiliza la visibilidad por fila de `PedidosService::visible` sobre la OC asociada.
- Frontend: `public/assets/js/modules/guias-despacho.js` + registro en `router.js`; vista independiente `app/Views/guias-despacho/documento.php` con CSS de impresión.
- Seguridad/RBAC: rutas protegidas (Auth → Module → RBAC); `/guias-despacho/documento` hereda el permiso GET del módulo por prefijo; el documento verifica la visibilidad de la OC asociada en el backend (403 si no es visible, 404 si no existe).
- Auditoría: `Audit::log('GUIA_DOCUMENTO_ABIERTO', ...)` al abrir el documento.

## Fuera de alcance
- Descargar el PDF original adjunto (el sistema guarda huella y texto extraído, no el archivo binario).
- Ingreso de guías por otra vía que no sea el flujo de correo existente (`correo-ai`/`agent`).
- Edición, aprobación o rechazo de guías (módulo de solo lectura).
- Guías emitidas por el propio sistema (las guías revisadas son las del proveedor).
