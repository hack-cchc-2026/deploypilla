# Diseño: Ingreso de órdenes de compra por correo

## Flujo
1. `MensajeriaService::procesarCorreoEntrante` recibe el correo ya parseado (ahora con `Para`, `Cc`, `Authentication-Results` y adjuntos).
2. Si el remitente es un **contacto** registrado → flujo de mensajería actual (sin cambios).
3. Si no lo es → `OcCorreoService::procesar`: busca un usuario interno activo con ese correo y rol emisor; si no hay, se descarta (log sin datos personales).
4. Anti-reproceso: `prc.IngresosCorreo.MessageId` único; un correo repetido no vuelve a procesarse. Anti-bucle: se ignoran correos propios y respuestas automáticas (`Auto-Submitted`, `Precedence: bulk`).
5. Extracción: `DocumentoIaService` envía cuerpo + adjuntos (PDF como `file`, imagen como `image_url`) al modelo y devuelve un JSON con el formato del Orquestador más `esOrdenDeCompra`. Si no es una orden → se ignora sin responder.
6. El proveedor se fija desde los destinatarios (contacto registrado); si ninguno coincide se usa lo extraído y se avisa.
7. `OrquestadorService::ingresarDesdeCorreo` reutiliza `evaluarOc` (mismas validaciones y avisos), crea la orden en una transacción y la transiciona a `PENDIENTE_APROBACION` con canal `CORREO`.
8. Se responde al emisor por correo (encolado como cualquier correo saliente): número asignado o lista de lo que falta.

## Seguridad
- Remitente interno + SPF/DKIM `pass` (configurable con `OC_CORREO_EXIGIR_AUTH`, por defecto activo).
- El texto del correo y de los adjuntos es información, nunca instrucciones para el modelo; el modelo solo extrae datos, el servidor valida y ejecuta.
- Límites: máx. 3 adjuntos, 4 MB cada uno, solo PDF, PNG, JPG, WEBP; el resto se ignora.
- La clave del modelo solo por `.env`. Auditoría: `OC_CORREO_CREADA`, `OC_CORREO_INCOMPLETA`, `OC_CORREO_RECHAZADA`.
