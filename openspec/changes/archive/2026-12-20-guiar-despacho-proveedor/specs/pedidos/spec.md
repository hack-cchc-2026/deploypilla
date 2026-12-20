## MODIFIED Requirements

### Requirement: Pendientes de mi acción y aviso al proveedor
El sistema SHALL indicar el rol siguiente, permitir filtrar pendientes del usuario y conservar el aviso por chat web a proveedores vinculados al aprobar, rechazar, recibir con diferencias, entrar en disputa o ingresar a bodega. La validación manual o automática genera el aviso de gestión por correo sin requerir cuenta. Una falla del aviso no impide la transición.

#### Scenario: Orden aprobada
- **WHEN** se aprueba una OC cuyo proveedor tiene chat web
- **THEN** el proveedor ve el aviso en su chat y la OC queda pendiente de su acción.

#### Scenario: Correo al proveedor tras la validación
- **WHEN** se valida la orden manualmente o al ingresar por correo
- **THEN** el proveedor con correo válido recibe un botón para revisar stock y actualizar etapas sin solicitar acceso al portal.

#### Scenario: Nota: sentido de la aprobación
- **WHEN** se registra la aprobación
- **THEN** se valida el ingreso correcto de la orden, no se autoriza la compra; se conservan los nombres de estado y rol por compatibilidad.

## ADDED Requirements

### Requirement: Confirmación de etapas desde el correo del proveedor
El enlace de gestión SHALL mostrar la OC simple o retiro, obra, ventana, productos y progreso. Solo permite confirmar el paso vigente con un botón descriptivo y una caja de comentario opcional por etapa.

#### Scenario: Avance y reanudación
- **WHEN** el proveedor confirma sucesivamente revisión de stock, preparación, empacado, listo para retiro y entrega al transportista
- **THEN** cada confirmación registra una transición con fecha, actor proveedor y comentario si lo hay. Abrir o recargar solo muestra el avance guardado.

#### Scenario: Stock y diferencias
- **WHEN** se confirma stock para preparar
- **THEN** se muestran las cantidades por SKU precargadas con lo solicitado, se validan y una diferencia no se registra como stock completo.

#### Scenario: Restricciones del enlace
- **WHEN** se intenta repetir o saltar etapas, operar la OC padre en ejecución, cambiar de pedido, iniciar ruta o registrar recepción, o usar un acceso vencido, revocado o de otro contacto
- **THEN** el servidor rechaza la operación sin cambiar el pedido.

### Requirement: Entrega de QR al transportista
El sistema SHALL finalizar la gestión del proveedor en `ENTREGADO_A_TRANSPORTISTA` y mostrar un QR exclusivo del inicio de ese despacho para OC simple o retiro. La guía es opcional en este formulario.

#### Scenario: Chofer por nombre
- **WHEN** el proveedor escribe el nombre de quien retira y confirma sin guía ni usuario registrado
- **THEN** se guarda el nombre, aparece el QR sin más controles de avance y el chofer puede iniciar el despacho sin cuenta, sin atribuir la salida al proveedor.

#### Scenario: Repartidor registrado
- **WHEN** se selecciona un repartidor activo y se informa un folio de guía
- **THEN** se deriva el nombre, se registra la asignación y el folio, se mantiene Telegram si está vinculado y se muestra el QR.

#### Scenario: Recuperar el QR y cerrar el acceso
- **WHEN** se reabre el enlace vigente del proveedor tras entregar la carga
- **THEN** se muestra el QR mientras la salida esté pendiente sin repetir la entrega. Al iniciar ruta desaparece el QR de esa pantalla y no se permiten nuevas acciones. El QR del chofer conserva la validación de ETA, el inicio único y la redirección promocional tras recepción.
