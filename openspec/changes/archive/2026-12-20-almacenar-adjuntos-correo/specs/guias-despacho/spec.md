## Purpose
El documento de la guía de despacho enlaza al PDF original cuando el adjunto está almacenado.

## MODIFIED Requirements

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
