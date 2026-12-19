# Tareas: Agregar módulo de mensajería (correo y Telegram)

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## mensajeria
- [x] mensajeria.1 BD: migración numerada con `prc.Contactos`, `prc.Conversaciones`, `prc.Mensajes` y `prc.EstadoSincronizacion` (auditoría estándar, borrado lógico, CHECK de canal y estado, índices únicos filtrados); registrar el módulo en `sis.ModulosRutas`, permisos GET/POST/PUT/DELETE en `sis.PermisosAcciones` y su asignación en `sis.RolesPermisos` (sin el GET el módulo no aparece en el menú)
- [x] mensajeria.2 Configuración: variables `MAIL_SMTP_HOST`, `MAIL_SMTP_PORT`, `MAIL_IMAP_HOST`, `MAIL_IMAP_PORT`, `MAIL_USER`, `MAIL_APP_PASSWORD`, `TELEGRAM_BOT_TOKEN` en `.env.example` y `config/`; canal deshabilitado si faltan (*fail-closed*)
- [x] mensajeria.3 Backend: clientes `SmtpClient` (STARTTLS), `ImapClient` (TLS, UID, búsqueda y lectura) y `TelegramClient` (`sendMessage`, `getUpdates`) en `app/Services/`, sin dependencias externas
- [x] mensajeria.4 Backend: `MensajeriaModel` y `MensajeriaService` (`enviar`, `leerHilo`, encolar, asociar mensaje entrante a su conversación)
- [x] mensajeria.5 Backend: `MensajeriaController` y rutas en `Router::registerStaticRoutes()` según la tabla de API del diseño; sin rutas públicas ni *auth-only*
- [x] mensajeria.6 Proceso en segundo plano: `scripts/mensajeria_worker.php` (enviar cola con reintentos, leer IMAP, *long polling* de Telegram, vincular contactos con `/start <codigo>`) y servicio adicional en `docker-compose.yml`
- [x] mensajeria.7 Frontend: `public/assets/js/modules/mensajeria.js` (bandeja, hilo, respuesta, contactos, estado de canales) y registro en `SGR_Router.modules` y `SGR_Router.scriptMap` (`router.js`)
- [x] mensajeria.8 Auditoría: `Audit::log` en contactos, vínculo de Telegram y mensajes encolados, enviados o fallidos
- [x] mensajeria.9 Seguridad: validación de correos, anti inyección de cabeceras, límite de tamaño y de tasa, sin secretos en logs ni errores, escape de HTML en la vista
- [~] mensajeria.10 Verificación: crear contacto, enviar correo y mensaje de Telegram de prueba, recibir respuesta por ambos canales y verla en su hilo; 403 por RBAC; remitente desconocido descartado; canal sin configurar deshabilitado
  - Verificado: contacto, cola con reintentos y fallo, hilo por Message-ID, vínculo Telegram por código de un solo uso, 403 por RBAC, 401 sin sesión, canal sin configurar (409), MIME y anti-inyección.
  - Pendiente (requiere credenciales reales): envío/recepción real por Gmail y por el bot de Telegram.

## Prerrequisitos fuera del código (los hace el usuario)
- [ ] Crear el bot en BotFather y guardar su token en `.env` (nunca por chat ni en git)
- [ ] Activar verificación en dos pasos en la cuenta de Google y crear una contraseña de aplicación; confirmar que Google Workspace permite IMAP y SMTP

## Cierre
- [x] Aplicar deltas a `openspec/specs/mensajeria/spec.md`
- [x] Actualizar `openspec/modules.md` (estado `Implementado`)
- [x] Mover el cambio a `changes/archive/AAAA-MM-DD-agregar-modulo-mensajeria/`
