## ADDED Requirements
### Requirement: Monitoreo de correo
El servicio DEBE procesar una sola vez cada mensaje y mandar a revisión datos inciertos.
#### Scenario: Cerro Verde
- DADO un correo con OC, aprobación y respuestas verificadas
- CUANDO se recibe retiro y guía
- ENTONCES se muestran materiales y estado para el lunes a usuarios autorizados.
