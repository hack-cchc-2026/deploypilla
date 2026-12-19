# Spec (delta): Mensajería — capa de modelo de IA intercambiable

**Slug:** `mensajeria`

## MODIFIED Requirements

### Requirement: Agente de IA
El sistema DEBE responder los mensajes web con un agente de IA solo si hay un modelo configurado por entorno (`LLM_PROVIDER` = `ollama` u `openrouter`, y `LLM_MODEL`; con `openrouter` también `LLM_API_KEY`), usando un único cliente compatible con la API de OpenAI (`/chat/completions`) para que cambiar de Ollama local a OpenRouter solo requiera cambiar variables de entorno. El agente DEBE usar instrucciones fijas, tratar el texto del proveedor como dato no confiable, no tener herramientas nativas ni poder modificar datos, y no acceder a datos de otros proveedores. La clave NO DEBE enviarse al navegador ni escribirse en logs o auditoría.

#### Scenario: Agente sin configurar
- **DADO** que falta `LLM_PROVIDER` o `LLM_MODEL` (o la clave con `openrouter`)
- **CUANDO** el proveedor escribe
- **ENTONCES** el mensaje se guarda, el agente no responde y el chat indica atención por el equipo

#### Scenario: Cambio de proveedor de IA
- **DADO** un agente funcionando con Ollama local
- **CUANDO** se cambian `LLM_PROVIDER`, `LLM_BASE_URL`, `LLM_MODEL` y `LLM_API_KEY` a OpenRouter
- **ENTONCES** el agente responde con el nuevo modelo sin cambios de código

#### Scenario: Modelo inexistente o caído
- **DADO** que el modelo configurado no existe o el servidor de IA no responde
- **CUANDO** se agotan los reintentos
- **ENTONCES** la conversación pasa a PERSONA y se registra en auditoría

#### Scenario: Falla del agente
- **DADO** que la API del agente falla repetidamente
- **CUANDO** se agotan los reintentos
- **ENTONCES** la conversación pasa a PERSONA y se registra en auditoría

## ADDED Requirements

### Requirement: Contexto de pedidos para el agente
El sistema DEBE entregar al agente, como datos del sistema de solo lectura, un resumen sanitizado de los pedidos activos del **propio** proveedor de la conversación (orden, obra, estado, ventana, ETA y situación), para que informe su estado sin inventar, y NO DEBE incluir pedidos de otros proveedores ni observaciones, evidencias o firmas.

#### Scenario: Consulta de estado
- **DADO** un proveedor con una OC "Entregado al transportista"
- **CUANDO** pregunta por ella en el chat
- **ENTONCES** el agente responde con ese estado y no inventa una ETA que no existe

#### Scenario: Pedido ajeno
- **DADO** un proveedor que pregunta por la OC de otro proveedor
- **CUANDO** el agente responde
- **ENTONCES** no dispone de esa información y ofrece derivar al equipo
