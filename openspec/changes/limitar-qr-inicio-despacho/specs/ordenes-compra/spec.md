## MODIFIED Requirements

### Requirement: QR con el enlace de acción del repartidor en el documento del retiro
El documento SHALL mostrar el QR generado localmente y su URL temporal solo para un retiro en `ENTREGADO_A_TRANSPORTISTA` con repartidor asignado. Ambos deben abrir exclusivamente el inicio de despacho.

#### Scenario: Proveedor imprime y el chofer escanea
- **WHEN** el proveedor abre el documento de un retiro elegible
- **THEN** el QR y su URL permiten iniciar el despacho sin contraseña, sin abrir el pedido general.

#### Scenario: Retiro en otro estado
- **WHEN** se abre el documento en otro estado o sin repartidor asignado
- **THEN** no se emite enlace ni se muestra QR.
