## ADDED Requirements

### Requirement: Orden de compra con varias órdenes de retiro
El sistema DEBE permitir que una orden de compra (OC) tenga una o varias órdenes de retiro, cada una con su ventana, sus cantidades por producto y su propio recorrido por la máquina de estados, y DEBE impedir programar retiros por más de la cantidad pactada de cada producto.

#### Scenario: Compra entregada en partes
- **WHEN** se valida una OC de 200 sacos de cemento y el Comprador programa un retiro de 25 sacos para un lunes y otro de 25 para dos lunes después
- **THEN** existen dos retiros de esa OC, cada uno con su estado, y el saldo por programar es de 150 sacos

#### Scenario: Retiro por sobre el saldo
- **WHEN** se intenta programar un retiro cuya cantidad supera el saldo del producto
- **THEN** el sistema responde 409 y no crea el retiro

#### Scenario: OC sin retiros
- **WHEN** una OC validada no tiene retiros programados
- **THEN** opera como una compra simple por la máquina de estados clásica, sin cambios

#### Scenario: Primer retiro
- **WHEN** el Comprador programa el primer retiro de una OC `APROBADA`
- **THEN** la OC pasa a `EN_EJECUCION`, deja de reservar el calendario de la obra y el retiro nace `APROBADA` con numeración `<OC>-R1`

### Requirement: Estados de la orden de compra
El sistema DEBE llevar la OC por `BORRADOR → PENDIENTE_APROBACION → APROBADA → EN_EJECUCION → CERRADA` (una OC sin retiros conserva el recorrido clásico) (con `RECHAZADA` y `DEVUELTA_EMISOR`), dejando el recorrido de bodega, ruta y recepción a cada retiro, y DEBE cerrar la OC cuando todo lo pactado fue recibido.

#### Scenario: Cierre automático
- **WHEN** el último retiro con saldo ingresa a bodega y no queda cantidad por recibir
- **THEN** la OC pasa a `CERRADA` con evento del sistema

#### Scenario: Cierre con saldo
- **WHEN** el Comprador cierra la OC indicando el motivo y queda cantidad sin recibir
- **THEN** la OC pasa a `CERRADA`, se registra el saldo y no se pueden crear más retiros

### Requirement: Operación por retiro
El sistema DEBE ejecutar los enlaces de acción, el chat, las alertas, el riesgo y los avisos al proveedor sobre el retiro, y DEBE enviar al proveedor un correo por cada retiro creado con su ventana, sus cantidades y su enlace.

#### Scenario: Atraso de un retiro
- **WHEN** un retiro supera su ventana sin entregarse
- **THEN** la alerta corresponde a ese retiro y los demás retiros de la OC no cambian de riesgo
