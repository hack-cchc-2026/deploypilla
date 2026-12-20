## Purpose
Emitir el documento imprimible de una orden de compra conforme al estándar mínimo de OC de la construcción (informe CChC-Gemines 2026, cap. 19), para imprimirlo o guardarlo como PDF desde el navegador.

## ADDED Requirements

### Requirement: Listado de órdenes de compra
El sistema DEBE mostrar en `/ordenes-compra` las órdenes de compra visibles para el usuario autenticado, con número, obra, proveedor, estado y ventana de entrega.

#### Scenario: Comprador ve sus órdenes
- **DADO** un usuario autenticado con permiso GET sobre `/ordenes-compra`
- **CUANDO** abre el módulo
- **ENTONCES** ve las OC que la visibilidad por fila le permite, con una acción para abrir el documento de cada una.

#### Scenario: Usuario sin permiso
- **DADO** un usuario sin permiso GET sobre `/ordenes-compra`
- **CUANDO** intenta abrir el módulo o la API
- **ENTONCES** el sistema responde 403 y no muestra la opción en el menú.

### Requirement: Documento conforme al estándar mínimo
El sistema DEBE renderizar el documento de la OC incluyendo el estándar mínimo CChC-Gemines: número de OC, fecha de emisión, emisor, proveedor con contacto, obra de destino con dirección, ventana de entrega, responsable de recepción en obra, productos con cantidad y descripción, plazo de pago en días, observaciones y línea de firma del comprador.

#### Scenario: Documento completo
- **DADO** una OC con proveedor, obra, ventana, responsable, plazo de pago y líneas
- **CUANDO** un usuario autorizado abre `/ordenes-compra/documento?id=<id>`
- **ENTONCES** el documento muestra todos los campos del estándar mínimo y cada línea con su cantidad y descripción.

#### Scenario: OC sin observaciones
- **DADO** una OC sin observaciones
- **CUANDO** se abre su documento
- **ENTONCES** el documento se emite igualmente y el resto de los campos obligatorios aparece completo.

### Requirement: Impresión y guardado como PDF
El sistema DEBE ofrecer en el documento una acción de impresión que invoque el diálogo del navegador con una presentación de impresión limpia (sin menús ni controles de la aplicación), de modo que el usuario pueda imprimir o guardar como PDF.

#### Scenario: Imprimir documento
- **DADO** el documento de una OC abierto
- **CUANDO** el usuario presiona "Imprimir / Guardar como PDF"
- **ENTONCES** se abre el diálogo de impresión y la salida contiene solo el documento (sin barra lateral, botones ni cabecera de la aplicación).

#### Scenario: Nombre de archivo sugerido
- **DADO** el documento de la OC `OC-2026-00001`
- **CUANDO** el usuario guarda como PDF
- **ENTONCES** el navegador sugiere un nombre de archivo que identifica la orden (título de la página con el número de OC).

### Requirement: Control de acceso al documento
El sistema DEBE verificar en el backend que la OC solicitada sea visible para el usuario (misma regla de visibilidad por fila que `pedidos`) antes de renderizar el documento; si no lo es, DEBE responder 403 sin revelar datos.

#### Scenario: Documento de OC ajena
- **DADO** un usuario que no puede ver la OC según la visibilidad por fila
- **CUANDO** abre `/ordenes-compra/documento?id=<id>` de esa OC
- **ENTONCES** el sistema responde 403 y no muestra el documento.

#### Scenario: OC inexistente
- **DADO** un `id` que no existe o corresponde a una OC inactiva
- **CUANDO** se abre el documento
- **ENTONCES** el sistema responde 404.

### Requirement: Módulo de solo lectura
El sistema DEBE tratar el módulo como de solo lectura: ni la pantalla ni el documento modifican la OC, sus líneas ni su estado.

#### Scenario: Sin mutaciones
- **DADO** cualquier usuario con permiso GET sobre el módulo
- **CUANDO** usa la pantalla y el documento
- **ENTONCES** la OC, sus líneas, eventos y estado permanecen sin cambios.
