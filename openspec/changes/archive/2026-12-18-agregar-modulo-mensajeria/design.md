# Diseño: Módulo de mensajería (correo y Telegram)

**Módulo:** `mensajeria`

## Contexto
- Restricciones del proyecto: PHP 8.3 nativo sin Composer, JS nativo sin npm, SQL Server con PDO, Docker Compose. No hay librerías de correo ni de Telegram, por lo que los clientes se escriben con sockets y `curl`.
- No hay URL pública en desarrollo: la recepción debe funcionar consultando a los proveedores (IMAP y `getUpdates`), no esperando webhooks.
- A futuro, un agente leerá hilos y enviará mensajes. El modelo de datos y el servicio deben servir igual a la interfaz web y al agente.

## Decisiones
- **Conversaciones y mensajes unificados**: una sola estructura para ambos canales, con `Canal` como atributo — porque así la respuesta de un contacto cae en su hilo y el agente lee un único formato. Alternativas descartadas: tablas separadas de correos y de mensajes de Telegram.
- **Envío por cola**: la pantalla solo inserta el mensaje con estado `EN_COLA`; un proceso en segundo plano lo envía — porque un fallo o lentitud de Gmail o Telegram no debe bloquear la app, y permite reintentos. Alternativa descartada: enviar dentro de la petición HTTP.
- **Proceso en segundo plano propio**: `scripts/mensajeria_worker.php` como servicio adicional de Docker Compose con la misma imagen — porque Apache no sirve para bucles largos. Hace tres tareas en ciclo: enviar la cola, leer IMAP y consultar `getUpdates` de Telegram.
- **Recepción por consulta periódica**: IMAP cada 30–60 s y Telegram con *long polling* — porque no requieren URL pública. El webhook de Telegram queda como mejora futura.
- **Clientes sin dependencias**: SMTP (STARTTLS, puerto 587) e IMAP (TLS, puerto 993) con `stream_socket_client`; Telegram con `curl` sobre su API HTTPS. Para IMAP se prefiere un cliente mínimo por sockets antes que la extensión `imap`, porque ésta fue retirada del núcleo de PHP en 8.4 y exige librerías del sistema en la imagen. Alternativa descartada: extensión `imap`.
- **Solo contactos registrados**: se envía y se acepta solo de contactos existentes y activos — porque da control y trazabilidad. Mensajes de remitentes desconocidos se descartan y se registran en el log, sin crear contactos automáticamente.
- **Vinculación de Telegram por código**: cada contacto tiene un código de vínculo; al escribir `/start <codigo>` al bot, se guarda su `chat_id` — porque el bot no puede iniciar una conversación con alguien que no le haya escrito antes, y así no se pide el `chat_id` a mano.
- **Hilos de correo**: se identifican con `Message-ID`, `In-Reply-To` y `References`; si faltan, se asocia al contacto por remitente y asunto normalizado (sin "Re:"/"RV:").
- **Texto plano**: el cuerpo se guarda como texto; el HTML entrante se reduce a texto — porque evita inyección al mostrarlo y simplifica al agente.
- **Secretos por `.env`**: `MAIL_*` y `TELEGRAM_BOT_TOKEN`. Si faltan, el canal queda deshabilitado (*fail-closed*) y la pantalla lo informa; el token nunca se envía al navegador.
- **Servicio compartido**: `MensajeriaService` expone `enviar(idContacto, canal, texto, asunto?, remitenteTipo)` y `leerHilo(idConversacion)`. La interfaz web y el futuro agente usan las mismas funciones.

## Modelo de datos
Schema `prc`, PK `INT IDENTITY`, texto `NVARCHAR`. Todas con `FechaCreacion`, `FechaActualizacion` (`DATETIMEOFFSET`), `UsuarioCreacion` y `Activo` (borrado lógico).

**`prc.Contactos`** (PK `IdContacto`)
| Columna | Tipo | Nota |
|---|---|---|
| Nombre | NVARCHAR(150) | obligatorio |
| Organizacion | NVARCHAR(150) | opcional (proveedor, mandante, etc.) |
| Email | NVARCHAR(254) | opcional; índice único filtrado (`Activo = 1`, no nulo) |
| TelegramChatId | BIGINT | nulo hasta vincular; índice único filtrado |
| TelegramCodigoVinculo | NVARCHAR(32) | aleatorio, de un solo uso |

**`prc.Conversaciones`** (PK `IdConversacion`)
| Columna | Tipo | Nota |
|---|---|---|
| IdContacto | INT | FK a `prc.Contactos` |
| Canal | VARCHAR(10) | `EMAIL` o `TELEGRAM` (CHECK) |
| Asunto | NVARCHAR(300) | solo correo |
| Estado | VARCHAR(10) | `ABIERTA` o `CERRADA` |
| UltimoMensajeEn | DATETIMEOFFSET | para ordenar la bandeja |

