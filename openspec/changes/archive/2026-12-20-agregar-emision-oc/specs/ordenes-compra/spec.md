## ADDED Requirements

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

## MODIFIED Requirements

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
