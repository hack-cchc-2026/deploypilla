## Purpose
El documento imprimible distingue el formato de la orden de compra del formato de la orden de retiro.

## MODIFIED Requirements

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

## ADDED Requirements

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
