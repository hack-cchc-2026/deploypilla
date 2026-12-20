## ADDED Requirements

### Requirement: Aprobación automática por ingreso de correo
El sistema DEBE registrar la transición `PENDIENTE_APROBACION → APROBADA` con rol de actor `SISTEMA`, ejecutable únicamente por el contexto interno del sistema (no por un usuario ni por la API), para las órdenes ingresadas por el pipeline de correo. El evento DEBE registrar canal `CORREO`, rol `SISTEMA` e `IdAprobador` NULL.

#### Scenario: OC por correo aprobada sola
- **DADO** una OC creada por el pipeline de correo que pasó a `PENDIENTE_APROBACION`
- **CUANDO** el mismo procesamiento continúa
- **ENTONCES** la OC queda `APROBADA` con evento de actor `SISTEMA` y canal `CORREO`, sin intervención de un aprobador.

#### Scenario: La UI no ve la auto-aprobación
- **DADO** una OC `PENDIENTE_APROBACION` creada por la interfaz
- **CUANDO** se listan las acciones disponibles de cualquier usuario
- **ENTONCES** la acción "Aprobar" solo la puede ejecutar un usuario con rol aprobador distinto del emisor (BR-07); ninguna acción `SISTEMA` aparece para usuarios.
