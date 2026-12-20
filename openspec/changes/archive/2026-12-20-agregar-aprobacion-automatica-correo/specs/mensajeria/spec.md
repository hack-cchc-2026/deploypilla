## MODIFIED Requirements

### Requirement: Ingreso de órdenes de compra por correo
El sistema SHALL ingresar una orden de compra recibida por correo cuando el sistema va en copia, leyendo el cuerpo y los adjuntos (PDF e imagen), solo si el remitente es un usuario interno emisor y la orden es completa y válida; la orden queda `APROBADA` por aprobación automática del sistema (canal `CORREO`), disponible de inmediato para el proveedor.

#### Scenario: Orden completa
- **WHEN** un Comprador registrado envía al proveedor, con el sistema en copia, una orden con todos los datos exigidos
- **THEN** se crea la orden, pasa `PENDIENTE_APROBACION` (EMISOR) y luego `APROBADA` (SISTEMA) con canal CORREO, se registra el ingreso y se responde al emisor con el número asignado

#### Scenario: Orden incompleta o inválida
- **WHEN** falta un dato exigido (por ejemplo la ventana de entrega) o es inválido
- **THEN** no se crea nada y se responde al emisor con lo que falta

#### Scenario: Remitente no verificado o desconocido
- **WHEN** el remitente no es un usuario registrado, o el correo no pasó SPF ni DKIM
- **THEN** el correo se descarta sin crear ni responder nada (responder filtraría qué cuentas existen)

#### Scenario: Usuario interno sin permiso para emitir
- **WHEN** un usuario registrado y verificado, sin rol emisor, envía un correo que parece una orden (adjunto u orden de compra en el texto)
- **THEN** se le responde que su usuario no puede emitir órdenes y no se crea nada

#### Scenario: Adjuntos que no se pueden leer
- **WHEN** un adjunto tiene formato no admitido, llegó incompleto, está dañado, es muy pesado o excede el máximo de tres
- **THEN** la respuesta indica cada adjunto omitido y su motivo

#### Scenario: Límite por hora
- **WHEN** un usuario supera el máximo de correos de órdenes por hora
- **THEN** se le avisa una sola vez y los siguientes de esa hora se ignoran

#### Scenario: Correo repetido
- **WHEN** llega de nuevo un correo con el mismo Message-ID
- **THEN** no se procesa otra vez

#### Scenario: Correo que no es una orden
- **WHEN** el modelo determina que el correo no contiene una orden de compra
- **THEN** si traía adjuntos o hablaba de una orden de compra, se responde explicando que no se encontraron sus datos; un correo cualquiera en copia se ignora sin responder

#### Scenario: Proveedor por destinatario
- **WHEN** algún destinatario del correo es un proveedor registrado
- **THEN** la orden se asigna a ese proveedor
