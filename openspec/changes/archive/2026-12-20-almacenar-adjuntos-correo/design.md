# Diseño: Almacenar los adjuntos de los correos recibidos

**Módulos:** `correo-ai`, `mensajeria`, `guias-despacho`

## Contexto
Dos pipelines reciben correo con adjuntos y hoy descartan el binario:

1. **Gmail API (`agent/main.py` → `extract.py` → `bridge.php`)**: baja los PDF (≤12 MB, ≤6 por correo), extrae texto y hash SHA-256. `bridge.php` guarda el mensaje completo en `prc.CorreosAI.Datos` (incluye `attachments[].{hash,text}`) y registra documentos en `prc.DocumentosCorreo` (folio+huella).
2. **IMAP (`MensajeriaService::procesarCorreoEntrante`)**: `MimeMessage` decodifica adjuntos PDF/PNG/JPG/WEBP ya validados por magic bytes (`$msg->adjuntos[] = {nombre, tipo, datos}`). Dos destinos: `OcCorreoService` (ingreso de OC; registra `prc.IngresosCorreo` con `IdOrdenCompra`) o mensaje de conversación (`prc.Mensajes`).

## Decisiones
- **Binario en BD (`VARBINARY(MAX)`), no en filesystem**: el deploy es un contenedor Docker sin volumen de archivos dedicado; guardar en SQL Server evita nueva infraestructura y backups separados. Tope heredado: 12 MB por adjunto (agente) / `MAX_BYTES_ADJUNTO` (IMAP).
- **Tabla única con enlaces por tipo de padre**: `prc.AdjuntosCorreo(IdAdjunto, IdCorreoAI NULL, IdIngresoCorreo NULL, IdMensaje NULL, IdOrdenCompra NULL, NombreArchivo, ContentType, TamanoBytes, Hash CHAR(64), Contenido VARBINARY(MAX), auditoría)` — un solo padre por fila (CK: exactamente uno no nulo). `IdOrdenCompra` se copia desnormalizada para la visibilidad por fila (ACL uniforme para cualquier padre).
- **Agente**: `extract.py` agrega `content` (base64) a cada `attachments[]` (los bytes ya están en `files`); `bridge.php` decodifica e inserta enlazando `IdCorreoAI`, y copia `IdOrdenCompra` cuando `aplicar()` resolvió una orden. El registro `DocumentosCorreo` sigue igual (la huella enlaza adjunto↔documento: `AdjuntosCorreo.Hash = DocumentosCorreo.Huella`).
- **IMAP ingreso de OC**: en `OcCorreoService::procesar`, tras registrar `prc.IngresosCorreo` (línea ~119, se inserta al inicio del procesamiento), se guardan `$msg->adjuntos` enlazados al ingreso. Cuando `ingresar()` crea la OC se actualiza `IdOrdenCompra` del adjunto (o del `IngresosCorreo` que ya la guarda — copiar al adjunto).
- **IMAP conversación**: en `MensajeriaService::procesarCorreoEntrante`, tras `guardarEntrante` (devuelve `IdMensaje`), se guardan los adjuntos enlazados al mensaje.
- **Descarga**: `GET /correo-ai/adjunto?id=<id>` en `CorreoAIController` — la única puerta de salida: sesión + si el adjunto tiene `IdOrdenCompra` exige `PedidosService::visible`; sin OC exige permiso GET de `correo-ai` (admin) para padres `CorreosAI`, o GET de `mensajeria` para `Mensajes`/`IngresosCorreo`. Sirve `Content-Type` real, `Content-Disposition: inline; filename=` saneado, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store`. La ruta `/correo-ai/adjunto` hereda GET del módulo por prefijo — la verificación por fila va además en el backend.
- **UI**: `correo-ai.js` — en el detalle del mensaje, enlace de descarga por adjunto (además del `<pre>` del texto); `mensajeria.js` — en el mensaje de conversación, ícono de adjunto con descarga; `guias-despacho/documento.php` — "Ver PDF original" cuando existe adjunto con `Hash = Huella`.

## Modelo de datos
```sql
CREATE TABLE prc.AdjuntosCorreo (
    IdAdjuntoCorreo   INT IDENTITY(1,1) PRIMARY KEY,
    IdCorreoAI        INT NULL REFERENCES prc.CorreosAI(IdCorreoAI),
    IdIngresoCorreo   INT NULL REFERENCES prc.IngresosCorreo(IdIngresoCorreo),
    IdMensaje         INT NULL REFERENCES prc.Mensajes(IdMensaje),
    IdOrdenCompra     INT NULL REFERENCES prc.OrdenesCompra(IdOrdenCompra),
    NombreArchivo     NVARCHAR(200) NOT NULL,
    ContentType       VARCHAR(80) NOT NULL,
    TamanoBytes       INT NOT NULL,
    Hash              CHAR(64) NOT NULL,
    Contenido         VARBINARY(MAX) NOT NULL,
    FechaCreacion/FechaActualizacion DATETIMEOFFSET, UsuarioCreacion, Activo,
    CONSTRAINT CK_AdjuntosCorreo_Padre CHECK (
        (CASE WHEN IdCorreoAI IS NULL THEN 0 ELSE 1 END
       + CASE WHEN IdIngresoCorreo IS NULL THEN 0 ELSE 1 END
       + CASE WHEN IdMensaje IS NULL THEN 0 ELSE 1 END) = 1));
CREATE INDEX IX_AdjuntosCorreo_Hash ON prc.AdjuntosCorreo(Hash) WHERE Activo = 1;
CREATE INDEX IX_AdjuntosCorreo_OC ON prc.AdjuntosCorreo(IdOrdenCompra) WHERE IdOrdenCompra IS NOT NULL;
```

## API
| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| GET | `/correo-ai/adjunto?id=<id>` | sesión + visibilidad (OC) o GET del módulo padre | Descarga el adjunto almacenado |

## UI
- `correo-ai.js`: por mensaje, enlace "Descargar <nombre>" por cada adjunto.
- `mensajeria.js`: burbuja del mensaje con ícono de adjunto + enlace de descarga.
- `guias-despacho/documento.php`: sección de verificación gana el enlace "Ver PDF original" (abre `/correo-ai/adjunto?id=`).

## Riesgos
- **Volumen**: VARBINARY(MAX) en la misma BD — aceptable con los topes (12 MB×6 por correo); la purga queda fuera de alcance pero `Activo` lo permite después.
- **Agente ya desplegado**: los correos que lleguen antes de actualizar `agent/` guardan como hoy (sin binario) — `bridge.php` debe tolerar `attachments` sin `content`.
- **IMAP conversación sin contacto OC**: el adjunto queda sin `IdOrdenCompra` — la ACL por módulo padre lo cubre.
