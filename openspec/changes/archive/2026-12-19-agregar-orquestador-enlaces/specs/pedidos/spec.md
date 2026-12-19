# Spec (delta): Pedidos — orquestador por enlace

## ADDED Requirements

### Requirement: Enlace de acción temporal
El sistema DEBE permitir generar un enlace sin contraseña para UNA persona y UN pedido, con token de 256 bits del que solo se guarda el hash, vigencia limitada (48 h por defecto) y posibilidad de revocarlo. Cada persona DEBE poder generarse el suyo; el Comprador y el administrador DEBEN poder generarlo para la persona responsable. El destinatario DEBE tener un rol operativo (bodega, transportista o recepción) sobre ese pedido.

#### Scenario: Generación para otra persona
- **DADO** un Comprador y un pedido con proveedor y recepcionista
- **CUANDO** genera un enlace para el proveedor
- **ENTONCES** recibe la URL una sola vez y la BD guarda solo el hash

#### Scenario: Destinatario inválido
- **DADO** un pedido
- **CUANDO** se intenta generar un enlace para un Aprobador, para un proveedor ajeno o para otro usuario sin ser Comprador
- **ENTONCES** el sistema responde 422 o 403 y no genera nada

### Requirement: Página del enlace según el estado
El sistema DEBE servir sin sesión una página móvil que muestre el pedido y adapte la interacción: **CHECK** (botón de check) cuando todos los pasos disponibles no necesitan datos, **CHAT** (texto y voz) cuando algún paso necesita ETA, cantidades, motivo o evidencia, **CONSULTA** cuando a la persona no le toca actuar y **FINAL** cuando el pedido está cerrado.

#### Scenario: Paso simple
- **DADO** una OC aprobada y el enlace de su proveedor
- **CUANDO** abre la página
- **ENTONCES** ve un único botón "Iniciar revisión de stock" y, al confirmarlo con doble toque, el pedido avanza

#### Scenario: Paso con datos
- **DADO** una OC entregada al transportista y el enlace del repartidor
- **CUANDO** abre la página
- **ENTONCES** ve el chat y se le pide la hora de llegada

### Requirement: Chat de texto y de voz que propone
El sistema DEBE permitir consultar el estado con una respuesta armada solo con datos del sistema, y DEBE interpretar mensajes escritos o dictados como una PROPUESTA validada que la persona confirma con un botón o diciendo "confirmo"; NUNCA DEBE ejecutar sin confirmación. El diálogo DEBE admitir varios turnos para completar datos faltantes.

#### Scenario: Diálogo para completar datos
- **DADO** el enlace de un repartidor con una ETA fuera de la ventana
- **CUANDO** dice "llego mañana a las 15:00" y luego "hay tráfico por obras"
- **ENTONCES** el asistente primero pide el motivo y luego propone el cambio, que se registra solo al confirmar

#### Scenario: Consulta
- **DADO** cualquier enlace vigente
- **CUANDO** la persona pregunta cómo va el pedido
- **ENTONCES** recibe estado, ventana, ETA, alertas y a quién le toca, sin que el modelo invente datos

### Requirement: Mismas reglas y registro que la aplicación
El sistema DEBE ejecutar los pasos del enlace con el contexto real del usuario del enlace (roles y visibilidad), aplicar las mismas validaciones y registrar el evento inmutable con canal `ENLACE` (check), `AGENTE_IA` (propuesta confirmada por texto) o `VOZ` (por voz), a nombre de esa persona, con auditoría. El botón de check NO DEBE aceptar pasos que necesiten datos.

#### Scenario: Check con paso que exige datos
- **DADO** un paso que exige ETA
- **CUANDO** se intenta ejecutar como check
- **ENTONCES** el sistema responde 422 y no cambia el estado

#### Scenario: Aprobar por enlace
- **DADO** una OC pendiente de aprobación
- **CUANDO** se genera un enlace para un Aprobador
- **ENTONCES** el sistema lo rechaza: aprobar exige iniciar sesión

### Requirement: Enlace inválido, vencido o abusado
El sistema DEBE responder igual ante un token inexistente, vencido o revocado (sin revelar cuál), DEBE limitar los mensajes de chat por minuto y enlace, y DEBE servir la página con cabeceras que eviten caché, filtración por Referer e indexación.

#### Scenario: Enlace vencido
- **DADO** un enlace vencido
- **CUANDO** se abre o se usa
- **ENTONCES** el sistema responde 404 con el mismo mensaje que un token falso

#### Scenario: Exceso de mensajes
- **DADO** un enlace
- **CUANDO** se envían más mensajes de chat que el límite por minuto
- **ENTONCES** el sistema responde 429
