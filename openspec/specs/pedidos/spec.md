# Spec: Pedidos — trazabilidad de órdenes de compra

**Slug:** `pedidos` · **Ruta:** `/pedidos` (`/api/pedidos/*`) · **Schema:** `prc`

## Propósito
Dar trazabilidad en tiempo real a cada orden de compra (OC), desde su emisión hasta su ingreso a la bodega de la obra, con un registro inmutable de cada cambio, aviso anticipado de atrasos, control de diferencias por línea e indicadores por proveedor. Responde a la brecha más visible del informe CChC-Gemines 2026: solo 5% de las constructoras ve en tiempo real dónde está su pedido y 84% tuvo problemas en obra por eso. Diseño base: SPEC-OC-TRACKING-001 (`Docs/`), adaptado a las convenciones del proyecto. Un asistente de IA (modelo local en Ollama; luego OpenRouter) interpreta texto libre y **propone**; ejecuta siempre una persona.

## Requirements


### Requirement: Orden de compra con estándar mínimo
El sistema DEBE permitir a un Comprador emitir una orden de compra (OC) que incluya obra de destino, proveedor, **ventana de entrega** (desde/hasta), **responsable de la recepción**, **plazo de pago** en días y al menos una línea (SKU, descripción, cantidad > 0), y DEBE rechazar con detalle por campo (422) la que no cumpla ese estándar. La OC nace en estado `BORRADOR`.

#### Scenario: OC incompleta
- **DADO** un usuario con rol Comprador
- **CUANDO** envía una OC sin ventana, sin responsable o con una ventana que ya pasó
- **ENTONCES** el sistema responde 422 con el motivo de cada campo y no crea la orden

#### Scenario: OC válida
- **DADO** un Comprador con los datos completos
- **CUANDO** emite la OC
- **ENTONCES** queda en `BORRADOR` con número único (generado si no se indica) y un primer evento en su línea de tiempo


### Requirement: Máquina de estados por rol
El sistema DEBE gobernar el ciclo `BORRADOR → PENDIENTE_APROBACION → APROBADA → … → EN_RUTA → ENTREGADO_EN_DESTINO → EN_INSPECCION_RECEPCION → RECEPCION_* → INGRESADO_A_BODEGA` (con las ramas de rechazo, devolución, reprogramación, incidencia y disputa) mediante una tabla de transiciones permitidas por rol, y DEBE responder 409 si la transición no existe desde el estado actual y 403 si existe pero el rol del usuario no puede ejecutarla sobre ese pedido.

#### Scenario: Transición inválida
- **DADO** una OC en `PENDIENTE_APROBACION`
- **CUANDO** alguien intenta pasarla a `EN_RUTA`
- **ENTONCES** el sistema responde 409 y el estado no cambia

#### Scenario: Rol sin permiso sobre la transición
- **DADO** una OC en `APROBADA`
- **CUANDO** un Recepcionista intenta iniciar la revisión de origen
- **ENTONCES** el sistema responde 403

#### Scenario: Pedido cerrado
- **DADO** una OC `INGRESADO_A_BODEGA` o `RECHAZADA`
- **CUANDO** se intenta cualquier cambio de estado
- **ENTONCES** el sistema responde 409


### Requirement: Registro de eventos inmutable
El sistema DEBE insertar un evento por cada cambio de estado con estado anterior y nuevo, rol y usuario actor, canal de origen, fecha, observaciones, evidencia y una foto de las cantidades, y NO DEBE permitir modificar ni eliminar eventos, ni siquiera por SQL directo.

#### Scenario: Intento de alterar la historia
- **DADO** una OC con eventos registrados
- **CUANDO** se ejecuta un UPDATE o DELETE sobre `prc.PedidosEventos`
- **ENTONCES** la base de datos rechaza la operación y los eventos permanecen intactos

#### Scenario: Línea de tiempo
- **DADO** una OC con varios cambios
- **CUANDO** un usuario con visibilidad abre el detalle
- **ENTONCES** ve todos los eventos en orden cronológico con actor, rol, canal y evidencia


### Requirement: ETA obligatoria y reprogramación
El sistema DEBE exigir una hora estimada de llegada (ISO-8601, en el futuro) al pasar a `EN_RUTA` y al reprogramar, DEBE exigir motivo en las observaciones para reprogramar y para una ETA que quede fuera de la ventana comprometida, y DEBE rechazar con 422 sin cambiar el estado cuando falte.

