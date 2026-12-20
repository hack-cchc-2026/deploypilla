# Propuesta: QR de inicio de ruta en el documento del retiro

## Módulos afectados
- `ordenes-compra` — existente

## Por qué
El transportista puede iniciar la ruta desde el enlace que le llega por Telegram (`/o/{token}`), pero eso exige que sea usuario con Telegram vinculado. El proveedor necesita una vía física: **mostrar un QR en el documento imprimible del retiro** que el chofer escanea con su celular al retirar — el QR contiene el mismo enlace de acción, así inicia la ruta (y reporta la entrega) sin contraseña ni Telegram.

## Qué cambia
- `ordenes-compra`: en el documento del retiro, solo cuando el retiro está `ENTREGADO_A_TRANSPORTISTA` — listo para ser recogido por el transportista — se emite un enlace `/o/{token}` para el repartidor asignado y se dibuja su QR junto a las firmas; escanearlo abre la página de acciones del repartidor (salir en ruta, incidencia, entregado).

## Impacto
- Backend: `OrdenesCompraController::documento` emite el enlace con `EnlacesService::emitirParaSistema` (mismo mecanismo del aviso por Telegram) y lo pasa a la vista solo si aplica.
- Frontend: `retiro.php` dibuja el QR con `qrcode-generator` (JS vendored, MIT, ~20 KB — sin Composer/npm ni servicios externos que expongan el token).
- Sin cambios de BD ni de flujo: el QR es otra forma de entregar el enlace existente.
- Seguridad: cada impresión del documento emite un token nuevo de 48 h (igual que el aviso de Telegram); el enlace actúa con el rol del repartidor asignado y no expone datos a terceros.

## Fuera de alcance
- QR en la OC de tipo compra (se puede sumar luego igual).
- Envío del enlace por SMS/WhatsApp (otro canal, cambio aparte).
