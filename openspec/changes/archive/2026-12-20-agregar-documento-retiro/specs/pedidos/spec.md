## Purpose
La tabla de retiros del detalle de una OC ofrece abrir el documento imprimible de cada retiro.

## ADDED Requirements

### Requirement: Acceso al documento del retiro
El sistema DEBE ofrecer en la tabla de retiros del detalle de una OC una acción que abra el documento imprimible del retiro (`/ordenes-compra/documento?id=<id del retiro>`) en pestaña nueva.

#### Scenario: Abrir el documento de un retiro
- **DADO** una OC con retiros programados visible para el usuario
- **CUANDO** en la tabla de retiros presiona "Documento" de un retiro
- **ENTONCES** se abre en pestaña nueva el documento en formato de orden de retiro.
