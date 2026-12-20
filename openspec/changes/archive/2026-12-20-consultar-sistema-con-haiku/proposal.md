# Proposal

## Why
El chat actual clasifica por palabras clave y limita al modelo a comentar un informe fijo. El usuario necesita que Haiku investigue datos de ObraSync según la pregunta.

## What Changes
- Usar OpenRouter y LLM_DOC_MODEL en el chat para elegir herramientas, interpretar resultados y contestar en español con contexto.
- Consultar información operativa autorizada en modo lectura y explicar indisponibilidad sin sustituir el modelo en silencio.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
- `chat-agente`: investigación conversacional mediante herramientas.

## Impact
Solo chat-agente. No modifica otros consumidores de LLM_MODEL ni requiere migración. El proveedor externo recibe la pregunta, contexto acotado y datos operativos mínimos.
