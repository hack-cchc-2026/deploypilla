## ADDED Requirements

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
