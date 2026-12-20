## Purpose
Investigar consultas de negocio con el modelo documental de OpenRouter y evidencia actual de ObraSync.

## ADDED Requirements

### Requirement: Investigación guiada por Haiku
El chat SHALL usar LLM_DOC_MODEL en OpenRouter para decidir las consultas y redactar la respuesta completa sobre ObraSync.

#### Scenario: Pregunta con seguimiento
- **WHEN** el usuario pregunta por incidencias y luego por materiales de esa obra
- **THEN** el agente usa el contexto privado, realiza consultas de lectura actuales y fundamenta la respuesta en los resultados sin repetir el listado general.

#### Scenario: Límites
- **WHEN** el modelo solicita SQL, datos no autorizados o cambios operativos
- **THEN** el servidor no ejecuta esa petición ni entrega secretos, información de seguridad o conversaciones de terceros.

#### Scenario: Modelo no disponible
- **WHEN** falta configuración o falla OpenRouter
- **THEN** el usuario recibe una explicación sin respuestas simuladas de otro modelo.
