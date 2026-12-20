## ADDED Requirements

### Requirement: Seguimiento de pedidos de solo consulta
La pantalla `/pedidos` SHALL permitir consultar órdenes y retiros visibles sin modificarlos. La única acción operativa del detalle será generar la URL de la etapa cuando corresponda y el usuario esté autorizado.

#### Scenario: Consultar y filtrar
- **WHEN** una persona abre Pedidos
- **THEN** puede identificar orden o retiro, registro, obra y proveedor, consultar estado, ventana, ETA, situación, alertas y siguiente responsable, buscar y filtrar sin modificar datos.

#### Scenario: Consultar el recorrido
- **WHEN** se selecciona un pedido
- **THEN** se muestra el seguimiento, transportista si se informó, estado de retiros visibles y cambios de estado con fecha y actor, sin notas repetidas, líneas comerciales, plazos de pago ni adjuntos.

#### Scenario: Sin gestión directa
- **WHEN** un usuario con permisos de gestión abre el listado o detalle
- **THEN** no aparecen altas, edición, cambios de estado, inspección directa, programación, cierre, asistentes, selector de destinatario ni indicadores analíticos. Consultar o refrescar no emite enlaces.

#### Scenario: Bandeja vacía
- **WHEN** no hay pedidos visibles o los filtros no arrojan coincidencias
- **THEN** se muestran recuentos coherentes y un mensaje que distingue ambos casos, sin registros de ejemplo ni invitación a crear una orden.

### Requirement: URL correspondiente al paso actual
El sistema SHALL determinar el destino desde el estado real de la orden o retiro y sus responsables, sin aceptar un destinatario elegido por el cliente. La emisión explícita debe permitir copiar y abrir el enlace temporal, sin registrar transiciones ni enviar notificaciones adicionales.

#### Scenario: Preparación
- **WHEN** un usuario autorizado genera la URL desde la aprobación hasta listo para retiro, incluida la revisión con diferencias
- **THEN** obtiene la gestión del proveedor de ese pedido en su etapa actual, sin acceso al inicio de ruta.

#### Scenario: Entrega al transportista
- **WHEN** el pedido está entregado al transportista
- **THEN** solo se ofrece generar la URL exclusiva de inicio de despacho, con las mismas validaciones de ventana, ETA e inicio único del QR.

#### Scenario: Recepción
- **WHEN** el despacho está en ruta, entregado en destino, en inspección o con recepción conforme
- **THEN** la URL corresponde solo al recepcionista asignado a la obra y al despacho seleccionado, sin chat, independientemente de si ya se envió el correo automático.

#### Scenario: Solo seguimiento
- **WHEN** la recepción es parcial, el pedido está cerrado, la etapa no está contemplada o faltan permisos o destinatario válido
- **THEN** no aparece el botón de emisión y el servidor rechaza cualquier intento de generar ese enlace.

#### Scenario: Cambio de etapa
- **WHEN** el estado cambia entre consultar el detalle y solicitar la URL
- **THEN** no se emite un enlace para otra etapa ni se muestra uno anterior y se solicita actualizar el detalle.

## REMOVED Requirements

### Requirement: Acceso al documento del retiro
**Reason**: La vista de seguimiento no debe abrir documentos que emiten enlaces operativos.
**Migration**: Mantener la ruta protegida del documento en `ordenes-compra` sin cambiar su autorización ni su QR.
