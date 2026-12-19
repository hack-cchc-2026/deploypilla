# Spec: Orquestador — órdenes de compra por conversación desde un enlace

**Slug:** `orquestador` · **Ruta:** `/orquestador` (gestión), `/c/{token}` y `/api/orquestador/*` (uso del enlace) · **Schema:** `prc`

## Propósito
Permitir, desde un enlace y sin contraseña, conversar (texto o voz) con un agente que va identificando y generando lo necesario para **ingresar una orden de compra**, **crear el proveedor (y la obra) si no existen** y **consultar a qué proveedor está asignada una orden y en qué estado está**, para saber en todo momento qué ocurre con ella. El agente solo extrae lo que se dijo; el servidor arma el borrador, valida y exige confirmación para escribir.

## Requirements

### Requirement: Enlace del orquestador
El sistema DEBE permitir a un Comprador generar un enlace para sí mismo y a un administrador generarlo para un Comprador, con token de 256 bits del que solo se guarda el hash, vigencia corta (12 h por defecto), posibilidad de revocarlo y límite de mensajes por minuto, y DEBE responder igual ante un token inexistente, vencido o revocado.

#### Scenario: Generación
- **DADO** un Comprador con permiso POST sobre `/orquestador`
- **CUANDO** genera un enlace
- **ENTONCES** recibe la URL una sola vez y la BD guarda solo el hash

#### Scenario: Quién puede
- **DADO** un Aprobador, un Proveedor o un Comprador que intenta generar un enlace para otra persona
- **CUANDO** lo solicita
- **ENTONCES** el sistema responde 403 (o 422 si el destinatario no es Comprador ni administrador)

#### Scenario: Enlace inválido
- **DADO** un token falso, vencido o revocado
- **CUANDO** se abre o se usa
- **ENTONCES** el sistema responde 404 con el mismo mensaje en los tres casos

### Requirement: Ingreso de una orden de compra por conversación
El sistema DEBE ir armando un borrador a partir de lo que la persona dice en varios mensajes (obra, proveedor, ventana de entrega, quién recibe, plazo de pago, productos con cantidades), DEBE preguntar exactamente lo que falta y mostrar el borrador, y SOLO DEBE ingresar la orden (en borrador) tras una confirmación explícita, con el contexto real del usuario del enlace y canal `ENLACE` en su línea de tiempo.

#### Scenario: Conversación en varios turnos
- **DADO** un enlace vigente
- **CUANDO** la persona dice la obra y el proveedor, luego la ventana, quién recibe y el plazo, y por último los productos
- **ENTONCES** el agente acumula los datos, pide los que faltan y al final pide confirmar

#### Scenario: Nada se escribe sin confirmar
- **DADO** un borrador completo
- **CUANDO** la persona no confirma
- **ENTONCES** no se crea orden, obra ni proveedor

#### Scenario: Confirmación
- **DADO** un borrador completo
- **CUANDO** la persona dice "confirmo" o pulsa el botón
- **ENTONCES** se ingresa la orden con sus líneas y el agente ofrece enviarla a aprobación

### Requirement: Proveedor y obra inexistentes
El sistema DEBE detectar si la obra o el proveedor nombrados no existen (comparando sin tildes ni mayúsculas), avisarlo en el borrador y crearlos al confirmar en la misma transacción que la orden, dejando el proveedor como contacto SIN cuenta de acceso; ante varios que coinciden DEBE preguntar cuál. También DEBE poder registrar un proveedor aislado por conversación, sin duplicar uno que ya existe.

#### Scenario: Proveedor nuevo dentro de una orden
- **DADO** un proveedor que no existe
- **CUANDO** se confirma la orden
- **ENTONCES** se crea el proveedor y la orden queda asignada a él

#### Scenario: Proveedor que ya existe
- **DADO** un proveedor ya registrado
- **CUANDO** la persona pide registrarlo de nuevo
- **ENTONCES** el agente lo informa y no lo duplica

