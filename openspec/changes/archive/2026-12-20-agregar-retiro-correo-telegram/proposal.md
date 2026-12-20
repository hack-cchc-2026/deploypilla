# Propuesta: Retiro por correo y seguimiento del transportista por Telegram

## Módulos afectados
<!-- OBLIGATORIO. Slugs de openspec/modules.md. Si es módulo nuevo, indicarlo y agregarlo a modules.md -->
- `correo-ai` — existente (el agente crea el retiro desde el correo de respuesta)
- `pedidos` — existente (asignación del repartidor y aviso con enlace de acción)
- `mensajeria` — existente (vinculación de Telegram para usuarios internos)

## Por qué
El proveedor responde al correo de la OC con la **orden de retiro** y la **guía de despacho**; hoy el agente clasifica esos documentos pero no crea el retiro, y cuando la carga sale del recinto del proveedor (`ENTREGADO_A_TRANSPORTISTA`) no hay ningún canal directo con el transportista: `IdRepartidor` nunca se asigna (solo queda el nombre de texto) y el rol Repartidor no puede operar desde fuera de la aplicación. La trazabilidad debe cubrir de punta a punta: correo → retiro → salida del recinto → **transportista por Telegram con un enlace para confirmar/aprobar el pedido** → recepción.

## Qué cambia
- `correo-ai`: al llegar una **orden de retiro** en respuesta al correo de la OC, el agente **crea el retiro** (`crearRetiro` con los ítems, ventana, responsable y folio del documento) ejecutado con el contexto del emisor de la OC (canal `CORREO`), y enlaza el `DocumentosCorreo` al retiro. Las novedades posteriores del hilo (preparación, listo para retiro, entrega al transportista con guía) se aplican **al retiro** igual que a la OC, hasta `ENTREGADO_A_TRANSPORTISTA`.
- `pedidos`: la transición `ENTREGADO_A_TRANSPORTISTA` acepta `idRepartidor` (usuario con rol Repartidor) y lo persiste en `IdRepartidor`; al entrar ese estado el repartidor recibe un **mensaje de Telegram con su enlace de acción** (`/o/{token}`: salir en ruta con ETA, reprogramar, incidencia, entregado en destino), y al entrar `EN_RUTA` los recepcionistas con Telegram vinculado reciben su enlace para **aprobar la recepción del pedido**.
- `mensajeria`: cualquier usuario interno puede vincular su Telegram con un código de un solo uso generado desde su perfil (`/start <codigo>` en el bot), quedando su `TelegramChatId` para recibir avisos operativos.

## Capabilities

### New Capabilities
- `correo-ai`: creación de la orden de retiro desde el documento recibido por correo.
- `mensajeria`: vinculación de cuenta de Telegram para usuarios internos (`sis.Usuarios`).

### Modified Capabilities
- `pedidos`: `ENTREGADO_A_TRANSPORTISTA` asigna el repartidor real del sistema y dispara el seguimiento por Telegram con enlace de acción; `EN_RUTA` dispara el enlace de aprobación a recepción.

## Impacto
- BD: migración `030_telegram_usuarios.sql` — `sis.Usuarios` gana `TelegramChatId`, `TelegramCodigo`, `TelegramCodigoExpira`. Sin cambios en `prc`.
- Backend: `bridge.php` (retiro), `PedidosService` (`IdRepartidor` + avisos), `MensajeriaService`/`MensajeriaModel` (vínculo y envío a usuarios), endpoint auth-only `POST /api/auth/telegram` (genera el código del propio usuario).
- Frontend: botón "Vincular Telegram" en el perfil del usuario (muestra el código y el bot).
- Seguridad: el enlace `/o/{token}` ya existe y solo habilita pasos operativos (nunca aprobación de OC). El código de vínculo es de un solo uso, vence en 10 minutos y se guarda por usuario — el `/start` no revela datos a chats no registrados.

## Fuera de alcance
- Aprobación de la OC (PENDIENTE_APROBACION) por enlace — sigue exigiendo sesión por diseño.
- Ubicación GPS en vivo: el "seguimiento" es por hitos de estado, no geolocalización.
- Webhook de Telegram (sigue el long polling del worker).
