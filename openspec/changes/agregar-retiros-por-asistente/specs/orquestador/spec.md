## ADDED Requirements

### Requirement: Creación de retiros desde la conversación
El sistema DEBE permitir que un usuario con el enlace del orquestador programe una orden de retiro de su OC indicando las cantidades por producto y la ventana de retiro, usando `PedidosService::crearRetiro` con el contexto del enlace (canal `AGENTE_IA`), y DEBE responder con el número del retiro creado (`<OC>-R<n>`) o con el motivo del rechazo.

#### Scenario: Retiro creado por chat
- **DADO** una OC `APROBADA` o `EN_EJECUCION` con saldo por programar
- **CUANDO** el usuario pide por la conversación "programar retiro de 10 VAR-12 el lunes 9:00-18:00"
- **ENTONCES** nace el retiro `<OC>-R<n>` en `APROBADA` y el asistente confirma con su número.

#### Scenario: Saldo insuficiente
- **DADO** un pedido que supera el saldo del producto
- **CUANDO** el asistente lo intenta
- **ENTONCES** responde con el error del servicio (409, saldo disponible) sin crear nada.

### Requirement: Ingreso de OC con calendario de entregas
El sistema DEBE aceptar, en el alta de una OC por conversación, una lista `entregas` de pares (ventana, cantidades por producto); tras crear la OC se programa un retiro por cada entrega válida, y el resumen indica cuántos retiros quedaron.

#### Scenario: OC con dos entregas
- **DADO** una OC nueva por conversación con `entregas` de dos fechas
- **CUANDO** se confirma el alta
- **ENTONCES** la OC existe y tiene dos retiros `<OC>-R1` y `<OC>-R2` con sus ventanas y cantidades.