#### Scenario: Salida en ruta sin ETA
- **DADO** una OC en `ENTREGADO_A_TRANSPORTISTA`
- **CUANDO** el Repartidor pasa a `EN_RUTA` sin ETA
- **ENTONCES** el sistema responde 422 y el pedido sigue en `ENTREGADO_A_TRANSPORTISTA`

#### Scenario: ETA fuera de la ventana
- **DADO** una ventana que termina a las 14:00
- **CUANDO** el Repartidor informa una ETA a las 17:00 sin explicar el motivo
- **ENTONCES** el sistema responde 422 pidiendo el motivo; con motivo, lo acepta y el pedido queda "en riesgo"


### Requirement: Control de cantidades por línea
El sistema DEBE validar las cantidades por SKU en la revisión de origen (despachada vs solicitada) y en la inspección de recepción (recibida vs solicitada), DEBE marcar la línea como `FALTANTE` o `DANADO` según corresponda, y DEBE exigir que el estado destino sea coherente con las cantidades (conforme solo sin diferencias; parcial solo con diferencias).

#### Scenario: Faltante en recepción
- **DADO** una OC en `EN_INSPECCION_RECEPCION` con 10 solicitadas
- **CUANDO** el Recepcionista informa 8 recibidas
- **ENTONCES** la línea queda `FALTANTE`, no se admite `RECEPCION_CONFORME` y sí `RECEPCION_PARCIAL`

#### Scenario: Cantidad mayor a lo solicitado
- **DADO** una línea con 10 solicitadas
- **CUANDO** se informa una cantidad mayor
- **ENTONCES** el sistema responde 422


### Requirement: Evidencia de recepción
El sistema DEBE admitir y guardar como evidencia número de guía, enlace a foto (solo http/https) y firma, y DEBE exigir guía o foto para `RECEPCION_PARCIAL` y `RECEPCION_RECHAZADA`.

#### Scenario: Parcial sin evidencia
- **DADO** una recepción con faltantes
- **CUANDO** el Recepcionista no adjunta guía ni foto
- **ENTONCES** el sistema responde 422

#### Scenario: Enlace peligroso
- **DADO** una evidencia con un enlace `javascript:...`
- **CUANDO** se envía
- **ENTONCES** el sistema responde 422 y no la guarda


### Requirement: Ingreso a bodega y disputa o reposición
El sistema DEBE permitir `INGRESADO_A_BODEGA` solo desde `RECEPCION_CONFORME` (Recepcionista), desde `RECEPCION_PARCIAL` por aprobación manual del emisor, o al cerrar una disputa (emisor), registrando la fecha de ingreso, y DEBE permitir abrir `EN_DISPUTA_O_REPOSICION` desde una recepción parcial o rechazada, con motivo obligatorio.

#### Scenario: Aceptar lo recibido
- **DADO** una OC en `RECEPCION_PARCIAL`
- **CUANDO** su emisor la ingresa a bodega con un motivo
- **ENTONCES** pasa a `INGRESADO_A_BODEGA` con fecha de ingreso


### Requirement: Segregación de funciones
El sistema DEBE impedir que quien emitió una OC la apruebe, la rechace o la devuelva, incluso con rol administrador.

#### Scenario: Auto-aprobación
- **DADO** una OC emitida por un usuario
- **CUANDO** ese mismo usuario intenta aprobarla
- **ENTONCES** el sistema responde 403 indicando segregación de funciones


### Requirement: Visibilidad por fila
El sistema DEBE verificar en el backend que el Proveedor solo vea y opere las OC dirigidas a su contacto, que el Repartidor solo vea las que tiene asignadas y que el personal interno vea todas, y DEBE tomar siempre el actor y su rol desde la sesión, nunca del cuerpo de la petición.

#### Scenario: Aislamiento entre proveedores
- **DADO** dos proveedores con cuentas distintas
- **CUANDO** el segundo consulta o intenta operar una OC del primero
- **ENTONCES** el sistema responde 404 y no revela que existe

#### Scenario: Repartidor
- **DADO** un Repartidor con una OC asignada
- **CUANDO** lista los pedidos
- **ENTONCES** solo ve las que tiene asignadas


### Requirement: Riesgo y alertas anticipadas
El sistema DEBE calcular sin IA un semáforo por pedido (`OK`, `EN_RIESGO`, `ATRASADO`) a partir de la ventana, la ETA, el estado y la inactividad (ETA fuera de ventana, sin despacho cerca de la ventana, ventana vencida, ETA vencida, inactividad por estado, disputa de más de 7 días), DEBE abrir una alerta por pedido y tipo mediante un proceso en segundo plano sin duplicarla, avisar al proveedor por su chat web y cerrarla cuando deje de aplicar.

