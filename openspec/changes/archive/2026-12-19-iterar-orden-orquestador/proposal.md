# Cambio: Corregir y reenviar una orden existente desde el Orquestador

**Módulo:** `orquestador`

## Problema
Una orden devuelta por el aprobador ("Devuelta al emisor") no se podía iterar por conversación: al nombrar su número, el agente lo tomaba como el número de una orden **nueva**, respondía que "ya existe" y mostraba un borrador vacío; tampoco permitía reenviarla.

## Cambio
- Nueva intención `modificar_oc`: carga la orden existente (solo en borrador o devuelta, y solo su emisor) al borrador, muestra el motivo de la devolución y aplica los cambios dichos (ventana, productos, quién recibe, plazo de pago, proveedor, obra).
- Nombrar el número de una orden existente al pedir ingresar, o pedir "volver a enviar" con cambios, se trata como corregir esa orden (no como una nueva).
- Al confirmar, se guardan los cambios con la misma validación de la aplicación (ventana futura, horarios y calendario de la obra, sin chocar consigo misma) y el agente ofrece reenviarla a aprobación.
- El reenvío de una orden devuelta exige comentario: el agente lo arma solo ("se modificó la ventana de entrega y los productos") para el aprobador.
- "Reenviar tal cual" sigue disponible sin pasar por la edición.
- Una orden en otro estado responde con claridad que ya no se puede modificar.
