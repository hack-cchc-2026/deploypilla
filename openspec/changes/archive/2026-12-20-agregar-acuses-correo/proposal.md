# Propuesta: Acuses de recibo por correo (emisor y recepcionista)

## Módulos afectados
- `correo-ai` — existente

## Por qué
Hoy el agente solo escribe en la base: procesa el correo del emisor y calla. El emisor nunca sabe si su orden ingresó ni qué le faltó, y el recepcionista no puede confirmar la recepción por correo — el bridge solo acepta como actores al proveedor de la OC (`BODEGA_ORIGEN`) o a emisores de `OC_BUYERS`, así que un correo del recepcionista cae siempre en REVISIÓN. El flujo pactado exige dos acuses: confirmación al emisor al ingresar la OC (con recomendaciones de trazabilidad cuando falte algo) y acuse de recepción del pedido respondiendo por correo con copia al buzón del sistema.

## Qué cambia
- `correo-ai`: tras procesar un correo, el bridge responde **en el mismo hilo** — acuse de ingreso (APLICADO, con número de OC/retiro y estado) o motivo de revisión (REVISION, con el motivo y recomendaciones: adjuntar el PDF, indicar el folio, responder en el hilo). El envío es de mejor esfuerzo: si SMTP no está configurado o falla, el procesamiento ya aplicado no se revierte y queda en el registro.
- `correo-ai`: el remitente con actor `RECEPCIONISTA` se acepta como tercer tipo de actor del hilo (además de emisor y proveedor): puede informar `ENTREGADO_EN_DESTINO` o `REVISION_CON_DIFERENCIAS` sobre la OC/retiro del hilo, y recibe acuse de vuelta.
- `correo-ai`: `gmail.py` incluye el `Message-ID` real en el meta del mensaje para que el acuse enhebre correctamente (`In-Reply-To`/`References`).

## Impacto
- BD: sin migraciones. Se aprovechan `prc.CorreosAI` (hilo/remitente), `prc.DocumentosCorreo` y `prc.AdjuntosCorreo` existentes.
- Backend: `agent/bridge.php` (acuse + rama recepcionista), `agent/gmail.py` (Message-ID), `agent/main.py` (propagar messageId si aplica). Reutiliza `SmtpClient` (config `MAIL_*`).
- Frontend: sin cambios (la bandeja ya muestra estado y motivo).
- Seguridad/RBAC: el acuse solo se envía a remitentes ya verificados (`trusted`) o con motivo legible si la revisión fue por datos — nunca se revela información de la OC a remitentes que no correspondan. La rama recepcionista exige cuenta activa con rol recepcionista (`puedeActuarComo`).

## Fuera de alcance
- Botones inline nativos de Telegram (el enlace `/o/{token}` ya ofrece las acciones).
- Acuses por otros canales (WhatsApp).
