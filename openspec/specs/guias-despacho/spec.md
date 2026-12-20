# Spec: Guías de despacho

## Propósito
Revisar las guías de despacho que el proveedor envía por correo (`prc.DocumentosCorreo` tipo `GUIA`), listándolas por orden de compra y mostrando cada una en un formato estándar imprimible con verificación de integridad del PDF original. Módulo de solo lectura.

### Requirement: Listado de guías de despacho
El sistema DEBE mostrar en `/guias-despacho` las guías de despacho recibidas cuya OC asociada es visible para el usuario autenticado, con folio, número de OC (o retiro), proveedor, obra, remitente del correo y fecha de recepción.

#### Scenario: Usuario ve sus guías
- **DADO** un usuario autenticado con permiso GET sobre `/guias-despacho`
- **CUANDO** abre el módulo
- **ENTONCES** ve las guías cuya OC asociada la visibilidad por fila le permite ver, con una acción para abrir el documento de cada una.

#### Scenario: Usuario sin permiso
- **DADO** un usuario sin permiso GET sobre `/guias-despacho`
- **CUANDO** intenta abrir el módulo o la API
- **ENTONCES** el sistema responde 403 y no muestra la opción en el menú.

### Requirement: Documento en formato estándar de guía de despacho
El sistema DEBE renderizar la guía recibida incluyendo: folio de la guía, proveedor emisor, obra de destino con dirección, OC o retiro asociado (con su número), fecha de recepción del correo, remitente y asunto del correo de origen, contenido extraído del PDF (ítems y cantidades cuando el texto lo permite), la huella SHA-256 del PDF original para verificación de integridad, un enlace para ver o descargar el PDF original cuando el adjunto está almacenado, y líneas de verificación para quien recibe en obra.

#### Scenario: Documento completo
- **DADO** una guía registrada con OC asociada y texto extraído disponible
- **CUANDO** un usuario autorizado abre `/guias-despacho/documento?id=<id>`
- **ENTONCES** el documento muestra todos los campos del formato estándar, incluida la huella de integridad.

#### Scenario: Guía con PDF original almacenado
- **DADO** una guía cuyo adjunto quedó almacenado en `prc.AdjuntosCorreo`
- **CUANDO** un usuario autorizado abre el documento
- **ENTONCES** aparece el enlace "Ver PDF original" que abre el archivo recibido.

#### Scenario: Guía sin texto extraído
- **DADO** una guía cuyo correo no trajo texto extraíble del PDF
- **CUANDO** se abre su documento
- **ENTONCES** el documento se emite igualmente indicando que no hay contenido extraído, con el resto de los campos completo.

### Requirement: Impresión y guardado como PDF
El sistema DEBE permitir imprimir el documento o guardarlo como PDF usando la función del navegador, sin chrome de la aplicación, y DEBE sugerir el folio de la guía como nombre de archivo.

#### Scenario: Imprimir documento
- **DADO** el documento abierto de una guía
- **CUANDO** el usuario presiona "Imprimir / Guardar como PDF"
- **ENTONCES** se abre el diálogo de impresión mostrando solo el documento y el navegador sugiere el folio como nombre de archivo.

### Requirement: Control de acceso al documento
El sistema DEBE exigir sesión y permiso GET para abrir el documento y DEBE verificar que la OC asociada a la guía es visible para el usuario (403 si no lo es, 404 si la guía no existe).

#### Scenario: Guía de OC no visible
- **DADO** una guía cuya OC no es visible para el usuario
- **CUANDO** intenta abrir su documento
- **ENTONCES** el sistema responde 403.

#### Scenario: Guía inexistente
- **DADO** un identificador de guía inexistente
- **CUANDO** el usuario abre el documento
- **ENTONCES** el sistema responde 404.

### Requirement: Módulo de solo lectura
El sistema DEBE tratar el módulo como de solo lectura: ni la pantalla ni el documento modifican la guía, la OC asociada ni el registro del correo.

#### Scenario: Sin mutaciones
- **DADO** cualquier usuario con permiso GET sobre el módulo
- **CUANDO** usa la pantalla y el documento
- **ENTONCES** la guía, su OC asociada, eventos y estado permanecen sin cambios.
