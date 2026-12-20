# Tareas: QR de inicio de ruta en el documento del retiro

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## ordenes-compra
- [x] ordenes-compra.1 Vendor `qrcode-generator` (JS, MIT) en `public/assets/js/vendor/qrcode.js`
- [x] ordenes-compra.2 `OrdenesCompraController::documento`: si el doc es `RETIRO` en estado `ENTREGADO_A_TRANSPORTISTA` → `emitirParaSistema` para `IdRepartidor` y pasar `qrEnlace` a la vista
- [x] ordenes-compra.3 `retiro.php`: bloque QR (imagen + URL + instrucción) junto a las firmas, script vendor solo cuando hay `qrEnlace`

## Cierre
- [x] Aplicar el delta a `openspec/specs/ordenes-compra/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-qr-inicio-ruta/`
- [x] Verificación en Docker: abrir el documento de un retiro `ENTREGADO_A_TRANSPORTISTA` → QR visible; abrir la URL → página del repartidor con "Salir en ruta"; retiro en `APROBADA`/`EN_RUTA`/cerrado → sin QR
