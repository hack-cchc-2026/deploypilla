# Diseño: Canal web y agente

## Datos (migración 002)
- `prc.Conversaciones.Canal` acepta `WEB`; nueva columna `Atencion` (`AGENTE`|`PERSONA`, default `AGENTE`) y `IdUsuarioAtiende` opcional.
- `prc.Contactos.IdUsuario` (GUID, FK a `sis.Usuarios`, índice único filtrado): vínculo con la cuenta del proveedor.
- `prc.Mensajes`: `Estado` acepta `RECIBIDO` (ya existe); nuevo `AgentePendiente` (BIT) en entrantes WEB sin responder por el agente.
- `prc.Mensajes.RemitenteTipo` ya contempla `CONTACTO`, `USUARIO`, `AGENTE`.
- `prc.EstadoSincronizacion.Canal` acepta `AGENTE` (estado del último ciclo del agente).
- Rol `Proveedor` y módulo `/portal` (GET y POST) asignados solo a ese rol. El rol Proveedor **no** recibe permisos sobre `/mensajeria`.

## API
Portal (rol Proveedor; sin parámetros de id: la conversación sale de la sesión, por lo que no hay IDOR):
| Método | Ruta | Descripción |
|---|---|---|
| GET | `/api/portal/chat?desde=ID` | Mensajes de **su** conversación (incremental) y estado de atención |
| POST | `/api/portal/chat` | Enviar mensaje (cuerpo ≤ 4000, límite de tasa por usuario) |

Personal (módulo `/mensajeria`, ya protegido por RBAC):
| Método | Ruta | Descripción |
|---|---|---|
| PUT | `/api/mensajeria/conversaciones` | `{id, atencion}` traspasa a PERSONA o devuelve al AGENTE (requiere PUT) |
| GET | `/api/mensajeria/usuarios-portal` | Usuarios con rol Proveedor sin contacto vinculado |
| PUT | `/api/mensajeria/contactos` | acepta `idUsuario` (se valida que tenga rol Proveedor) |
`POST /api/mensajeria/mensajes` con canal `WEB` guarda el mensaje como saliente ya `ENVIADO` y pasa la conversación a `PERSONA`.

## Agente
- `AgenteService` llama a `https://api.anthropic.com/v1/messages` con `curl`; modelo y clave por `.env` (`ANTHROPIC_API_KEY`, `AGENTE_MODELO`). Sin clave: deshabilitado.
- El worker procesa entrantes `WEB` con `AgentePendiente=1` en conversaciones `AGENTE`; toma los últimos N mensajes como contexto y guarda la respuesta como `AGENTE`.
- Prompt de sistema fijo, acotado a ObraSync; el texto del proveedor va siempre como mensaje de usuario (dato no confiable). Sin herramientas en esta etapa.
- Si falla la API: reintento limitado y mensaje de cortesía; la conversación pasa a `PERSONA` tras agotar intentos.
- Limite de tamaño de contexto y de respuesta. No se envían datos de otros proveedores al modelo.

## Seguridad
- Un proveedor solo accede a `/portal` y `/api/portal/*`; RBAC deniega `/api/mensajeria/*` (403).
- El contacto se resuelve por `IdUsuario = sesión`; sin contacto vinculado → 403.
- Texto plano, escapado en la vista; `Audit::log` para traspasos, vínculos y mensajes del agente fallidos.
- La clave del agente solo en `.env`; no aparece en logs ni respuestas.
- Aviso: el contenido de los chats con el agente se envía a Anthropic.

## UI
- `/portal`: chat simple (burbujas, indicador "atendido por asistente/persona", actualización cada 3 s).
- Bandeja del personal: canal Web, botón Tomar conversación / Devolver al agente, selector de usuario del portal en el contacto.
- Tras iniciar sesión, un usuario sin dashboard pero con `/portal` entra directo al chat.
