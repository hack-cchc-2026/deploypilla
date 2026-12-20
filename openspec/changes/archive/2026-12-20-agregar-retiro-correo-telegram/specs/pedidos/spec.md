## ADDED Requirements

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
