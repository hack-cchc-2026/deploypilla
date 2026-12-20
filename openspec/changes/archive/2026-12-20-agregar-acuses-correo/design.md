# Diseño: Acuses de recibo por correo

**Módulo:** `correo-ai`

## Contexto
`agent/bridge.php::aplicar()` hoy acepta dos tipos de actor: el emisor interno (`OC_BUYERS` + `EMISOR`, crea la OC) y el proveedor de la OC (`BODEGA_ORIGEN`, novedades/retiros/guías). `importar()` guarda el correo en `prc.CorreosAI` con estado `APLICADO`/`REVISION` y motivo. El agente nunca envía respuesta: no usa `SmtpClient` ni `MensajeriaService::enviar` (este último exige un `Contacto`, y el emisor/recepcionista son *usuarios*, no contactos).

## Decisiones
- **`SmtpClient` directo, no la cola de mensajería**: el destinatario del acuse es el remitente del correo (un usuario o un contacto, según el caso) y debe responder *en el mismo hilo* — `SmtpClient::enviar()` ya acepta `In-Reply-To`/`References`. La cola de `MensajeriaService` está pensada para conversaciones con contactos y no enhebra. Alternativa descartada: crear contactos ficticios por usuario para usar la cola (ruido de datos, sin threading).
- **`Message-ID` real en el meta**: `gmail.py::decode()` hoy hashea el Message-ID en `meta['id']`. Se agrega `meta['messageId']` con el valor crudo para construir `References`. Sin él el acuse se envía igual, solo con `RE: <asunto>` (Gmail enhebra por asunto, peor). `main.py` debe propagarlo al JSON que va al bridge.
- **Acuse de mejor esfuerzo post-import**: se envía **después** de la transacción, con el resultado (`status`, `order`, `reason`) ya conocido. Un fallo de SMTP nunca marca el correo como fallido ni revierte lo aplicado; se registra en el log del worker.
- **Tres actores en el hilo**: `aplicar()` gana una rama `RECEPCIONISTA` — si el remitente no es emisor-autorizado ni el proveedor de la OC, pero `usuario($sender)` tiene actor `RECEPCIONISTA` y `puedeActuarComo` lo permite, se acepta la transición. Estados permitidos por correo para recepcionista: `ENTREGADO_EN_DESTINO`, `REVISION_CON_DIFERENCIAS` (con `cantidades` observadas si vienen). Otros estados → REVISIÓN ("acción no permitida por correo para recepción").
- **Contenido del acuse**: plantilla corta en texto plano. APLICADO → número de OC/retiro, estado resultante, próximos pasos (qué le toca a cada actor). REVISION → motivo + recomendaciones de trazabilidad (adjuntar PDF legible, folio visible en asunto/documento, responder en el mismo hilo, cantidades por SKU).
- **No se responde a `DUPLICADO`** salvo que sea el primer procesamiento real (el correo duplicado no genera spam al remitente).

## Modelo de datos
Sin cambios. El envío queda evidenciado en el log del worker; el correo de acuse vuelve al buzón solo si alguien responde (y ahí el `trusted`/`duplicado`/`hilo` normales deciden).

## API
| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| — | — | — | Sin endpoints nuevos: el acuse es un efecto del pipeline del agente. |

## UI
Sin cambios. Opcional en el futuro: columna "acuse enviado" en la bandeja.

## Riesgos
- **Bucle de correo**: si el buzón se auto-responde. Mitigación: el acuse va al *remitente* del correo procesado, nunca al buzón; y los propios acuses del sistema no están en `GMAIL_SENDERS` como actores... el buzón sí podría estarlo — el From del acuse es `MAIL_USER`, que no es `GMAIL_MAILBOX` salvo misma cuenta; si es la misma cuenta, el acuse podría entrar como correo nuevo sin `oc` en fields → REVISIÓN con acuse de vuelta = bucle. Mitigación: marcar el acuse con un encabezado propio (`X-ObraSync-Ack: 1`) y no responder correos que lo traigan; además no responder a remitente == MAIL_USER/buzón.
- **Suplantación del recepcionista**: mitigada por `trusted` (GMAIL_SENDERS + DMARC pass) y cuenta activa con el rol.
