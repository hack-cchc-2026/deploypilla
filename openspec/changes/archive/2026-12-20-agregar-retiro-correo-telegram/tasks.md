# Tareas: Retiro por correo y seguimiento del transportista por Telegram

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## mensajeria
- [x] mensajeria.1 Migración `030_telegram_usuarios.sql`: `sis.Usuarios` + `TelegramChatId`, `TelegramCodigo`, `TelegramCodigoExpira`
- [x] mensajeria.2 `MensajeriaModel`: `vincularTelegramUsuario` (código activo y vigente → `TelegramChatId`, consume código) y `chatIdDeUsuario`; `MensajeriaService::sincronizarTelegram` — `/start <codigo>` intenta usuario si no calzó contacto; `enviarTelegramUsuario($idUsuario, $texto)` tolerante a fallos
- [x] mensajeria.3 Endpoint `POST /api/auth/telegram` (auth-only): genera y guarda el código del propio usuario y devuelve instrucciones; ruta en `Router` + `authOnlyRoutes`
- [x] mensajeria.4 Frontend: botón "Vincular Telegram" en el perfil (código + instrucciones)

## pedidos
- [x] pedidos.1 `validarTransicion`: `idRepartidor` opcional en `ENTREGADO_A_TRANSPORTISTA` (exige usuario activo con rol Repartidor) → `IdRepartidor`
- [x] pedidos.2 `transicionar`: tras `ENTREGADO_A_TRANSPORTISTA` Telegram al repartidor con `emitirParaSistema`; tras `EN_RUTA` Telegram a recepcionistas vinculados con su enlace de aprobación

## correo-ai
- [x] correo-ai.1 `bridge.php`: con `fields.retiro` + doc RETIRO crea el retiro con `crearRetiro` (ctx del `IdEmisor` de la OC, canal `CORREO`); novedades posteriores van al retiro; doc RETIRO enlazado al retiro; `idRepartidor` pasa a la transición `ENTREGADO_A_TRANSPORTISTA`

## Cierre
- [x] Aplicar los deltas a `openspec/specs/{correo-ai,pedidos,mensajeria}/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-retiro-correo-telegram/`
- [x] Verificación en Docker: retiro por correo → `OC-R<n>` creado; transición con `idRepartidor` persiste; código de vínculo y `/start` enlazan `TelegramChatId`; aviso con enlace enviado (o registrado si Telegram apagado)
