## ADDED Requirements

### Requirement: Seguimiento proactivo del responsable
Pedidos SHALL limitar los recordatorios a órdenes creadas desde la primera activación y a sus retiros, identificando al responsable de la etapa actual.

#### Scenario: Paso operativo pendiente
- **WHEN** falta preparación, salida, llegada o inspección
- **THEN** corresponde el proveedor, el transportista registrado o el recepcionista asignado, respectivamente, con enlace temporal exclusivo del despacho y paso. En ruta el intervalo empieza como mínimo en la ETA.

#### Scenario: Exclusiones
- **WHEN** el pedido es histórico, no tiene paso operativo o falta un destinatario válido
- **THEN** no se contacta a terceros ni se cambia el pedido. Una identidad incompleta queda indicada para seguimiento.