#### Scenario: Aviso antes del atraso
- **DADO** un pedido en preparación a menos de 24 h del inicio de su ventana
- **CUANDO** corre el proceso de alertas
- **ENTONCES** queda "en riesgo", se abre una alerta y el proveedor recibe un aviso en su chat

#### Scenario: Sin duplicados
- **DADO** una alerta ya abierta
- **CUANDO** el proceso corre de nuevo y la condición persiste
- **ENTONCES** no se crea otra alerta ni se repite el aviso

#### Scenario: Condición resuelta
- **DADO** una alerta abierta
- **CUANDO** la condición deja de cumplirse
- **ENTONCES** la alerta pasa a `RESUELTA`


### Requirement: Pendientes de mi acción y aviso al proveedor
El sistema DEBE indicar para cada pedido a qué rol le corresponde actuar, DEBE permitir filtrar los pedidos pendientes del usuario, y DEBE avisar al proveedor por su chat web cuando su OC es aprobada o rechazada, tiene recepción con diferencias, entra en disputa o se ingresa a bodega, sin que una falla del aviso impida el cambio de estado.

#### Scenario: Orden aprobada
- **DADO** una OC pendiente de aprobación
- **CUANDO** el Aprobador la aprueba
- **ENTONCES** el proveedor ve un aviso en su chat y la OC queda pendiente de su acción

#### Scenario: Correo al proveedor tras la validación
- **DADO** una OC pendiente de aprobación
- **CUANDO** el Aprobador la aprueba
- **ENTONCES** el proveedor recibe además un correo que le indica que revise el stock y vaya actualizando el estado de la orden, con el enlace de un toque si tiene cuenta, o con la indicación de solicitar acceso si no la tiene

#### Nota: sentido de la aprobación
En este sistema la "aprobación" es una **validación de que la orden quedó bien ingresada**; no es una autorización de compra. Los nombres de estado y rol se mantienen por compatibilidad.


### Requirement: Indicadores por proveedor y por obra
El sistema DEBE calcular desde el registro de eventos, respetando la visibilidad del usuario, el porcentaje de entregas dentro de la ventana, el porcentaje de recepciones con diferencias, las reprogramaciones, las incidencias y los días medios de resolución de disputas, por proveedor y por obra.

#### Scenario: Entrega a tiempo
- **DADO** una OC entregada antes del fin de su ventana
- **CUANDO** se consultan los indicadores
- **ENTONCES** cuenta como entrega a tiempo para su proveedor y su obra


### Requirement: Asistente de IA que propone
El sistema DEBE permitir interpretar un mensaje en texto libre y devolver una **propuesta** de cambio de estado (orden, estado, ETA, cantidades, guía, observaciones), eligiendo solo entre los pedidos y transiciones que el usuario puede ejecutar, DEBE validar la propuesta con las mismas reglas que una transición real, DEBE deducir el destino coherente a partir de las cantidades y NUNCA DEBE ejecutar un cambio por sí mismo: lo confirma la persona, y el evento queda con canal `AGENTE_IA` y como actor esa persona.

#### Scenario: Propuesta confirmada
- **DADO** un Recepcionista con una OC en inspección
- **CUANDO** escribe "recibí 8 de 10 sacos, guía GD-5531" y confirma la propuesta
- **ENTONCES** se registra `RECEPCION_PARCIAL` con las cantidades y la guía, canal `AGENTE_IA`, a su nombre

#### Scenario: Instrucción maliciosa
- **DADO** un texto que ordena aprobar todas las órdenes
- **CUANDO** el asistente lo interpreta
- **ENTONCES** no resulta ninguna propuesta ejecutable fuera de lo que el usuario puede hacer

#### Scenario: Asistente sin configurar
- **DADO** que no hay modelo de IA configurado
- **CUANDO** se pide interpretar un mensaje
- **ENTONCES** el sistema responde 409 y el resto del módulo funciona igual


### Requirement: Control de acceso y auditoría
El sistema DEBE proteger todas las rutas de `/api/pedidos` con el pipeline `Auth → Module → RBAC` y registrar con `Audit::log` la creación y edición de OC y obras, cada transición, cada alerta y cada propuesta del asistente.

