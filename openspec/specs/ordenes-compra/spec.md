# Spec: Órdenes de compra en PDF

**Slug:** `ordenes-compra` · **Ruta:** `/ordenes-compra` (`/api/ordenes-compra`) · **Schema:** `prc`

## Propósito
Emitir órdenes de compra con el estándar mínimo de OC de la construcción (informe CChC-Gemines 2026, cap. 19) y obtener su documento imprimible para guardarlo como PDF desde el navegador. Lee `prc.OrdenesCompra`, reutiliza la visibilidad por fila y la validación de `pedidos` (`PedidosService::crear`).

## Requirements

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
El sistema DEBE renderizar el documento de una fila `Tipo='COMPRA'` incluyendo el estándar mínimo CChC-Gemines: número de OC, fecha de emisión, emisor, proveedor con contacto, obra de destino con dirección, ventana de entrega, responsable de recepción en obra, productos con cantidad y descripción, plazo de pago en días, observaciones y línea de firma del comprador.

#### Scenario: Documento completo
- **DADO** una OC con proveedor, obra, ventana, responsable, plazo de pago y líneas
- **CUANDO** un usuario autorizado abre `/ordenes-compra/documento?id=<id>`
- **ENTONCES** el documento muestra todos los campos del estándar mínimo y cada línea con su cantidad y descripción.

#### Scenario: OC sin observaciones
- **DADO** una OC sin observaciones
- **CUANDO** se abre su documento
- **ENTONCES** el documento se emite igualmente y el resto de los campos obligatorios aparece completo.

### Requirement: Documento de orden de retiro
El sistema DEBE renderizar una fila `Tipo='RETIRO'` con un formato propio de orden de retiro: número del retiro (`<OC>-R<n>`), número de la OC padre, proveedor o bodega de origen con contacto, obra de destino con dirección, ventana de retiro, responsable de recepción en obra, transportista y/o repartidor asignado, productos con las cantidades del retiro, estado del retiro, observaciones y líneas de firma para quien entrega en bodega, quien retira y quien recibe en obra.

#### Scenario: Documento de retiro completo
- **DADO** un retiro programado con cantidades, ventana y transportista
- **CUANDO** un usuario autorizado abre `/ordenes-compra/documento?id=<id del retiro>`
- **ENTONCES** el documento muestra el formato de orden de retiro con la OC padre como referencia y las cantidades de ese retiro (no las de la OC completa).

#### Scenario: Retiro sin transportista asignado aún
- **DADO** un retiro recién programado sin repartidor ni transportista informado
- **CUANDO** se abre su documento
- **ENTONCES** el documento se emite igualmente dejando en blanco la línea de quien retira.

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

### Requirement: Emisión de orden de compra
El sistema DEBE permitir a un usuario con permiso POST emitir una orden de compra desde `/ordenes-compra` con el estándar mínimo (obra, proveedor, ventana de entrega, responsable de recepción, plazo de pago y al menos una línea), aplicando la misma validación que `pedidos` (la OC nace en `BORRADOR` con número único) y DEBE ofrecer abrir su documento tras crearla.

#### Scenario: Emisión exitosa
- **DADO** un usuario con rol Comprador (o admin) en `/ordenes-compra`
- **CUANDO** completa el formulario con datos válidos y lo envía
- **ENTONCES** el sistema crea la OC en `BORRADOR`, muestra el número asignado y ofrece abrir el documento imprimible.

#### Scenario: Validación del estándar mínimo
- **DADO** un usuario que envía el formulario sin ventana, sin responsable, con ventana fuera de los horarios de la obra o sin líneas
- **CUANDO** lo envía
- **ENTONCES** el sistema responde 422 con el detalle por campo y no crea la orden.

#### Scenario: Rol sin permiso de emisión
- **DADO** un usuario con permiso GET pero sin POST ni rol emisor
- **CUANDO** llama `POST /api/ordenes-compra`
- **ENTONCES** el sistema responde 403 y no crea nada.

### Requirement: Módulo de solo lectura
El sistema DEBE permitir crear órdenes de compra nuevas (que nacen en `BORRADOR`), pero ni la pantalla ni el documento modifican una OC existente, sus líneas ni su estado.

#### Scenario: Sin mutaciones sobre OC existentes
- **DADO** cualquier usuario con permiso GET sobre el módulo
- **CUANDO** usa el listado y el documento de una OC ya creada
- **ENTONCES** la OC, sus líneas, eventos y estado permanecen sin cambios.

#### Scenario: Creación permitida
- **DADO** un usuario con permiso POST y rol emisor
- **CUANDO** emite una orden nueva
- **ENTONCES** el sistema la crea en `BORRADOR` y registra el evento inicial y la auditoría correspondiente.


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
