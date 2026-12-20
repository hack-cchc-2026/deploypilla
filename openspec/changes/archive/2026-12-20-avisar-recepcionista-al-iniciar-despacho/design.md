# Design

## Context
Pedidos centraliza las transiciones. El QR y el enlace de Telegram convergen en la salida a ruta. Obras guarda `IdResponsableRecepcion` separado del nombre histórico. Mensajería usa contactos, no necesariamente vinculados a usuarios.

## Goals / Non-Goals
Enviar una URL personal por despacho, sin depender de la cuenta del transportista ni del vínculo de Telegram. No modificar el reparto de avisos de Telegram, las etapas, los datos de la demo ni la recepción sin chat.

## Decisions
- `pedidos`: usar el evento confirmado `ENTREGADO_A_TRANSPORTISTA` a `EN_RUTA`, no la apertura del QR ni cualquier retorno a ruta. Identificar el despacho por la OC simple o por el retiro, no por la OC padre.
- `pedidos`: comprobar obra, asignación por ID, usuario activo, rol activo, visibilidad y correo válido. Emitir un enlace temporal operativo para ese usuario y despacho, independiente de los enlaces del proveedor y conductor. Revalidar la asignación al utilizar el enlace. Auditar incidencias sin registrar la URL.
- `mensajeria`: reutilizar la cola SMTP con referencia inequívoca al usuario y evento de salida, sin exigir ficha de proveedor ni elegir contactos por nombre. Evitar duplicar el aviso mediante una clave única. Verificar cuenta, dirección, asignación y vigencia antes de cada intento; no entregar a otro usuario si cambian. Mantener el token fuera del historial visible y los registros.

## Risks / Trade-offs
Si la obra solo conserva texto histórico o el correo falla, la salida debe permanecer registrada. Dejar constancia del motivo sin difundir el enlace. Usar pruebas aisladas con SMTP simulado.
