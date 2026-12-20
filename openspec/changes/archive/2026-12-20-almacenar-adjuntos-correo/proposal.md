# Propuesta: Almacenar los adjuntos de los correos recibidos

## Módulos afectados
<!-- OBLIGATORIO. Slugs de openspec/modules.md. Si es módulo nuevo, indicarlo y agregarlo a modules.md -->
- `correo-ai` — existente (pipeline Gmail del agente + revisión de correos)
- `mensajeria` — existente (pipeline IMAP: ingreso de OC y conversaciones)
- `guias-despacho` — existente (enlace "Ver PDF original" desde el documento de la guía)

## Por qué
Los adjuntos de los correos recibidos se descartan tras procesarlos:

- **Pipeline Gmail (`agent/` → `correo-ai`)**: el agente baja los PDF (≤12 MB, ≤6), pero solo persiste hash SHA-256 y texto extraído — el binario se pierde. Una guía de despacho recibida no se puede volver a ver como PDF, solo su texto.
- **Pipeline IMAP (`mensajeria`)**: `MimeMessage` decodifica y valida los adjuntos (PDF/PNG/JPG/WEBP) para la IA o la conversación y luego los descarta — ni la orden ingresada ni el mensaje de conversación conservan el archivo.

## Qué cambia
- Nueva tabla `prc.AdjuntosCorreo`: binario (`VARBINARY(MAX)`) + nombre, tipo, tamaño, hash SHA-256 y enlaces al padre (`IdCorreoAI` / `IdIngresoCorreo` / `IdMensaje`) y a la OC (`IdOrdenCompra`, cuando se resuelve) para heredar la visibilidad por fila.
- **Agente Gmail**: `main.py`/`extract.py` incluyen el contenido base64 por adjunto; `bridge.php` lo guarda enlazado a `CorreosAI` (y a `DocumentosCorreo` por hash).
- **Pipeline IMAP**: `OcCorreoService` guarda los adjuntos del correo enlazados a `prc.IngresosCorreo` (que ya registra la OC creada); `MensajeriaService` los guarda enlazados al `Mensaje` de la conversación.
- **Servir el archivo**: `GET /correo-ai/adjunto?id=<id>` descarga/muestra el PDF/imagen con su tipo real, exigiendo sesión + visibilidad (por la OC enlazada o por el permiso del módulo padre).
- **Revisión**: la vista de `correo-ai` muestra enlace de descarga por adjunto; la conversación de `mensajeria` idem; el documento de `guias-despacho` ofrece "Ver PDF original" cuando el adjunto enlazado por huella existe.

## Capabilities

### New Capabilities
- `correo-ai`: almacenamiento y descarga de los adjuntos recibidos por el pipeline del agente.
- `mensajeria`: almacenamiento de los adjuntos de correos de ingreso de OC y de conversación.

### Modified Capabilities
- `guias-despacho`: el documento enlaza al PDF original cuando está almacenado.

## Impacto
- BD: migración numerada — `prc.AdjuntosCorreo` (VARBINARY(MAX), FK a las tres tablas padre + `IdOrdenCompra` NULL). Sin columnas nuevas en tablas existentes.
- Agente: `agent/main.py`/`extract.py` agregan `content` (base64) por adjunto; `agent/bridge.php` inserta en la tabla. Tamaños ya limitados por el agente (≤12 MB, ≤6 PDF).
- Backend: `AdjuntosCorreoModel` (guardar/buscar/servir), endpoint de descarga, ganchos en `OcCorreoService::procesar` (vía `prc.IngresosCorreo`) y `MensajeriaService::procesarCorreoEntrante` (vía `Mensajes`).
- Frontend: enlaces de descarga en `correo-ai.js`, en la conversación de `mensajeria.js` y en `guias-despacho/documento.php`.
- Seguridad: los adjuntos IMAP ya se validan por contenido real (magic bytes); la descarga exige sesión y resuelve visibilidad por `IdOrdenCompra` (`PedidosService::visible`) o permiso del módulo padre; `Content-Disposition` con nombre saneado.

## Fuera de alcance
- Adjuntos de correos **enviados**: el sistema no envía adjuntos hoy; la tabla queda lista para registrarlos cuando exista ese envío.
- Antivirus/escaneo de contenido (la validación por magic bytes se conserva; no se ejecutan ni renderizan adjuntos).
- Retención/purga de adjuntos antiguos.
- Deduplicación por hash entre correos distintos (cada correo guarda su copia).
