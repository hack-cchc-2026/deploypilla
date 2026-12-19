# Propuesta: Agregar módulo de mensajería (correo y Telegram)

## Módulos afectados
- `mensajeria` — **nuevo** (registrado en `openspec/modules.md`)

## Por qué
ObraSync busca trazabilidad de pedidos entre mandantes y proveedores, y hoy esa coordinación vive en correos y chats sueltos. Se necesita un canal propio, dentro de la plataforma, para enviar y recibir mensajes por **correo** y **Telegram**, con registro, estado y auditoría. Además es la base para que, más adelante, un agente envíe mensajes y **lea las respuestas**, permitiendo una conversación.

## Qué cambia
- `mensajeria`: directorio de **contactos** (correo y chat de Telegram).
- `mensajeria`: **conversaciones** y **mensajes** unificados; el canal (correo o Telegram) es un atributo del mensaje, no un módulo aparte.
- `mensajeria`: **envío** desde la app mediante una cola procesada por un proceso en segundo plano (estados: en cola, enviado, fallido).
- `mensajeria`: **recepción** de respuestas por correo (IMAP) y por Telegram (*long polling*), asociadas a su conversación.
- `mensajeria`: pantalla para ver conversaciones, leer el hilo y responder.
- `mensajeria`: capa de servicio (`MensajeriaService`) con las operaciones "enviar" y "leer hilo", que usará el agente en una fase posterior.

## Impacto
- BD: tablas nuevas en el schema `prc` (`Contactos`, `Conversaciones`, `Mensajes`, `EstadoSincronizacion`); migración con el módulo en `sis.ModulosRutas`, permisos y asignación a roles.
- Backend: `MensajeriaModel`, `MensajeriaController`, `MensajeriaService`, clientes `SmtpClient`, `ImapClient` y `TelegramClient`, rutas en `Router`, y un script CLI `scripts/mensajeria_worker.php` (servicio adicional en `docker-compose.yml`).
- Frontend: `public/assets/js/modules/mensajeria.js` y registro en `router.js`.
- Seguridad/RBAC: todas las rutas protegidas (`Auth → Module → RBAC`); ninguna pública ni *auth-only*. Credenciales solo por `.env`.
- Configuración: variables nuevas en `.env` y `.env.example` (`MAIL_*`, `TELEGRAM_BOT_TOKEN`).

## Decisiones tomadas con el usuario
- Canales: **solo correo y Telegram**. WhatsApp queda fuera.
- Correo: **Gmail / Google Workspace** (SMTP e IMAP con contraseña de aplicación).
- Alcance de la primera entrega: **enviar y recibir**.
- Destinatarios: **solo contactos registrados**.
- Telegram: el bot aún **no está creado** (se crea con BotFather antes de probar).

## Fuera de alcance
- WhatsApp.
- El agente en sí (decidir y responder solo): este cambio deja la base, no la lógica del agente.
- Adjuntos y correos HTML enriquecidos (se guarda texto plano).
- Grupos y canales de Telegram, y mensajes a contactos no registrados.
- Webhook de Telegram (se usa *long polling*; el webhook queda para cuando haya URL pública).
