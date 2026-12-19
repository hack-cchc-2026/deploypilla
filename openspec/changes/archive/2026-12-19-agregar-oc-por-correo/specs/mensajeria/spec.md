## ADDED Requirements

### Requirement: Ingreso de órdenes de compra por correo
El sistema SHALL ingresar a aprobación una orden de compra recibida por correo cuando el sistema va en copia, leyendo el cuerpo y los adjuntos (PDF e imagen), solo si el remitente es un usuario interno emisor y la orden es completa y válida.

#### Scenario: Orden completa
- **WHEN** un Comprador registrado envía al proveedor, con el sistema en copia, una orden con todos los datos exigidos
- **THEN** se crea la orden, queda `PENDIENTE_APROBACION` con canal CORREO, se registra el ingreso y se responde al emisor con el número asignado

#### Scenario: Orden incompleta o inválida
- **WHEN** falta un dato exigido (por ejemplo la ventana de entrega) o es inválido
- **THEN** no se crea nada y se responde al emisor con lo que falta

#### Scenario: Remitente no autorizado
- **WHEN** el remitente no es un usuario interno emisor, o el correo no pasó SPF ni DKIM
- **THEN** el correo se descarta sin crear ni responder nada

#### Scenario: Correo repetido
- **WHEN** llega de nuevo un correo con el mismo Message-ID
- **THEN** no se procesa otra vez

#### Scenario: Correo que no es una orden
- **WHEN** el modelo determina que el correo no contiene una orden de compra
- **THEN** se ignora sin responder

#### Scenario: Proveedor por destinatario
- **WHEN** algún destinatario del correo es un proveedor registrado
- **THEN** la orden se asigna a ese proveedor
