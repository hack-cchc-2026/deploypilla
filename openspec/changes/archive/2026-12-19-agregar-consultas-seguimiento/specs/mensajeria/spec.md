## ADDED Requirements

### Requirement: Consulta de seguimiento por correo
El sistema SHALL permitir a personal autorizado enviar a un contacto con correo una consulta sobre un pedido, con preguntas elegidas de un catálogo fijo, y recibir la confirmación mediante un enlace de un solo uso sin iniciar sesión.

#### Scenario: Envío
- **WHEN** personal con permiso envía una consulta con referencia y al menos una pregunta válida
- **THEN** se encola un correo HTML con botón de confirmación y queda una consulta PENDIENTE

#### Scenario: Confirmación
- **WHEN** el proveedor abre el enlace vigente, responde y confirma
- **THEN** la consulta pasa a RESPONDIDA y la respuesta aparece como mensaje entrante en el hilo

#### Scenario: Enlace inválido, vencido o ya usado
- **WHEN** se abre o confirma un enlace inexistente, vencido o usado
- **THEN** se muestra un mensaje genérico y no se modifica nada

#### Scenario: Abrir el enlace no confirma
- **WHEN** un escáner de correo hace GET al enlace
- **THEN** no cambia el estado; solo POST registra la respuesta
