## ADDED Requirements

### Requirement: Correo personal de despacho en camino
El sistema SHALL encolar un único aviso por salida para el correo de la cuenta asignada, incluso sin contacto de proveedor ni Telegram vinculado.

#### Scenario: Correo de recepción
- **WHEN** se procesa la salida de una OC o retiro
- **THEN** el mensaje identifica el despacho, la obra, el proveedor, el transportista informado, la ventana y la ETA, y ofrece «Gestionar recepción» en HTML y la misma URL temporal en texto plano.

#### Scenario: Reintentos
- **WHEN** falla SMTP de forma transitoria
- **THEN** se reintenta el mismo aviso sin duplicar la cola ni revertir el inicio de ruta.

#### Scenario: Destinatario o enlace no vigente
- **WHEN** antes de enviar cambia el correo, se pierde la asignación o el enlace ya no es válido
- **THEN** se detiene la entrega y se registra el motivo sin exponer el token.
