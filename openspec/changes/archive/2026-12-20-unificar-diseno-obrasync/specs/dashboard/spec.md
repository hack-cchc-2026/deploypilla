## ADDED Requirements

### Requirement: Navegación y jerarquía visual
El panel SHALL distinguir los accesos logísticos autorizados, los indicadores administrativos y la actividad reciente, con una navegación y controles compartidos consistentes.

#### Scenario: Sesión con permisos limitados
- **WHEN** se muestra el inicio
- **THEN** los accesos respetan permisos y los estados se identifican con texto además del color.

#### Scenario: Pantalla estrecha
- **WHEN** se abre un módulo con una tabla ancha
- **THEN** el desplazamiento queda dentro de la tabla y la navegación permanece accesible.
