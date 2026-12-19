# Spec (delta): Mensajería — canal web y agente

## ADDED Requirements

### Requirement: Canal web para proveedores
El sistema DEBE ofrecer un chat web a usuarios con rol Proveedor vinculados a un contacto, guardando sus mensajes en una conversación continua del canal `WEB`.

#### Scenario: Aislamiento entre proveedores
- **DADO** dos proveedores con sus cuentas vinculadas a contactos distintos
- **CUANDO** el primero consulta el chat
- **ENTONCES** solo recibe los mensajes de su propia conversación

#### Scenario: Proveedor sin vínculo
- **DADO** un usuario Proveedor sin contacto vinculado
- **CUANDO** consulta o escribe en el chat
- **ENTONCES** el sistema responde 403

#### Scenario: Acceso a la bandeja del personal
- **DADO** un usuario con rol Proveedor
- **CUANDO** llama a cualquier ruta de `/api/mensajeria`
- **ENTONCES** el sistema responde 403

### Requirement: Traspaso agente / persona
El sistema DEBE permitir que el personal con permiso PUT tome una conversación web (Atención = PERSONA) o la devuelva al agente, y el agente NO DEBE responder mientras la atienda una persona.

#### Scenario: Persona responde
- **DADO** una conversación web en atención PERSONA
- **CUANDO** el proveedor escribe
- **ENTONCES** el mensaje queda sin respuesta automática del agente

### Requirement: Agente de IA
El sistema DEBE responder los mensajes web con un agente de IA solo si `ANTHROPIC_API_KEY` está configurada, con instrucciones fijas, tratando el texto del proveedor como dato no confiable y sin acceso a datos de otros proveedores.

#### Scenario: Agente sin clave
- **DADO** que falta `ANTHROPIC_API_KEY`
- **CUANDO** el proveedor escribe
- **ENTONCES** el mensaje se guarda, el agente no responde y el chat indica atención por el equipo

#### Scenario: Falla del agente
- **DADO** que la API del agente falla repetidamente
- **CUANDO** se agotan los reintentos
- **ENTONCES** la conversación pasa a PERSONA y se registra en auditoría
