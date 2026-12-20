## Purpose
Responder preguntas de gestión con hallazgos comprobables de las órdenes visibles.

## ADDED Requirements

### Requirement: Interpretación de desempeño
El chat SHALL priorizar los hallazgos pertinentes a la pregunta, con evidencia, limitaciones y acciones sugeridas. No presentará todas las fichas salvo petición explícita.

#### Scenario: Revisar problemas
- **WHEN** se consulta por proveedores con problemas de cumplimiento
- **THEN** la respuesta identifica excepciones de stock, transporte o recepción, cita folios y distingue anticipos, atrasos y casos pendientes sin atribuir culpas.

#### Scenario: Profundizar
- **WHEN** se pregunta qué revisar primero o por qué después de una consulta filtrada
- **THEN** se conserva el alcance y se justifican prioridades con registros actuales, sin repetir el informe.

#### Scenario: Respaldo verificable
- **WHEN** el modelo falla, entrega referencias desconocidas o no se dispone de suficiente evidencia
- **THEN** el agente responde con hechos verificables, reconoce los límites y no inventa causas o tendencias.
