## ADDED Requirements

### Requirement: Aprobación automática de la OC ingresada por el agente
El sistema DEBE dejar `APROBADA`, sin paso de aprobador humano, toda OC que el pipeline del agente (`bridge.php`) crea desde un correo verificado de emisor autorizado: tras `PENDIENTE_APROBACION` (actor `EMISOR`, canal `CORREO`) se aplica `APROBADA` con actor `SISTEMA` y canal `CORREO`, y el acuse indica el número y que el proveedor ya puede operarla.

#### Scenario: OC por el agente queda operable
- **DADO** un correo verificado de un emisor autorizado con los datos de la OC
- **CUANDO** el bridge la aplica
- **ENTONCES** la OC queda `APROBADA` y las novedades posteriores del proveedor en el hilo se aplican sin esperar aprobación.
