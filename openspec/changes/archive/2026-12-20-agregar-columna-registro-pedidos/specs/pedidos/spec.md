## ADDED Requirements

### Requirement: Fecha de registro en el listado
El sistema DEBE mostrar en la tabla del listado de pedidos una columna "Registro" con la fecha y hora en que la orden se creó en el sistema (`prc.OrdenesCompra.FechaCreacion`).

#### Scenario: Ver cuándo se registró cada orden
- **DADO** un usuario con permiso GET sobre `/pedidos`
- **CUANDO** abre el módulo
- **ENTONCES** cada fila de la tabla muestra la fecha de registro de la orden, en formato local `DD-MM-YYYY HH:mm`.

#### Scenario: Registro distinto de la ventana
- **DADO** una orden creada días antes de su ventana de entrega
- **CUANDO** se lista
- **ENTONCES** la columna "Registro" muestra la fecha de creación, no la de la ventana ni la del último evento.
