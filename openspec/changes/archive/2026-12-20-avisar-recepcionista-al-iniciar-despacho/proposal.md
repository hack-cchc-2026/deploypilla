# Proposal

## Why
El responsable de recepción necesita su enlace cuando el transportista inicia el despacho, aunque no use Telegram. Hoy el inicio de ruta no genera ese correo.

## What Changes
- Al confirmar la primera salida a ruta de cada despacho, encolar un correo personal con el botón «Gestionar recepción» y el enlace en texto.
- Resolver el destinatario desde la cuenta asignada a la obra. No inferirlo del nombre en la OC ni enviar el correo a todo el rol.
- Mantener Telegram, el QR del conductor y los permisos de recepción actuales. No reenviar avisos históricos.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
Módulos afectados:
- `pedidos`: detectar la salida efectiva y emitir el enlace de recepción.
- `mensajeria`: entregar el correo al usuario asignado, con control de reintentos.

## Impact
Servicios de transición y enlaces, lectura de la asignación de Obras y cola de correo. Un fallo de notificación no cancela la salida.
