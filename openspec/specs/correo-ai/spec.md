# Spec: Correo y revisión (correo-ai)

## Propósito
Bandeja de correos recibidos por el agente (`prc.CorreosAI`): cada mensaje se procesa una sola vez, los datos inciertos van a revisión, y los adjuntos quedan almacenados con su contenido binario para descargarse desde la revisión.


### Requirement: Monitoreo de correo
El servicio DEBE procesar una sola vez cada mensaje y mandar a revisión datos inciertos.

#### Scenario: Cerro Verde
- **DADO** un correo con OC, aprobación y respuestas verificadas
- **CUANDO** se recibe retiro y guía
- **ENTONCES** se muestran materiales y estado para el lunes a usuarios autorizados.


### Requirement: Almacenamiento del adjunto recibido por el agente
El sistema DEBE guardar cada adjunto que el agente clasifica en `prc.AdjuntosCorreo` con su contenido binario, nombre, tipo, tamaño y hash SHA-256, enlazado al `CorreosAI` de origen y, cuando el correo se aplica a una orden, a su `IdOrdenCompra`.

#### Scenario: Correo con guía de despacho
- **DADO** un correo del proveedor con un PDF de guía de despacho
- **CUANDO** el agente lo clasifica y `bridge.php` lo aplica
- **ENTONCES** el PDF queda en `prc.AdjuntosCorreo` enlazado al `CorreosAI` y a la OC, y su hash coincide con la `Huella` del `DocumentosCorreo` registrado.

#### Scenario: Adjunto que no es documento de la OC
- **DADO** un correo con un adjunto que el agente no clasifica como documento de la orden
- **CUANDO** se procesa
- **ENTONCES** el adjunto se guarda igualmente enlazado al `CorreosAI`, sin `DocumentosCorreo`.


### Requirement: Descarga del adjunto almacenado
El sistema DEBE servir el adjunto en `GET /correo-ai/adjunto?id=<id>` con su `Content-Type` real y `Content-Disposition` con el nombre original saneado, exigiendo sesión y que la OC enlazada sea visible para el usuario, o permiso GET sobre `correo-ai` cuando no hay OC enlazada.

#### Scenario: Usuario autorizado descarga
- **DADO** un adjunto almacenado de una OC visible
- **CUANDO** el usuario abre la URL de descarga
- **ENTONCES** recibe el archivo con su nombre y tipo originales.

#### Scenario: Sin acceso
- **DADO** un adjunto cuya OC no es visible para el usuario (o sin sesión)
- **CUANDO** intenta descargarlo
- **ENTONCES** el sistema responde 403 (o 401 sin sesión); con id inexistente responde 404.


### Requirement: Enlace de descarga en la revisión
El sistema DEBE mostrar en la revisión de correos (`/correo-ai`) un enlace de descarga por cada adjunto almacenado del mensaje, manteniendo el texto extraído visible.

#### Scenario: Revisar un correo con adjunto
- **DADO** un correo con adjunto almacenado
- **CUANDO** el usuario expande el mensaje en `/correo-ai`
- **ENTONCES** ve el enlace de descarga del archivo además del texto extraído.

### Requirement: Creación de la orden de retiro desde el correo
El sistema DEBE crear la orden de retiro cuando el agente recibe un documento "orden de retiro" en respuesta al correo de la OC, usando los ítems, la ventana y el responsable del documento, ejecutado con el contexto del emisor de la OC padre (canal `CORREO`), y DEBE enlazar el `DocumentosCorreo` al retiro creado.

#### Scenario: Proveedor responde con la orden de retiro
- **DADO** un correo del proveedor en el hilo de la OC con un PDF de orden de retiro con folio, ítems, ventana y responsable
- **CUANDO** el agente lo aplica
- **ENTONCES** se crea el retiro `<OC>-R<n>` con esos datos y el documento queda registrado contra el retiro.

#### Scenario: Documento de retiro incompleto
- **DADO** un correo con un PDF de orden de retiro al que le falta la ventana o los ítems
- **CUANDO** se procesa
- **ENTONCES** el correo queda en revisión con el motivo y no se crea ningún retiro.


