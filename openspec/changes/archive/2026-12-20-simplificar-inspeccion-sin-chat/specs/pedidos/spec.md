## MODIFIED Requirements

### Requirement: Control de cantidades por línea
El sistema SHALL validar el despacho contra lo solicitado y la inspección contra lo despachado para la OC simple o retiro en curso. Si existe detalle, mostrará SKU, descripción y cantidades despachadas, precargará las recibidas y permitirá confirmar en un toque o corregir cantidades y marcar daños. Sin cantidades informadas solo ofrecerá «Recibo conforme» y «Recibo inconforme».

#### Scenario: Faltante en recepción
- **WHEN** se reciben 8 de 10 despachadas
- **THEN** se marca `FALTANTE`, se admite `RECEPCION_PARCIAL` y se impide confirmar conforme; un daño también exige recepción con diferencias.

#### Scenario: Cantidad mayor a lo solicitado
- **WHEN** se intenta despachar más de lo solicitado o recibir más de lo despachado
- **THEN** se responde 422 sin cambiar el pedido.

#### Scenario: Despacho parcial recibido completo
- **WHEN** se solicitaron 10, se despacharon 8 y se reciben esas 8 sin daños
- **THEN** se permite confirmar conforme al despacho, preservando el saldo pendiente de la orden.

#### Scenario: Detalle incompleto
- **WHEN** solo algunas líneas tienen cantidades despachadas
- **THEN** se inspeccionan las informadas, incluyendo ceros explícitos, sin atribuir cantidades recibidas a las demás.

#### Scenario: Sin detalle
- **WHEN** ninguna cantidad despachada está informada, haya o no productos solicitados
- **THEN** no se muestran líneas ni formularios adicionales; «Recibo conforme» registra `RECEPCION_CONFORME` y «Recibo inconforme» registra `RECEPCION_PARCIAL`, nunca rechazo, sin inventar cantidades ni pedir motivo o evidencia.

### Requirement: Evidencia de recepción
El sistema SHALL admitir número de guía, enlace a foto HTTP/HTTPS y firma. Exigirá guía o foto y motivo para una recepción parcial con detalle o rechazo, nunca para la decisión binaria sin detalle.

#### Scenario: Parcial sin evidencia
- **WHEN** hay detalle transportado y se informan faltantes sin guía ni foto
- **THEN** se responde 422, aunque el cliente omita las líneas del pedido.

#### Scenario: Enlace peligroso
- **WHEN** se envía un enlace `javascript:...`
- **THEN** se rechaza con 422 sin guardarlo.

### Requirement: Página del enlace según el estado
El sistema SHALL mostrar botones, formularios, consulta o cierre según estado y rol, sin chat, dictado ni voz en ninguna etapa logística. Se mantienen comentarios manuales, notificaciones y mensajería independiente.

#### Scenario: Paso simple
- **WHEN** el proveedor abre la orden aprobada
- **THEN** puede iniciar la revisión sin chat y sin avanzar por la sola apertura.

#### Scenario: Paso con datos
- **WHEN** el transportista abre su enlace
- **THEN** informa la ETA y el motivo cuando corresponda mediante formulario, sin solicitar micrófono.

#### Scenario: Consulta o cierre
- **WHEN** a la persona no le toca actuar o el pedido terminó
- **THEN** puede consultar el estado sin asistente ni opciones conversacionales.

### Requirement: Mismas reglas y registro que la aplicación
El sistema SHALL aplicar la misma validación de datos, rol, visibilidad y etapa en los formularios y enlaces de pedidos. Registrará una única transición por confirmación, actor, canal y auditoría, sin admitir acciones de chat o voz desde el enlace.

#### Scenario: Check con paso que exige datos
- **WHEN** se confirma un paso que exige ETA sin informarla
- **THEN** se responde 422 sin cambios.

#### Scenario: Aprobar por enlace
- **WHEN** se intenta generar un enlace operativo para aprobar
- **THEN** el sistema lo rechaza.

### Requirement: Enlace inválido, vencido o abusado
El sistema SHALL mantener la respuesta uniforme para accesos inexistentes, vencidos o revocados, así como la protección contra caché, filtración por Referer e indexación.

#### Scenario: Enlace vencido
- **WHEN** se usa un enlace vencido
- **THEN** recibe el mismo 404 que un token falso.

#### Scenario: Exceso de mensajes
- **WHEN** se intenta conversar mediante un enlace logístico
- **THEN** no se procesa ningún mensaje ni se invoca a un modelo.

## REMOVED Requirements

### Requirement: Chat de texto y de voz que propone
**Reason**: El flujo logístico deja de ser conversacional.
**Migration**: Usar acciones y campos directos en todos los enlaces operativos.

### Requirement: Voz con modelo de audio
**Reason**: Los pasos de pedido no ofrecen dictado ni lectura conversacional.
**Migration**: Preservar los campos escritos y los servicios de voz independientes.
