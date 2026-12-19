# Cambio: Cada enlace del Orquestador está asociado a un número de orden de compra

**Módulo:** `orquestador` (usa `pedidos`)

## Problema
Un enlace abría una conversación "en blanco": no se sabía de qué orden era, no aparecía ningún número en la ventana del Orquestador ni en la conversación, y para corregir una orden había que acordarse de su número y nombrarlo.

## Cambio
- Al **generar un enlace** se asocia un número de orden de compra, a elegir:
  - **Orden nueva**: se **reserva el próximo número** (por una secuencia propia: nadie más puede tomarlo). Cuando la conversación ingresa la orden, nace con ese número y queda en borrador.
  - **Orden existente** en borrador o devuelta por el aprobador: el enlace abre directamente esa orden para corregirla y reenviarla.
- El número y el estado de la orden aparecen en la **lista del Orquestador** (Reservada, Borrador, Devuelta al emisor, Pendiente de aprobación…, en vivo) y en el **encabezado de la conversación**.
- Dentro de la conversación, "modifica", "cambia la ventana" o "reenvía" se refieren por defecto a la orden del enlace, sin decir su número. Un enlace corresponde a una orden: para otra orden se genera otro enlace.
- La numeración de órdenes pasa a una **secuencia de SQL Server** (continúa desde el último número), que además evita choques entre un número reservado y una orden creada mientras tanto.