### Requirement: Novedades del hilo aplicadas al retiro
El sistema DEBE aplicar las novedades del correo (estado, ETA, cantidades) al retiro cuando el campo `retiro` del mensaje identifica un retiro existente, con las mismas validaciones que para la OC.

#### Scenario: Retiro avanza hasta salir del recinto
- **DADO** un retiro creado desde el correo
- **CUANDO** el proveedor informa por el hilo que el pedido fue entregado al transportista con la guía adjunta
- **ENTONCES** el retiro transiciona a `ENTREGADO_A_TRANSPORTISTA` con la guía registrada.

### Requirement: Acuse de recibo al remitente
El sistema DEBE responder por correo, en el mismo hilo del mensaje procesado, un acuse que indique el resultado: al `APLICADO`, el número de la orden creada o afectada y su estado; al `REVISION`, el motivo del rechazo y las recomendaciones para corregirlo (adjuntar el PDF legible, folio visible, responder en el hilo, cantidades por SKU). Si el envío falla o SMTP no está configurado, el resultado del procesamiento no se revierte y el fallo queda en el registro del worker.

#### Scenario: OC ingresada
- **DADO** un correo verificado de un emisor autorizado que crea una OC
- **CUANDO** el bridge la aplica
- **ENTONCES** el emisor recibe un acuse con el número de OC y el estado `PENDIENTE_APROBACION`, en respuesta a su mensaje (`In-Reply-To`/`References` cuando el agente entregó el `Message-ID`).

#### Scenario: Correo rechazado con orientación
- **DADO** un correo verificado que queda en `REVISION` por datos faltantes
- **CUANDO** se registra el motivo
- **ENTONCES** el remitente recibe el motivo y las recomendaciones de trazabilidad.

#### Scenario: Sin bucles
- **DADO** un correo cuyo remitente es el propio buzón del sistema o que trae el encabezado `X-ObraSync-Ack`
- **CUANDO** el bridge lo procesa
- **ENTONCES** no se genera acuse de respuesta.


### Requirement: Confirmación de recepción por correo del recepcionista
El sistema DEBE aceptar correos verificados de remitentes con cuenta activa y rol recepcionista como un actor más del hilo: puede informar `ENTREGADO_EN_DESTINO` o `REVISION_CON_DIFERENCIAS` (con cantidades observadas por SKU si las trae) sobre la OC o el retiro al que pertenece el hilo, y recibe acuse con el resultado.

#### Scenario: Recepción confirmada por correo
- **DADO** un correo verificado del recepcionista en el hilo de un retiro en `EN_RUTA`
- **CUANDO** informa la entrega
- **ENTONCES** el retiro transiciona a `ENTREGADO_EN_DESTINO` con canal `CORREO` y el recepcionista recibe el acuse.

#### Scenario: Recepcionista con acción inválida
- **DADO** un correo verificado del recepcionista pidiendo un estado que no le corresponde (p. ej. `EN_PREPARACION`)
- **CUANDO** el bridge lo procesa
- **ENTONCES** queda en `REVISION` y el acuse indica qué acciones sí puede informar por correo.

#### Scenario: Remitente sin correspondencia
- **DADO** un correo verificado de una persona que no es emisor autorizado, ni el proveedor de la OC, ni recepcionista
- **CUANDO** el bridge lo procesa
- **ENTONCES** queda en `REVISION` sin revelar datos de la orden, y el acuse solo indica que el remitente no tiene acciones disponibles sobre ese hilo.


### Requirement: Aprobación automática de la OC ingresada por el agente
El sistema DEBE dejar `APROBADA`, sin paso de aprobador humano, toda OC que el pipeline del agente (`bridge.php`) crea desde un correo verificado de emisor autorizado: tras `PENDIENTE_APROBACION` (actor `EMISOR`, canal `CORREO`) se aplica `APROBADA` con actor `SISTEMA` y canal `CORREO`, y el acuse indica el número y que el proveedor ya puede operarla.

#### Scenario: OC por el agente queda operable
- **DADO** un correo verificado de un emisor autorizado con los datos de la OC
- **CUANDO** el bridge la aplica
- **ENTONCES** la OC queda `APROBADA` y las novedades posteriores del proveedor en el hilo se aplican sin esperar aprobación.
