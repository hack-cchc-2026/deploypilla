## ADDED Requirements

### Requirement: Calendario de entregas en el correo de la OC
El sistema DEBE extraer del correo que ingresa una OC la lista `entregas` (ventana desde/hasta y cantidades por producto) cuando el remitente la describe, y al crear la OC DEBE programar un retiro por cada entrega válida mediante `crearRetiro` (canal `CORREO`).

#### Scenario: OC por correo con entregas
- **DADO** un correo verificado de un emisor autorizado que describe la OC y dos entregas con fecha y cantidades
- **CUANDO** el pipeline la aplica
- **ENTONCES** la OC queda registrada con dos retiros programados, cada uno con su ventana y cantidades.

#### Scenario: Entregas que exceden lo pactado
- **DADO** un correo cuyas entregas suman más que una línea de la OC
- **CUANDO** el pipeline lo procesa
- **ENTONCES** el correo queda en `REVISION` con el motivo de saldo excedido, sin retiros creados.