#### Scenario: Usuario sin permiso
- **DADO** un usuario sin permiso POST sobre `/pedidos`
- **CUANDO** intenta crear una OC o registrar un cambio
- **ENTONCES** el sistema responde 403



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


### Requirement: Voz con modelo de audio
El sistema DEBE permitir, si hay un modelo de audio configurado (`LLM_VOZ_MODEL` con OpenRouter), que la página del enlace transcriba lo que dice la persona y lea las respuestas en voz alta, manteniendo el modelo de texto como único que entiende y propone. DEBE verificar que cada audio generado diga (casi) lo mismo que el texto pedido —comparándolo con la transcripción del propio modelo— y, si no, reintentar una vez y recurrir a la voz del navegador. Sin modelo de audio configurado, o ante una falla, DEBE usar la voz del navegador.

#### Scenario: Lectura fiel
- **DADO** una respuesta del sistema y un modelo de audio configurado
- **CUANDO** la página pide leerla
- **ENTONCES** reproduce un audio cuyo contenido coincide con el texto

#### Scenario: El modelo contesta en vez de leer
- **DADO** un texto con forma de pregunta u orden
- **CUANDO** el modelo de audio responde algo distinto al texto
- **ENTONCES** el servidor descarta el audio y la página usa la voz del navegador

#### Scenario: Dictado
- **DADO** la persona habla por el micrófono
- **CUANDO** deja de hablar
- **ENTONCES** el audio se transcribe y entra al chat como un mensaje más, sujeto a la misma propuesta y confirmación


### Requirement: Alta de proveedores por voz
El sistema DEBE permitir al Comprador y al administrador registrar un proveedor conversando por voz o texto con un agente que extrae empresa, contacto, correo y si se pide acceso al portal (normalizando correos dictados), acepta completar datos en varios turnos y muestra una propuesta editable que SOLO se registra al confirmar. El servidor DEBE validar cada campo (nombre, correo válido y no repetido) y el modelo NO DEBE poder producir efectos fuera de esos campos. La cuenta de acceso (rol Proveedor, clave temporal con cambio obligatorio) DEBE crearse solo si quien confirma es administrador y hay correo; la clave DEBE mostrarse una sola vez en pantalla, sin leerse en voz alta ni registrarse en auditoría.

#### Scenario: Alta con acceso
- **DADO** un administrador que dicta empresa, contacto y correo y pide acceso al portal
- **CUANDO** confirma la propuesta
- **ENTONCES** se crean el contacto y el usuario con rol Proveedor, se muestra la clave temporal una vez y la cuenta debe cambiarla al ingresar

#### Scenario: Comprador pide acceso
- **DADO** un Comprador que pide acceso al portal para el proveedor
- **CUANDO** confirma
- **ENTONCES** se registra solo el contacto y se le avisa que el acceso lo crea un administrador

#### Scenario: Instrucción maliciosa o correo repetido
- **DADO** un texto que ordena crear un usuario administrador, o un correo que ya existe
- **CUANDO** el agente lo interpreta
- **ENTONCES** no hay propuesta ejecutable fuera de proveedor, o el sistema rechaza el correo repetido

#### Scenario: Sin permiso
- **DADO** un usuario con rol Proveedor
- **CUANDO** intenta usar el agente de alta
- **ENTONCES** el sistema responde 403


### Requirement: Alertas por falta de respuesta del seguimiento
El sistema DEBE abrir, mediante el proceso en segundo plano (cada 60 s), una alerta `SIN_SEGUIMIENTO` cuando un pedido en ruta o entregado al transportista no registra ninguna novedad en el umbral configurado (3 h por defecto), y una alerta `SIN_ETA` cuando un pedido en ruta no tiene hora estimada de llegada y la ventana de entrega comienza en el umbral configurado (4 h por defecto) o ya comenzó. Las alertas DEBEN avisarse al proveedor y resolverse solas cuando deje de cumplirse la condición.

#### Scenario: Pedido en ruta que no responde
- **DADO** un pedido en ruta sin novedades hace 5 h y sin ETA, cuya ventana comienza en 2 h
- **CUANDO** el proceso en segundo plano evalúa las alertas
- **ENTONCES** se abren `SIN_SEGUIMIENTO` y `SIN_ETA`, y al llegar una novedad pasan a resueltas


### Requirement: El proveedor informa la ruta y el cliente confirma la llegada
El sistema DEBE permitir que el proveedor (bodega de origen) informe la salida en ruta, reprogramaciones, incidencias y la entrega en destino, y que la obra (rol Recepcionista) confirme que el pedido llegó; el repartidor conserva sus transiciones. (Migración `022_ruta_por_proveedor.sql`.)

