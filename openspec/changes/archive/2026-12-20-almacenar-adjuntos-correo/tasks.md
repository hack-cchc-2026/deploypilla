# Tareas: Almacenar los adjuntos de los correos recibidos

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## correo-ai
- [x] correo-ai.1 BD: migración `029_adjuntos_correo.sql` idempotente — `prc.AdjuntosCorreo` (VARBINARY(MAX), FK a CorreosAI/IngresosCorreo/Mensajes/OrdenesCompra, CK un solo padre, índices por Hash e IdOrdenCompra)
- [x] correo-ai.2 Agente: `extract.py`/`main.py` incluyen `content` (base64) en cada `attachments[]`; `bridge.php` inserta en `AdjuntosCorreo` enlazando `IdCorreoAI` y copiando `IdOrdenCompra` cuando `aplicar()` resuelve una orden (tolerante con correos sin `content`)
- [x] correo-ai.3 Backend: `AdjuntosCorreoModel` (guardar, buscar, por huella) + `GET /correo-ai/adjunto?id=` en `CorreoAIController` (sesión + `PedidosService::visible` si hay OC, si no permiso GET del módulo padre; `Content-Disposition` saneado, `nosniff`, `no-store`); ruta en `Router`
- [x] correo-ai.4 Frontend: `correo-ai.js` muestra enlace de descarga por adjunto almacenado (conservando el texto extraído)

## mensajeria
- [x] mensajeria.1 `OcCorreoService::procesar`/`ingresar`: guarda los adjuntos del correo enlazados al `IngresosCorreo` y copia `IdOrdenCompra` cuando la orden se crea
- [x] mensajeria.2 `MensajeriaService::procesarCorreoEntrante`: tras `guardarEntrante`, guarda los adjuntos enlazados al `Mensaje`
- [x] mensajeria.3 `mensajeria.js`: la burbuja del mensaje muestra ícono + enlace de descarga por adjunto almacenado

## guias-despacho
- [x] guias-despacho.1 `documento.php`: sección de verificación muestra "Ver PDF original" cuando existe adjunto con `Hash = Huella`

## Cierre
- [x] Aplicar deltas a `openspec/specs/{correo-ai,mensajeria,guias-despacho}/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-20-almacenar-adjuntos-correo/`
- [x] Verificación en Docker: fixture con adjunto binario → fila en `AdjuntosCorreo`, descarga 200 con nombre/tipo correctos, 403 OC no visible, 404 inexistente, enlace "Ver PDF original" en el documento de la guía
