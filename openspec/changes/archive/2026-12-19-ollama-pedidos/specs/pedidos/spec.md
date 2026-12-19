## ADDED Requirements
### Requirement: Consulta de lectura con Ollama
El asistente DEBE responder sobre la selección visible sin cambiar los pedidos.
#### Scenario: Filtro activo
- DADO un usuario autorizado y una selección de órdenes
- CUANDO pregunta por sus estados
- ENTONCES solo se envían datos de esas órdenes a Ollama y la respuesta aparece como texto.