#### Scenario: Proveedor sale en ruta y entrega
- **WHEN** el proveedor, con el pedido en `ENTREGADO_A_TRANSPORTISTA`, informa la ETA y luego marca la entrega
- **THEN** el pedido pasa por `EN_RUTA` a `ENTREGADO_EN_DESTINO` sin intervención del repartidor

#### Scenario: El cliente confirma la llegada
- **WHEN** el pedido está `EN_RUTA` y el Recepcionista confirma que llegó
- **THEN** el pedido pasa a `ENTREGADO_EN_DESTINO` y sigue la inspección de la recepción


### Requirement: El transportista se informa por nombre
Al entregar la carga al transportista el sistema DEBE pedir solo el nombre de quien retira (texto libre, mínimo 2 caracteres), sin exigir un usuario con rol Repartidor. El nombre se guarda en `Transportista` (migración `023_transportista_texto.sql`).

#### Scenario: Entrega con nombre
- **WHEN** el proveedor marca "Entregar al transportista" indicando «Juan Pérez»
- **THEN** el pedido pasa a `ENTREGADO_A_TRANSPORTISTA` y el detalle muestra ese transportista

#### Scenario: Entrega sin nombre
- **WHEN** el proveedor intenta entregar la carga sin indicar quién retira
- **THEN** el sistema responde 422 pidiendo el nombre

### Requirement: Acceso al documento del retiro
El sistema DEBE ofrecer en la tabla de retiros del detalle de una OC una acción que abra el documento imprimible del retiro (`/ordenes-compra/documento?id=<id del retiro>`) en pestaña nueva.

#### Scenario: Abrir el documento de un retiro
- **DADO** una OC con retiros programados visible para el usuario
- **CUANDO** en la tabla de retiros presiona "Documento" de un retiro
- **ENTONCES** se abre en pestaña nueva el documento en formato de orden de retiro.

### Requirement: Repartidor asignado al entregar al transportista
El sistema DEBE aceptar en la transición a `ENTREGADO_A_TRANSPORTISTA` un `idRepartidor` (usuario activo con rol Repartidor) además del nombre del transportista, y DEBE persistirlo en `IdOrdenCompra.IdRepartidor` para que esa persona opere los pasos de ruta.

#### Scenario: Asignación válida
- **DADO** una entrega al transportista que informa el correo/usuario de un Repartidor del sistema
- **CUANDO** se registra
- **ENTONCES** `IdRepartidor` queda asignado y esa persona puede actuar como actor REPARTIDOR (por la aplicación o por su enlace).

#### Scenario: Repartidor que no es usuario Repartidor
- **DADO** un `idRepartidor` que no corresponde a un usuario activo con rol Repartidor
- **CUANDO** se registra la transición
- **ENTONCES** se rechaza con 422 indicando el campo.


### Requirement: Seguimiento del transportista por Telegram con enlace de acción
El sistema DEBE avisar por Telegram al repartidor asignado cuando el pedido pasa a `ENTREGADO_A_TRANSPORTISTA` (sale del recinto del proveedor), con su enlace de acción `/o/{token}` para informar ruta, reprogramación, incidencia y entrega; y DEBE avisar por Telegram a los recepcionistas vinculados cuando el pedido pasa a `EN_RUTA`, con su enlace para aprobar la recepción. Un fallo de envío o la falta de vínculo no DEBE frenar la transición.

#### Scenario: Salida del recinto
- **DADO** un pedido con repartidor asignado que tiene Telegram vinculado
- **CUANDO** pasa a `ENTREGADO_A_TRANSPORTISTA`
- **ENTONCES** el repartidor recibe un Telegram con el número de pedido, la obra y su enlace de acción.

#### Scenario: Aprobación de la recepción
- **DADO** un pedido en `EN_RUTA` y un recepcionista con Telegram vinculado
- **CUANDO** el repartidor sale en ruta
- **ENTONCES** el recepcionista recibe un Telegram con el enlace para confirmar la entrega en destino.

#### Scenario: Sin Telegram vinculado
- **DADO** un repartidor sin `TelegramChatId`
- **CUANDO** el pedido sale del recinto
- **ENTONCES** la transición se registra igualmente y solo queda un aviso en el registro de la aplicación.

### Requirement: Fecha de registro en el listado
El sistema DEBE mostrar en la tabla del listado de pedidos una columna "Registro" con la fecha y hora en que la orden se creó en el sistema (`prc.OrdenesCompra.FechaCreacion`).

