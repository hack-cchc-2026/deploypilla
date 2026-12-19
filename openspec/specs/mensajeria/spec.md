# Spec: Mensajería (correo y Telegram)

**Slug:** `mensajeria` · **Ruta:** `/mensajeria` (`/api/mensajeria/*`) · **Schema:** `prc`

## Propósito
Enviar y recibir mensajes por correo, Telegram y chat web con contactos registrados, guardándolos en conversaciones con estado y auditoría. Es la base para que un agente converse más adelante.

## Requirements

### Requirement: Contactos registrados
El sistema DEBE permitir crear, editar y dar de baja lógica contactos con nombre, organización opcional, correo opcional y chat de Telegram opcional, y DEBE enviar y aceptar mensajes solo de contactos activos.

#### Scenario: Envío a un contacto inexistente
- **DADO** un usuario con permiso POST sobre `/mensajeria`
- **CUANDO** intenta enviar un mensaje a un contacto que no existe o está dado de baja
- **ENTONCES** el sistema responde con error de validación y no encola el mensaje

#### Scenario: Correo duplicado
- **DADO** un contacto activo con el correo `a@b.cl`
- **CUANDO** se crea otro contacto activo con el mismo correo
- **ENTONCES** el sistema rechaza la operación

### Requirement: Vinculación de Telegram
El sistema DEBE permitir generar un código de vínculo por contacto y, cuando el contacto escribe `/start <codigo>` al bot, DEBE guardar su `chat_id` e invalidar el código.

#### Scenario: Vínculo exitoso
- **DADO** un contacto con código de vínculo vigente
- **CUANDO** el contacto envía `/start <codigo>` al bot
- **ENTONCES** el sistema guarda su `chat_id`, invalida el código y registra la acción en auditoría

#### Scenario: Código inválido
- **DADO** un código inexistente o ya usado
- **CUANDO** alguien lo envía al bot
- **ENTONCES** el sistema no vincula a nadie ni revela información

### Requirement: Envío por cola
El sistema DEBE guardar todo mensaje saliente con estado `EN_COLA` y enviarlo mediante un proceso en segundo plano, actualizando su estado a `ENVIADO` o `FALLIDO` y reintentando hasta el máximo configurado.

#### Scenario: Envío correcto
- **DADO** un mensaje `EN_COLA` y el canal configurado
- **CUANDO** el proceso en segundo plano lo procesa
- **ENTONCES** el mensaje pasa a `ENVIADO` con su identificador externo

#### Scenario: Fallo del proveedor
- **DADO** un mensaje `EN_COLA` y un error del proveedor
- **CUANDO** se agotan los reintentos
- **ENTONCES** el mensaje queda `FALLIDO` con un motivo sin datos sensibles

### Requirement: Recepción de respuestas
El sistema DEBE recibir mensajes por correo (IMAP) y por Telegram (*long polling*), guardarlos como `ENTRANTE` con estado `RECIBIDO` en la conversación del contacto, sin duplicarlos y sin reprocesar los ya leídos.

#### Scenario: Respuesta a un correo enviado
- **DADO** un correo enviado a un contacto registrado
- **CUANDO** el contacto responde
- **ENTONCES** la respuesta se guarda en la misma conversación, asociada por `In-Reply-To` o `References`

#### Scenario: Remitente desconocido
- **DADO** un mensaje entrante de una dirección o chat no registrado
- **CUANDO** el proceso lo recibe
- **ENTONCES** el sistema lo descarta, lo registra en el log y no crea contactos

### Requirement: Conversaciones unificadas
El sistema DEBE agrupar los mensajes de ambos canales en conversaciones por contacto y canal, ordenadas por el último mensaje, y DEBE ofrecer una operación de servicio para leer un hilo y otra para enviar, reutilizables por un agente.

#### Scenario: Ver un hilo
- **DADO** una conversación con mensajes entrantes y salientes
- **CUANDO** un usuario con permiso GET abre la conversación
- **ENTONCES** ve los mensajes en orden cronológico con su dirección, canal y estado

### Requirement: Canales configurados por entorno
El sistema DEBE leer las credenciales de correo y Telegram solo desde `.env`, DEBE deshabilitar un canal si falta su configuración y NO DEBE enviar tokens ni contraseñas al navegador ni escribirlos en logs o auditoría.

#### Scenario: Canal sin configurar
- **DADO** que falta `TELEGRAM_BOT_TOKEN`
- **CUANDO** un usuario abre el módulo
- **ENTONCES** el canal Telegram aparece deshabilitado y no se aceptan envíos por él

### Requirement: Control de acceso
El sistema DEBE proteger todas las rutas del módulo con el pipeline `Auth → Module → RBAC` y verificar el permiso en el backend para cada método HTTP.

