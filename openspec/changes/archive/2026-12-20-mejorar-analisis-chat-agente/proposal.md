# Proposal

## Why
El chat devuelve un informe por proveedor aunque se pregunten riesgos, prioridades o causas. La IA solo clasifica algunas preguntas.

## What Changes
- Analizar hechos calculados sobre la selección visible, responder primero la pregunta y proponer acciones con evidencia.
- Admitir repreguntas, limitar el listado exhaustivo a solicitudes explícitas y dar una síntesis útil sin IA.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
- `chat-agente`: análisis contextual de desempeño, incidencias y prioridades.

## Impact
Solo chat-agente. Conservar acceso, historial y operaciones de solo lectura. Usar el modelo configurado con indicadores y referencias anónimas, sin datos identificativos de órdenes ni conversaciones anteriores.
