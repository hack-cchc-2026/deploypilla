# Cambio: Abrir un enlace vigente desde la pantalla del Orquestador

**Módulo:** `orquestador`

## Problema
La URL de un enlace se mostraba una sola vez (solo se guardaba su hash). Si la persona cerraba la ventana, no había forma de volver a abrir un enlace que seguía vigente: había que generar otro.

## Cambio
- Cada enlace nuevo guarda además su token **cifrado** (AES-256-GCM, clave derivada de `TOKEN_SECRET`) en `TokenCifrado`. La validación y la búsqueda siguen usando únicamente el hash.
- Botón **Abrir** en cada enlace vigente: pide la URL a `GET /api/orquestador/abrir?id=` y la abre en una pestaña nueva. Si venció o fue revocado, responde 410 y la lista se refresca; si se emitió antes de este cambio, no es reabrible (409).
- Solo lo puede usar quien lo emitió, su destinatario o un administrador; queda en auditoría (`ORQUESTADOR_ENLACE_ABIERTO`).

## Decisión de seguridad
Guardar el token cifrado es un compromiso: una filtración de la base **sola** no revela enlaces (falta `TOKEN_SECRET`), pero quien tenga base y secreto sí podría reconstruirlos mientras estén vigentes (12 h por defecto). Se acepta por la comodidad operativa y porque el enlace ya es de corta vida y revocable.
