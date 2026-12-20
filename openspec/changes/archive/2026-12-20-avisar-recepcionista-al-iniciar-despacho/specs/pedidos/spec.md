## ADDED Requirements

### Requirement: Aviso al responsable al iniciar despacho
El sistema SHALL solicitar un correo al recepcionista activo asignado a la obra cuando el transportista confirme el paso de `ENTREGADO_A_TRANSPORTISTA` a `EN_RUTA`, conservando los avisos de Telegram.

#### Scenario: Inicio confirmado
- **WHEN** el transportista confirma la salida con ETA válida por QR o por el enlace de Telegram
- **THEN** se genera el aviso para la cuenta asignada a la obra, con un enlace temporal limitado al despacho que permite seguirlo, confirmar la llegada e inspeccionar según la etapa, sin chat.

#### Scenario: Sin salida efectiva
- **WHEN** se entrega la carga al chofer, se abre el QR, falla la validación, se repite la confirmación o se reanuda la ruta
- **THEN** no se genera un nuevo aviso de inicio.

#### Scenario: Retiros independientes
- **WHEN** salen dos retiros de una misma orden
- **THEN** cada uno genera su aviso y su enlace no permite operar sobre el otro retiro.

#### Scenario: Falta el responsable válido
- **WHEN** no hay cuenta asignada, rol activo, permiso o correo válido
- **THEN** se registra la incidencia sin cancelar la salida ni enviar el correo a otros usuarios.

#### Scenario: Cambio de responsable
- **WHEN** el receptor deja de estar asignado o pierde el permiso
- **THEN** su enlace de correo deja de autorizar consultas y acciones.
