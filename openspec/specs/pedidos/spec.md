# pedidos

## Requirements
### Requirement: Consulta de pedidos
El módulo DEBE mostrar los pedidos de PILLA sin controles de escritura.
#### Scenario: Revisar una entrega
- DADO un usuario autorizado
- CUANDO abre OC-101
- ENTONCES ve cantidades, transporte, entrega prevista, observaciones e historial.


### Requirement: Consulta de lectura con Ollama
El asistente DEBE responder sobre la selección visible sin cambiar los pedidos.
#### Scenario: Filtro activo
- DADO un usuario autorizado y una selección de órdenes
- CUANDO pregunta por sus estados
- ENTONCES solo se envían datos de esas órdenes a Ollama y la respuesta aparece como texto.


### Requirement: Agente de pedidos
El agente DEBE usar solo herramientas permitidas y pedidos visibles.
#### Scenario: Faltante parcial
- DADO un filtro que incluye OC-101
- CUANDO se pregunta cuánto falta por despachar de OC-101
- ENTONCES se informa 4 m³ sin modificar el pedido.