#### Scenario: Usuario sin permiso
- **DADO** un usuario sin permiso POST sobre `/mensajeria`
- **CUANDO** intenta enviar un mensaje
- **ENTONCES** el sistema responde 403

### Requirement: Auditoría
El sistema DEBE registrar con `Audit::log` la creación, edición y baja de contactos, la generación y el uso de códigos de vínculo, y el encolado, envío y fallo de mensajes.

#### Scenario: Mensaje encolado
- **DADO** un usuario con permiso que envía un mensaje
- **CUANDO** el sistema lo encola
- **ENTONCES** queda una entrada de auditoría con el usuario, el contacto y el canal, sin el cuerpo completo del mensaje

### Requirement: Canal web para proveedores
El sistema DEBE ofrecer un chat web a usuarios con rol Proveedor vinculados a un contacto, guardando sus mensajes en una conversación continua del canal `WEB`.

#### Scenario: Aislamiento entre proveedores
- **DADO** dos proveedores con sus cuentas vinculadas a contactos distintos
- **CUANDO** el primero consulta el chat
- **ENTONCES** solo recibe los mensajes de su propia conversación

#### Scenario: Proveedor sin vínculo
- **DADO** un usuario Proveedor sin contacto vinculado
- **CUANDO** consulta o escribe en el chat
- **ENTONCES** el sistema responde 403

#### Scenario: Acceso a la bandeja del personal
- **DADO** un usuario con rol Proveedor
- **CUANDO** llama a cualquier ruta de `/api/mensajeria`
- **ENTONCES** el sistema responde 403

### Requirement: Traspaso agente / persona
El sistema DEBE permitir que el personal con permiso PUT tome una conversación web (Atención = PERSONA) o la devuelva al agente, y el agente NO DEBE responder mientras la atienda una persona.

#### Scenario: Persona responde
- **DADO** una conversación web en atención PERSONA
- **CUANDO** el proveedor escribe
- **ENTONCES** el mensaje queda sin respuesta automática del agente

### Requirement: Agente de IA
El sistema DEBE responder los mensajes web con un agente de IA solo si hay un modelo configurado por entorno (`LLM_PROVIDER` = `ollama` u `openrouter`, y `LLM_MODEL`; con `openrouter` también `LLM_API_KEY`), usando un único cliente compatible con la API de OpenAI (`/chat/completions`) para que cambiar de Ollama local a OpenRouter solo requiera cambiar variables de entorno. El agente DEBE usar instrucciones fijas, tratar el texto del proveedor como dato no confiable, no tener herramientas nativas ni poder modificar datos, y no acceder a datos de otros proveedores. La clave NO DEBE enviarse al navegador ni escribirse en logs o auditoría.

#### Scenario: Agente sin configurar
- **DADO** que falta `LLM_PROVIDER` o `LLM_MODEL` (o la clave con `openrouter`)
- **CUANDO** el proveedor escribe
- **ENTONCES** el mensaje se guarda, el agente no responde y el chat indica atención por el equipo

#### Scenario: Cambio de proveedor de IA
- **DADO** un agente funcionando con Ollama local
- **CUANDO** se cambian `LLM_PROVIDER`, `LLM_BASE_URL`, `LLM_MODEL` y `LLM_API_KEY` a OpenRouter
- **ENTONCES** el agente responde con el nuevo modelo sin cambios de código

#### Scenario: Modelo inexistente o caído
- **DADO** que el modelo configurado no existe o el servidor de IA no responde
- **CUANDO** se agotan los reintentos
- **ENTONCES** la conversación pasa a PERSONA y se registra en auditoría

#### Scenario: Falla del agente
- **DADO** que la API del agente falla repetidamente
- **CUANDO** se agotan los reintentos
- **ENTONCES** la conversación pasa a PERSONA y se registra en auditoría

### Requirement: Contexto de pedidos para el agente
El sistema DEBE entregar al agente, como datos del sistema de solo lectura, un resumen sanitizado de los pedidos activos del **propio** proveedor de la conversación (orden, obra, estado, ventana, ETA y situación), para que informe su estado sin inventar, y NO DEBE incluir pedidos de otros proveedores ni observaciones, evidencias o firmas.

#### Scenario: Consulta de estado
- **DADO** un proveedor con una OC "Entregado al transportista"
- **CUANDO** pregunta por ella en el chat
- **ENTONCES** el agente responde con ese estado y no inventa una ETA que no existe

#### Scenario: Pedido ajeno
- **DADO** un proveedor que pregunta por la OC de otro proveedor
- **CUANDO** el agente responde
- **ENTONCES** no dispone de esa información y ofrece derivar al equipo
