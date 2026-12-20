## Purpose
Permitir consultas conversacionales privadas sobre las órdenes y el desempeño observado de sus proveedores.

## ADDED Requirements

### Requirement: Conversaciones privadas
El módulo SHALL exigir rol activo ObraSync-Agente y permisos de consulta de Pedidos, además del permiso del módulo. Cada usuario solo puede recuperar y continuar sus propios chats.

#### Scenario: Retomar una conversación
- **WHEN** la persona autorizada inicia un chat, consulta una obra y regresa otro día
- **THEN** encuentra su historial y puede hacer una pregunta de seguimiento con ese contexto y datos actualizados, o iniciar un chat sin contexto anterior.

#### Scenario: Acceso denegado
- **WHEN** falta autorización o se solicita una conversación ajena
- **THEN** el servidor no revela títulos, mensajes ni información de órdenes.

### Requirement: Consulta de órdenes y desempeño
El agente SHALL responder en español con datos visibles, referencias de OC y retiros y tamaño de muestra, sin modificar operaciones.

#### Scenario: Pregunta por pedido
- **WHEN** se indica un folio visible
- **THEN** se identifica obra, proveedor, etapa, ventana, ETA y cantidades informadas sin inventar datos ausentes.

#### Scenario: Comparar proveedores
- **WHEN** se solicita un análisis general o por proveedor, obra o período
- **THEN** se distinguen tiempo de preparación, diferencias de stock, puntualidad de llegada y diferencias de recepción. Los porcentajes indican su base y no cuentan a la vez la OC y sus retiros como entregas.

#### Scenario: Datos insuficientes
- **WHEN** la consulta es ambigua, no hay datos o existe solo un caso por proveedor
- **THEN** se pide precisión o se explica la limitación sin atribuir responsabilidad ni afirmar tendencias sin respaldo.

#### Scenario: Solo lectura
- **WHEN** se pide modificar una orden, generar un enlace o contactar a un proveedor
- **THEN** se explica el alcance de consulta y no se ejecuta la acción.