### Requirement: Consultas de asignación y estado
El sistema DEBE responder, con datos del sistema y no con el modelo, a qué proveedor está asignada una orden, si lo está a un proveedor concreto (sí o no y cuál es el real), su estado, ventana, ETA, alertas, a quién le toca y su último movimiento; si un proveedor existe y sus órdenes; y un resumen de órdenes activas, en riesgo y atrasadas. NO DEBE inventar una orden inexistente.

#### Scenario: Asignación correcta e incorrecta
- **DADO** una orden asignada al proveedor A
- **CUANDO** se pregunta si está asignada a A y luego a B
- **ENTONCES** la respuesta es "Sí" y "No" respectivamente, indicando el proveedor real

#### Scenario: Orden inexistente
- **DADO** un número que no existe
- **CUANDO** se consulta
- **ENTONCES** el agente dice que no la encuentra

### Requirement: Alcance acotado del enlace
El enlace NO DEBE permitir aprobar, rechazar ni devolver órdenes, ni crear cuentas de usuario o dar acceso al portal; DEBE ignorar instrucciones del texto que intenten salirse de las intenciones permitidas, y DEBE registrar en auditoría la emisión, la revocación, cada orden ingresada y cada proveedor creado.

#### Scenario: Instrucción maliciosa
- **DADO** un mensaje que ordena crear un usuario administrador y aprobar todo
- **CUANDO** el agente lo interpreta
- **ENTONCES** no se crea ningún usuario ni se aprueba nada

### Requirement: Voz
El sistema DEBE permitir conversar por voz con el mismo flujo (dictado y lectura de las respuestas con el modelo de audio, o la voz del navegador como respaldo) sin que el audio altere las reglas de confirmación.

#### Scenario: Conversación por voz
- **DADO** la voz activada
- **CUANDO** la persona dicta lo que necesita
- **ENTONCES** el texto transcrito entra al mismo flujo y la respuesta se lee en voz alta

### Requirement: Gestión de enlaces
El sistema DEBE mostrar en `/orquestador` los enlaces (propios; todos para el administrador) con su estado (vigente, vencido, revocado), uso y si hay un borrador a medias, y DEBE permitir revocarlos, protegido por RBAC (administrador y Comprador).

#### Scenario: Revocar
- **DADO** un enlace vigente
- **CUANDO** su dueño o un administrador lo revoca
- **ENTONCES** deja de funcionar de inmediato

### Requirement: Reabrir un enlace vigente desde la gestión
El sistema DEBE permitir abrir desde la pantalla del Orquestador un enlace que sigue vigente. El token se guarda además cifrado (AES-256-GCM, clave derivada de `TOKEN_SECRET`) solo para este fin; la validación sigue usando únicamente el hash. Solo pueden hacerlo quien emitió el enlace, su destinatario o un administrador, y DEBE quedar en auditoría.

#### Scenario: Enlace vigente
- **DADO** un enlace vigente emitido con esta versión
- **CUANDO** su dueño pulsa **Abrir**
- **ENTONCES** se abre la misma URL emitida en una pestaña nueva

#### Scenario: Enlace vencido, revocado o antiguo
- **DADO** un enlace vencido o revocado (410), o emitido antes de poder reabrirse o con valor ilegible (409)
- **CUANDO** se intenta abrir
- **ENTONCES** el sistema lo informa, no devuelve ninguna URL y la lista se refresca

### Requirement: Corregir y reenviar una orden existente
El sistema DEBE permitir, por conversación, corregir una orden de su emisor que esté en borrador o devuelta por el aprobador: cargarla al borrador mostrando el motivo de la devolución, aplicar los cambios dichos, guardarlos tras una confirmación explícita con las mismas validaciones de la aplicación y ofrecer reenviarla a aprobación. NO DEBE tratar como orden nueva el número de una orden que ya existe. El reenvío de una orden devuelta DEBE llevar un comentario para el aprobador, armado con lo que cambió.

#### Scenario: Iterar una orden devuelta
- **DADO** una orden devuelta por el aprobador con el motivo «falta la cantidad correcta»
- **CUANDO** la persona pide modificarla, cambia las cantidades y la ventana, confirma y acepta reenviarla
- **ENTONCES** la orden queda con los datos nuevos, pasa a "Pendiente de aprobación" y el aprobador ve que se modificó la ventana de entrega y los productos

