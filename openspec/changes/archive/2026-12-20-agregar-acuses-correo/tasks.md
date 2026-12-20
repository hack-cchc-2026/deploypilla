# Tareas: Acuses de recibo por correo (emisor y recepcionista)

<!-- Un grupo por módulo. Ninguna tarea sin módulo. -->

## correo-ai
- [x] correo-ai.1 `agent/gmail.py`: `meta['messageId']` con el `Message-ID` crudo (además del hash en `id`); `main.py` propaga `messageId` al JSON del bridge (Graph: lo mismo si aplica)
- [x] correo-ai.2 `agent/bridge.php`: función `acuse($m, $status, $idOrden, $reason)` con `SmtpClient` — texto del acuse según resultado, `In-Reply-To`/`References` con `messageId`, encabezado `X-ObraSync-Ack: 1`; mejor esfuerzo (try/catch → log), sin enviar a remitente igual al buzón/`MAIL_USER` ni a correos que traigan `X-ObraSync-Ack` ni a `DUPLICADO`
- [x] correo-ai.3 `agent/bridge.php`: rama `RECEPCIONISTA` en `aplicar()` — si el remitente no es emisor ni proveedor de la OC pero `puedeActuarComo(RECEPCIONISTA)`, permite `estado` ∈ {`ENTREGADO_EN_DESTINO`, `REVISION_CON_DIFERENCIAS`} (+`cantidades`) sobre el pedido del hilo; otros estados → DomainException con las acciones permitidas
- [x] correo-ai.4 Recomendaciones de trazabilidad en el acuse de REVISION según el motivo (PDF faltante, folio, hilo, SKU, remitente sin acciones)

## Cierre
- [x] Aplicar los deltas a `openspec/specs/correo-ai/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-20-agregar-acuses-correo/`
- [x] Verificación en Docker: correo del emisor → acuse APLICADO con OC; correo con faltantes → acuse REVISION con recomendaciones; correo del recepcionista sobre retiro EN_RUTA → ENTREGADO_EN_DESTINO + acuse; correo del recepcionista con estado inválido → REVISION; acuse no se responde a sí mismo