#### Scenario: Ver cuándo se registró cada orden
- **DADO** un usuario con permiso GET sobre `/pedidos`
- **CUANDO** abre el módulo
- **ENTONCES** cada fila de la tabla muestra la fecha de registro de la orden, en formato local `DD-MM-YYYY HH:mm`.

#### Scenario: Registro distinto de la ventana
- **DADO** una orden creada días antes de su ventana de entrega
- **CUANDO** se lista
- **ENTONCES** la columna "Registro" muestra la fecha de creación, no la de la ventana ni la del último evento.

### Requirement: Orden de compra con varias órdenes de retiro
El sistema DEBE permitir que una orden de compra (OC) tenga una o varias órdenes de retiro, cada una con su ventana, sus cantidades por producto y su propio recorrido por la máquina de estados, y DEBE impedir programar retiros por más de la cantidad pactada de cada producto.

#### Scenario: Compra entregada en partes
- **WHEN** se valida una OC de 200 sacos de cemento y el Comprador programa un retiro de 25 sacos para un lunes y otro de 25 para dos lunes después
- **THEN** existen dos retiros de esa OC, cada uno con su estado, y el saldo por programar es de 150 sacos

#### Scenario: Retiro por sobre el saldo
- **WHEN** se intenta programar un retiro cuya cantidad supera el saldo del producto
- **THEN** el sistema responde 409 y no crea el retiro

#### Scenario: OC sin retiros
- **WHEN** una OC validada no tiene retiros programados
- **THEN** opera como una compra simple por la máquina de estados clásica, sin cambios

#### Scenario: Primer retiro
- **WHEN** el Comprador programa el primer retiro de una OC `APROBADA`
- **THEN** la OC pasa a `EN_EJECUCION`, deja de reservar el calendario de la obra y el retiro nace `APROBADA` con numeración `<OC>-R1`


### Requirement: Estados de la orden de compra
El sistema DEBE llevar la OC por `BORRADOR → PENDIENTE_APROBACION → APROBADA → EN_EJECUCION → CERRADA` (una OC sin retiros conserva el recorrido clásico) (con `RECHAZADA` y `DEVUELTA_EMISOR`), dejando el recorrido de bodega, ruta y recepción a cada retiro, y DEBE cerrar la OC cuando todo lo pactado fue recibido.

#### Scenario: Cierre automático
- **WHEN** el último retiro con saldo ingresa a bodega y no queda cantidad por recibir
- **THEN** la OC pasa a `CERRADA` con evento del sistema

#### Scenario: Cierre con saldo
- **WHEN** el Comprador cierra la OC indicando el motivo y queda cantidad sin recibir
- **THEN** la OC pasa a `CERRADA`, se registra el saldo y no se pueden crear más retiros


### Requirement: Operación por retiro
El sistema DEBE ejecutar los enlaces de acción, el chat, las alertas, el riesgo y los avisos al proveedor sobre el retiro, y DEBE enviar al proveedor un correo por cada retiro creado con su ventana, sus cantidades y su enlace.

#### Scenario: Atraso de un retiro
- **WHEN** un retiro supera su ventana sin entregarse
- **THEN** la alerta corresponde a ese retiro y los demás retiros de la OC no cambian de riesgo


### Requirement: Aprobación automática por ingreso de correo
El sistema DEBE registrar la transición `PENDIENTE_APROBACION → APROBADA` con rol de actor `SISTEMA`, ejecutable únicamente por el contexto interno del sistema (no por un usuario ni por la API), para las órdenes ingresadas por el pipeline de correo. El evento DEBE registrar canal `CORREO`, rol `SISTEMA` e `IdAprobador` NULL.

#### Scenario: OC por correo aprobada sola
- **DADO** una OC creada por el pipeline de correo que pasó a `PENDIENTE_APROBACION`
- **CUANDO** el mismo procesamiento continúa
- **ENTONCES** la OC queda `APROBADA` con evento de actor `SISTEMA` y canal `CORREO`, sin intervención de un aprobador.

#### Scenario: La UI no ve la auto-aprobación
- **DADO** una OC `PENDIENTE_APROBACION` creada por la interfaz
- **CUANDO** se listan las acciones disponibles de cualquier usuario
- **ENTONCES** la acción "Aprobar" solo la puede ejecutar un usuario con rol aprobador distinto del emisor (BR-07); ninguna acción `SISTEMA` aparece para usuarios.