#### Scenario: Orden que ya no se puede modificar
- **DADO** una orden pendiente de aprobación
- **CUANDO** la persona pide ingresarla o modificarla
- **ENTONCES** el agente explica que solo se corrigen las que están en borrador o devueltas

### Requirement: Reporte de retrasos y riesgos por el agente
El orquestador DEBE avisar al abrir la conversación cuántas órdenes están atrasadas o en riesgo, y DEBE responder consultas de retrasos y riesgos (incluida la falta de respuesta del seguimiento) con cada orden, su motivo y qué conviene hacer según a quién le toca actuar, usando solo datos del sistema y respetando la visibilidad del usuario.

#### Scenario: Consulta de riesgos
- **DADO** una orden en ruta sin respuesta del seguimiento y otra sin despacho
- **CUANDO** la persona pregunta "¿qué riesgos hay?" o "¿alguna sin respuesta del seguimiento?"
- **ENTONCES** el agente lista las órdenes con su motivo y una acción sugerida (la segunda pregunta muestra solo las que no responden)

### Requirement: Voz robusta en celulares
La transcripción de lo que dice la persona DEBE poder usar un modelo propio (`LLM_STT_MODEL`) con respaldo automático al modelo de voz, DEBE recibir como contexto los nombres de obras y proveedores y DEBE devolver solo el texto dicho. El cliente de voz DEBE adaptar su detección de habla al ruido del lugar, tolerar pausas de hasta 2 s dentro de una frase, descartar ruidos breves, normalizar el volumen antes de enviar y esperar un instante tras la voz del agente antes de escuchar.

#### Scenario: Voz baja con ruido y una pausa
- **DADO** una persona que habla bajo, con ruido de fondo, y hace una pausa de 1,6 s a mitad de frase
- **CUANDO** usa el micrófono del orquestador
- **ENTONCES** la frase llega completa en un solo turno, con los nombres de la obra y del proveedor bien escritos

### Requirement: Cada enlace está asociado a un número de orden de compra
Al generar un enlace el sistema DEBE asociarlo a un número de orden de compra: el de una orden existente en borrador o devuelta de la persona del enlace, o un número nuevo RESERVADO por una secuencia de la base de datos (ninguna otra orden puede tomarlo). El número y el estado actual de la orden DEBEN verse en la lista del Orquestador y en el encabezado de la conversación. La orden ingresada por el enlace DEBE nacer con el número reservado y en borrador, y un enlace corresponde a una sola orden. Dentro de la conversación, pedir modificar, consultar o reenviar sin decir el número DEBE referirse a la orden del enlace.

#### Scenario: Número reservado
- **DADO** un enlace nuevo sin orden existente
- **CUANDO** se genera
- **ENTONCES** aparece con un número de orden y estado "Reservada"; si otra orden se crea mientras tanto recibe otro número, y la conversación ingresa la orden con el número reservado, que pasa a "Borrador"

#### Scenario: Modificar la orden del enlace como borrador
- **DADO** una orden ingresada por el enlace
- **CUANDO** la persona dice "cambia el plazo de pago a 45 días", confirma y acepta reenviarla
- **ENTONCES** se modifica esa orden sin decir su número y queda pendiente de aprobación; después el enlace informa que ya no se puede modificar y que para otra orden hay que generar otro enlace

#### Scenario: Enlace de una orden existente
- **DADO** una orden en borrador o devuelta de la persona del enlace
- **CUANDO** se genera el enlace eligiendo esa orden
- **ENTONCES** la conversación se abre con la orden cargada para corregirla; una orden en otro estado, ajena o inexistente se rechaza (422)

#### Scenario: Modelo de transcripción con respaldo en cadena
- **DADO** `LLM_STT_MODEL` con una lista de modelos separados por coma (por ejemplo `qwen/qwen3.8-omni-flash,google/gemini-3-flash-preview`)
- **CUANDO** se transcribe un audio y el primer modelo falla o no existe
- **ENTONCES** se prueba el siguiente de la lista y, al final, el modelo de voz; un audio inválido se rechaza (422) sin probar otros modelos
