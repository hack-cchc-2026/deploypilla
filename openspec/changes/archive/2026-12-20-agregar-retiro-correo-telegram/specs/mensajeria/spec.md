## ADDED Requirements

### Requirement: Vinculación de Telegram para usuarios internos
El sistema DEBE permitir que cualquier usuario autenticado genere un código de vínculo de un solo uso (válido 10 minutos) desde `POST /api/auth/telegram`, y DEBE enlazar su `TelegramChatId` en `sis.Usuarios` cuando envía `/start <codigo>` al bot, sin interferir con la vinculación existente de contactos.

#### Scenario: Usuario vincula su Telegram
- **DADO** un usuario autenticado que genera su código
- **CUANDO** envía `/start <codigo>` al bot desde su Telegram
- **ENTONCES** su `TelegramChatId` queda guardado, el código se consume y el bot confirma por nombre.

#### Scenario: Código inválido o vencido
- **DADO** un chat que envía un código inexistente o vencido
- **CUANDO** llega al bot
- **ENTONCES** responde que no es válido sin revelar a quién pertenecía.

### Requirement: Aviso operativo a usuario por Telegram
El sistema DEBE poder enviar un mensaje de Telegram a un usuario interno por su `TelegramChatId` cuando la lógica de negocio lo requiera (seguimiento del transportista, aprobación de recepción), dejando el fallo registrado sin propagar el error.

#### Scenario: Usuario vinculado
- **DADO** un usuario con `TelegramChatId` y Telegram habilitado
- **CUANDO** el sistema le envía un aviso
- **ENTONCES** el mensaje llega a su chat con el bot.
