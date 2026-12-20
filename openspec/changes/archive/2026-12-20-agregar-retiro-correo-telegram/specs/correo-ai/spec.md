## ADDED Requirements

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
