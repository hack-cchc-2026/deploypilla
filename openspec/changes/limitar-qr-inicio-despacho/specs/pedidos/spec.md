## ADDED Requirements

### Requirement: Inicio exclusivo del despacho por QR
El sistema SHALL permitir con el QR únicamente el paso de `ENTREGADO_A_TRANSPORTISTA` a `EN_RUTA` del retiro asignado, previa confirmación explícita.

#### Scenario: Escaneo
- **WHEN** se abre el enlace vigente
- **THEN** solo se ofrecen número de retiro, destino, ventana de entrega comprometida (fecha y hora de inicio y fin, de solo lectura), fecha y hora estimada de llegada, comentario e «Iniciar despacho»; no se cambia el estado ni se entregan productos, historial, contactos, chat, voz u otras acciones.

#### Scenario: Llegada dentro de la ventana
- **WHEN** el repartidor indica una llegada futura entre el inicio y el fin, incluidos ambos límites
- **THEN** se muestra «Dentro de la ventana» en verde y el comentario es opcional.

#### Scenario: Llegada fuera de la ventana
- **WHEN** la llegada estimada es anterior al inicio o posterior al fin
- **THEN** se indica «Llegada anticipada» en naranja o «Llegada atrasada» en rojo, respectivamente, y sin motivo no se registra la salida.

#### Scenario: Confirmación
- **WHEN** el repartidor confirma con llegada futura y motivo si queda fuera de la ventana
- **THEN** se registra una sola salida con la hora del servidor y se muestra únicamente la confirmación.

#### Scenario: Acceso no disponible
- **WHEN** el enlace venció, fue revocado, cambió el repartidor, ya salió el retiro o se solicita otra operación
- **THEN** el servidor rechaza la operación sin mostrar el pedido ni registrar una nueva salida.
