## ADDED Requirements

### Requirement: QR con el enlace de acción del repartidor en el documento del retiro
El documento imprimible del retiro DEBE mostrar un código QR con un enlace `/o/{token}` vigente emitido para el repartidor asignado, junto a la URL en texto, **solo** cuando el retiro está en `ENTREGADO_A_TRANSPORTISTA` — el momento en que está listo para ser recogido por el transportista (en ese estado ya existe `IdRepartidor`). En cualquier otro estado el documento NO DEBE mostrar el bloque del QR ni emitir enlace. El QR DEBE generarse en el navegador con la librería vendored (sin servicios externos que vean el token).

#### Scenario: Proveedor imprime y el chofer escanea
- **DADO** un retiro en `ENTREGADO_A_TRANSPORTISTA` con repartidor asignado
- **CUANDO** el proveedor abre el documento del retiro
- **ENTONCES** se emite un enlace nuevo de 48 h para ese repartidor y el documento muestra su QR; al escanearlo el chofer llega a la página de acciones (salir en ruta con ETA, incidencia, entregar).

#### Scenario: Retiro en otro estado
- **DADO** un retiro en `APROBADA` (aún sin chofer), `EN_RUTA` o `INGRESADO_A_BODEGA`
- **CUANDO** se abre el documento
- **ENTONCES** no aparece el bloque del QR ni se emite enlace.
