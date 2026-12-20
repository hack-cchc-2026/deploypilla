# Propuesta: Retiros por asistente (conversación y correo)

## Módulos afectados
- `orquestador` — existente
- `mensajeria` — existente

## Por qué
Heredado de `agregar-ordenes-retiro` (archivado): el núcleo de retiros (creación, saldo, estados, documento, correo del proveedor, Telegram) ya está implementado, pero quedaron tres tareas de alcance nuevo — la intención "crear retiro" en la conversación, el ingreso de una OC con calendario de entregas por el orquestador, y la extracción de `entregas` en el pipeline de correo.

## Qué cambia
- `orquestador`: nueva intención "crear retiro" — el usuario pide por chat un retiro de su OC con cantidades por producto y ventana; el asistente llama a `PedidosService::crearRetiro` con el contexto del enlace (canal `AGENTE_IA`) y confirma con el número `<OC>-R<n>` o devuelve el error del servicio (saldo insuficiente, choque de calendario).
- `orquestador`: el alta de una OC por conversación acepta `entregas` (lista de ventana + cantidades por producto); tras crear la OC se programa un retiro por cada entrega.
- `mensajeria`: el pipeline de correo de OCs (`OcCorreoService`) extrae del correo la lista `entregas` (ventana y cantidades por SKU) e ingresa la OC creando un retiro por cada entrega.

## Impacto
- BD: sin migraciones nuevas — usa `prc.OrdenesCompra` (`Tipo='RETIRO'`, `IdOrdenCompraPadre`) y `crearRetiro` existentes.
- Backend: `OrquestadorService` (intención + parámetros), `OcCorreoService`/`agente` (extracción de `entregas`).
- Frontend: sin cambios (la tabla de retiros del detalle ya las muestra).
- Seguridad/RBAC: el contexto del enlace decide el actor; `crearRetiro` exige `EMISOR` y visibilidad — los límites ya impuestos (saldo, horario, choques) se heredan.

## Fuera de alcance
- Crear retiros por correo del proveedor (ya implementado en `agregar-retiro-correo-telegram`).
- Modificar o anular retiros por conversación.
