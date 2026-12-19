# Propuesta: Orquestador por enlace (botón de check, chat y chat de voz)

## Módulos afectados
- `pedidos` — existente. Se agrega el orquestador por enlace. No hay módulo nuevo.

## Por qué
El informe CChC-Gemines 2026 muestra que el seguimiento vive en correo (93%) y WhatsApp (88%) porque quien está en terreno (bodega, camión, recepción) no va a abrir un sistema con usuario y contraseña. Para que la información llegue *en el momento* (informe cap. 10: aviso de despacho, hora estimada de llegada, alerta temprana), el paso que le toca a cada persona debe poder resolverse desde el celular en segundos: **un toque** cuando no hace falta ningún dato, y **conversando (escrito o por voz)** cuando sí.

## Qué cambia
- **Enlace de acción**: una URL (`/o/{token}`) para UNA persona y UN pedido, sin contraseña, que vence (48 h) y se puede revocar. Se genera desde el pedido ("Enlace al celular") o llega sola en los avisos al proveedor.
- **La página decide según el estado del pedido:**
  - **CHECK**: el paso no necesita datos → botón grande de check (doble toque para confirmar).
  - **CHAT**: el paso necesita ETA, cantidades o motivo → chat de texto y de voz; el asistente propone y la persona confirma (botón o diciendo "confirmo").
  - **CONSULTA**: no le toca actuar → consulta el estado ("¿cómo va?").
  - **FINAL**: pedido cerrado.
- **Consultar y cambiar el estado** con las mismas reglas que la aplicación: misma máquina de estados, mismos permisos del usuario, mismo registro inmutable. Canales nuevos en el registro: `ENLACE` (check) y `VOZ` (propuesta confirmada por voz).
- **Solo pasos operativos** (bodega, transportista, recepción). Aprobar, rechazar o devolver una OC exige iniciar sesión.

## Decisiones tomadas
- **El enlace es una credencial**: token de 256 bits, solo se guarda su hash, no revela si existe o venció, vence y se revoca. El riesgo de reenvío se acepta y se mitiga (vigencia corta, alcance a un pedido y a pasos operativos, auditoría).
- **El check no admite pasos con datos**: se rechaza en el servidor, no solo en la pantalla.
- **La consulta se responde con datos del sistema, no con el modelo**: el modelo solo clasifica la intención; la respuesta está armada por el servidor, así que la voz nunca "inventa" un estado.
- **Voz con las APIs nativas del navegador** (reconocimiento y síntesis); sin librerías ni servicios externos. Requiere HTTPS o localhost; en navegadores sin soporte queda el chat de texto.

## Impacto
- BD: migración `005_pedidos_enlaces.sql` (`prc.PedidosEnlaces`; canales `ENLACE` y `VOZ` en el registro de eventos).
- Backend: `EnlacesService`, `EnlaceController`; rutas públicas `/o/{token}` y `/api/enlace/*`; emisión autenticada `POST /api/pedidos/enlace` y `GET /api/pedidos/enlace/destinatarios`.
- Frontend: `enlace.js`/`enlace.css` y vista `enlace.php` (sin dependencias); botón "Enlace al celular" en el detalle del pedido.
- Seguridad/RBAC: **rutas públicas nuevas** (la credencial es el token); la emisión usa el RBAC de `/pedidos`.

## Fuera de alcance
- Envío del enlace por WhatsApp, correo o SMS (hoy se copia o llega en el chat del proveedor).
- Aprobaciones por enlace; reconocimiento de voz propio (sin navegador compatible); código QR.
