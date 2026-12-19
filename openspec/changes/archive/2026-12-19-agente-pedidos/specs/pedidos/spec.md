## ADDED Requirements
### Requirement: Agente de pedidos
El agente DEBE usar solo herramientas permitidas y pedidos visibles.
#### Scenario: Faltante parcial
- DADO un filtro que incluye OC-101
- CUANDO se pregunta cuánto falta por despachar de OC-101
- ENTONCES se informa 4 m³ sin modificar el pedido.
