## Purpose
Los adjuntos PDF que llegan por el pipeline del agente quedan almacenados con su contenido binario y se pueden descargar desde la revisión de correos.

## ADDED Requirements

### Requirement: Almacenamiento del adjunto recibido por el agente
El sistema DEBE guardar cada adjunto que el agente clasifica en `prc.AdjuntosCorreo` con su contenido binario, nombre, tipo, tamaño y hash SHA-256, enlazado al `CorreosAI` de origen y, cuando el correo se aplica a una orden, a su `IdOrdenCompra`.

#### Scenario: Correo con guía de despacho
- **DADO** un correo del proveedor con un PDF de guía de despacho
- **CUANDO** el agente lo clasifica y `bridge.php` lo aplica
- **ENTONCES** el PDF queda en `prc.AdjuntosCorreo` enlazado al `CorreosAI` y a la OC, y su hash coincide con la `Huella` del `DocumentosCorreo` registrado.

#### Scenario: Adjunto que no es documento de la OC
- **DADO** un correo con un adjunto que el agente no clasifica como documento de la orden
- **CUANDO** se procesa
- **ENTONCES** el adjunto se guarda igualmente enlazado al `CorreosAI`, sin `DocumentosCorreo`.

### Requirement: Descarga del adjunto almacenado
El sistema DEBE servir el adjunto en `GET /correo-ai/adjunto?id=<id>` con su `Content-Type` real y `Content-Disposition` con el nombre original saneado, exigiendo sesión y que la OC enlazada sea visible para el usuario, o permiso GET sobre `correo-ai` cuando no hay OC enlazada.

#### Scenario: Usuario autorizado descarga
- **DADO** un adjunto almacenado de una OC visible
- **CUANDO** el usuario abre la URL de descarga
- **ENTONCES** recibe el archivo con su nombre y tipo originales.

#### Scenario: Sin acceso
- **DADO** un adjunto cuya OC no es visible para el usuario (o sin sesión)
- **CUANDO** intenta descargarlo
- **ENTONCES** el sistema responde 403 (o 401 sin sesión); con id inexistente responde 404.

### Requirement: Enlace de descarga en la revisión
El sistema DEBE mostrar en la revisión de correos (`/correo-ai`) un enlace de descarga por cada adjunto almacenado del mensaje, manteniendo el texto extraído visible.

#### Scenario: Revisar un correo con adjunto
- **DADO** un correo con adjunto almacenado
- **CUANDO** el usuario expande el mensaje en `/correo-ai`
- **ENTONCES** ve el enlace de descarga del archivo además del texto extraído.
