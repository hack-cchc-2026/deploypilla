# Tareas: Retiros por asistente (conversación y correo)

<!-- Un grupo por módulo. Ninguna tarea sin módulo. Heredadas de agregar-ordenes-retiro (archivado). -->

## orquestador
- [ ] orquestador.1 Intención "crear retiro": el asistente del enlace reconoce el pedido de programar un retiro (cantidades por SKU + ventana), llama a `PedidosService::crearRetiro` con el ctx del enlace (canal `AGENTE_IA`) y confirma con `<OC>-R<n>` o el error del servicio
- [ ] orquestador.2 Alta de OC con calendario: la propuesta del asistente acepta `entregas` (ventana + cantidades); al confirmar el alta crea la OC y un retiro por entrega

## mensajeria
- [ ] mensajeria.1 Correo (`OcCorreoService`/extracción): el modelo extrae `entregas` (ventana desde/hasta + cantidades por SKU) del correo de la OC y, tras crearla, programa un retiro por entrega (canal `CORREO`)

## Cierre
- [ ] Aplicar los deltas a `openspec/specs/{orquestador,mensajeria}/spec.md` y archivar el cambio
- [ ] Verificación en Docker: retiro creado por la conversación del enlace; OC por correo con `entregas` crea los retiros; sobre-saldo → error limpio
