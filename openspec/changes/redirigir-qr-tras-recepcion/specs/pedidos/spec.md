## ADDED Requirements

### Requirement: Destino promocional del QR tras la recepción
El sistema SHALL impedir cualquier operación del QR de inicio desde la primera entrega en destino y reemplazar la dirección del despacho por `/obrasync` sin credenciales ni datos logísticos.

#### Scenario: Escaneo después de recibir
- **WHEN** se abre cualquier QR de inicio de un retiro que ya registró `ENTREGADO_EN_DESTINO`, incluso tras la inspección o el vencimiento del enlace
- **THEN** se muestra la promoción sin sesión, sin formulario, sin datos del pedido y sin el token en la dirección final.

#### Scenario: Página abierta al recibir
- **WHEN** se registra la recepción mientras la página sigue abierta
- **THEN** la pestaña visible con conexión se redirige en un máximo de 30 segundos; al volver a una pestaña suspendida se comprueba de inmediato y volver atrás no restaura el formulario.

#### Scenario: Antes de la recepción
- **WHEN** el retiro aún no ha llegado a destino
- **THEN** se conserva el inicio único y su confirmación en ruta, sin redirección anticipada por iniciar el despacho ni cambios en Telegram.

#### Scenario: Presentación pública
- **WHEN** se visita `/obrasync`
- **THEN** se presenta ObraSync y sus funciones de coordinación de compras, despacho y recepción en una página adaptable a móviles sin información del retiro.
