## Purpose
Los adjuntos de los correos que entran por IMAP quedan almacenados enlazados al registro del mensaje y se pueden descargar desde la conversación.

## ADDED Requirements

### Requirement: Almacenamiento del adjunto en correos de ingreso de OC
El sistema DEBE guardar los adjuntos de un correo procesado por `OcCorreoService` en `prc.AdjuntosCorreo` enlazados a su `prc.IngresosCorreo`, copiando el `IdOrdenCompra` cuando la orden se crea.

#### Scenario: Correo con la OC adjunta en PDF
- **DADO** un correo de un Comprador con la orden adjunta en PDF
- **CUANDO** `OcCorreoService` lo ingresa y crea la OC
- **ENTONCES** el PDF queda en `prc.AdjuntosCorreo` enlazado al `IngresosCorreo` y a la OC creada.

#### Scenario: Correo rechazado con adjuntos
- **DADO** un correo de orden que termina `INCOMPLETA` o `IGNORADA`
- **CUANDO** se procesa
- **ENTONCES** los adjuntos quedan guardados enlazados al `IngresosCorreo` para revisión posterior.

### Requirement: Almacenamiento del adjunto en conversación
El sistema DEBE guardar los adjuntos de un correo que se guarda como mensaje de conversación en `prc.AdjuntosCorreo` enlazados al `Mensaje` creado.

#### Scenario: Contacto envía PDF en conversación
- **DADO** un correo de un contacto con un PDF que no es una orden
- **CUANDO** queda registrado como mensaje entrante de la conversación
- **ENTONCES** el PDF queda en `prc.AdjuntosCorreo` enlazado a ese mensaje y se puede descargar desde la conversación.

#### Scenario: Mensaje sin adjuntos
- **DADO** un correo de conversación sin adjuntos
- **CUANDO** se guarda
- **ENTONCES** el mensaje se registra igualmente sin adjuntos almacenados.