**`prc.Mensajes`** (PK `IdMensaje`)
| Columna | Tipo | Nota |
|---|---|---|
| IdConversacion | INT | FK a `prc.Conversaciones` |
| Direccion | VARCHAR(10) | `ENTRANTE` o `SALIENTE` |
| RemitenteTipo | VARCHAR(10) | `USUARIO`, `AGENTE` o `CONTACTO` |
| IdUsuarioRemitente | UNIQUEIDENTIFIER | FK a `sis.Usuarios`, solo si es `USUARIO` |
| Cuerpo | NVARCHAR(MAX) | texto plano |
| Estado | VARCHAR(10) | `EN_COLA`, `ENVIANDO`, `ENVIADO`, `FALLIDO`, `RECIBIDO` |
| IdExterno | NVARCHAR(300) | `Message-ID` o `message_id` de Telegram; índice único por conversación para no duplicar |
| Intentos | INT | reintentos de envío (máximo configurable) |
| UltimoError | NVARCHAR(500) | sin datos sensibles |
| EnviadoRecibidoEn | DATETIMEOFFSET | |

**`prc.EstadoSincronizacion`** (PK `IdEstadoSincronizacion`)
| Columna | Tipo | Nota |
|---|---|---|
| Canal | VARCHAR(10) | único |
| UltimoValor | NVARCHAR(100) | último UID de IMAP o `update_id` de Telegram, para no reprocesar |

## API
Todas protegidas por `Auth → Module → RBAC`.

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| GET | `/mensajeria` | GET módulo | Vista del módulo |
| GET | `/api/mensajeria/estado` | GET módulo | Canales habilitados y último ciclo del proceso |
| GET | `/api/mensajeria/contactos` | GET módulo | Lista de contactos |
| POST | `/api/mensajeria/contactos` | POST módulo | Crea contacto |
| PUT | `/api/mensajeria/contactos` (id en el body) | PUT módulo | Edita contacto |
| DELETE | `/api/mensajeria/contactos` (id en el body) | DELETE módulo | Baja lógica |
| POST | `/api/mensajeria/contactos/vinculo-telegram` (id en el body) | POST módulo | Genera código de vínculo |
| GET | `/api/mensajeria/conversaciones` | GET módulo | Bandeja, con filtros por canal y estado |
| GET | `/api/mensajeria/mensajes?conversacion=ID` | GET módulo | Hilo de una conversación |
| POST | `/api/mensajeria/mensajes` | POST módulo | Encola un mensaje saliente |

## UI
Una pantalla con tres zonas: lista de conversaciones a la izquierda (con ícono del canal y estado), hilo del mensaje a la derecha con cuadro de respuesta, y una pestaña de contactos. Un indicador muestra si cada canal está habilitado. Todo texto dinámico se escapa antes de `innerHTML`.

## Seguridad
- Validar y normalizar direcciones de correo; eliminar saltos de línea del asunto y de las cabeceras (anti inyección de cabeceras).
- Limitar el tamaño del cuerpo y la tasa de envío por usuario.
- No registrar contraseñas ni tokens en logs, auditoría ni `UltimoError`.
- Datos sensibles por fila: solo roles con permiso acceden a los hilos; el backend responde 403, no solo oculta botones.
- `Audit::log` en: contacto creado/editado/dado de baja, vínculo de Telegram generado y vinculado, mensaje encolado, enviado o fallido.

## Riesgos
- **Gmail**: la contraseña de aplicación exige verificación en dos pasos, y el administrador de Google Workspace puede bloquearla. Hay límites de envío diarios.
- **Cliente IMAP y SMTP propios**: riesgo de errores de protocolo y codificación (UTF-8, MIME, citas de respuestas). Se limita a texto plano y se prueba con respuestas reales de Gmail.
- **Telegram**: el bot solo ve mensajes que le llegan a él; un contacto debe escribirle primero. Con *long polling* solo puede haber un proceso consultando a la vez (si no, Telegram responde con conflicto).
- **Proceso en segundo plano**: si se cae, los mensajes quedan en cola; el estado del ciclo debe ser visible en la pantalla.
- **Duplicados**: un fallo entre "enviado" y "guardado" puede reenviar. Se mitiga marcando `ENVIANDO` antes y con `IdExterno` único.

## Pendiente de confirmar
- Permisos por rol: propuesta `admin` todo, `operador` ver y enviar, `auditor` solo ver.
- Frecuencia de consulta de IMAP (propuesta: 30 s) y máximo de reintentos (propuesta: 3).
