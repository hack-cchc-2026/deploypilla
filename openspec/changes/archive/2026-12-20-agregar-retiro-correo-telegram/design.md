# Diseño: Retiro por correo y seguimiento del transportista por Telegram

## Decisiones

### 1. El retiro se crea con el contexto del emisor de la OC
El correo con la orden de retiro viene del proveedor (actor `BODEGA_ORIGEN`), pero programar un retiro es una acción del emisor. `bridge.php` ejecuta `PedidosService::crearRetiro` con el contexto de `IdEmisor` de la OC padre, canal `CORREO`: el evento queda firmado por el emisor real y el documento del proveedor queda como respaldo (`DocumentosCorreo` enlazado **al retiro**, no a la OC padre). Datos exigidos: ítems (`items` o `cantidades` del PDF), ventana (`desde`/`hasta`) y responsable — si falta algo, `exigir` lo manda a revisión.

### 2. Las novedades siguientes se aplican al retiro cuando el campo `retiro` está presente
`aplicar()` resuelve el pedido objetivo así: si `fields.retiro` tiene un número y ese retiro existe, las transiciones/cantidades/ETA van al **retiro**; si no existe aún pero viene su documento, primero se crea y luego se aplica. Sin `retiro`, todo sigue yendo a la OC del hilo como hoy. El hilo sigue atado a la OC padre (`Conversación con múltiples OC`).

### 3. `IdRepartidor` se asigna en `ENTREGADO_A_TRANSPORTISTA`
Hoy solo se guarda el nombre (`Transportista`). La transición acepta además `idRepartidor` (IdUsuario con rol Repartidor, verificado con `usuarioEsRepartidor`); el correo ya lo manda como email (`fields.repartidor`). Con `IdRepartidor` persistido, el actor REPARTIDOR funciona y `EnlacesService::emitirParaSistema` puede generarle el enlace.

### 4. El seguimiento reutiliza el enlace `/o/{token}` existente — no hay página nueva
Al aplicar `ENTREGADO_A_TRANSPORTISTA`: si el repartidor tiene `TelegramChatId`, recibe un Telegram con su enlace (48 h): salir en ruta con ETA, reprogramar, incidencia y **"Entregado en destino"**. Al aplicar `EN_RUTA`: los usuarios con rol Recepcionista y Telegram vinculado reciben su enlace para **aprobar la recepción** (ellos también pueden ejecutar `EN_RUTA → ENTREGADO_EN_DESTINO`). Los avisos usan la misma convención del sistema: `MensajeriaService` con `try/catch` que nunca frena la transición.

### 5. Vínculo de Telegram por código de un solo uso, mismo patrón que contactos
`sis.Usuarios` gana `TelegramChatId`, `TelegramCodigo`, `TelegramCodigoExpira`. `POST /api/auth/telegram` (auth-only: cualquier usuario genera SU código, nunca el de otro) guarda un código de 10 caracteres válido 10 minutos y devuelve las instrucciones. En el worker, `/start <codigo>` primero intenta contacto (`vincularTelegram`, sin cambios) y luego usuario (`vincularTelegramUsuario`): enlaza `TelegramChatId` y borra el código. Sin código válido el bot responde lo mismo que hoy — no revela qué cuentas existen.
