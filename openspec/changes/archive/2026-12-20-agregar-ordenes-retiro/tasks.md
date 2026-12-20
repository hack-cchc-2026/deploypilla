# Tareas: Órdenes de retiro

## pedidos
- [x] pedidos.50 BD: migración `021_ordenes_retiro.sql` (`Tipo`, `IdOrdenCompraPadre`, `MotivoCierre`, estados `EN_EJECUCION` y `CERRADA`, índices; sin migración de datos)
- [x] pedidos.51 Servicio: crear retiro con validación de saldo, horario de obra y choques; saldo por producto
- [x] pedidos.52 Servicio: el primer retiro pasa la OC a `EN_EJECUCION`; cierre automático a `CERRADA` (sin retiro único automático)
- [x] pedidos.53 Cierre de la OC con saldo (motivo obligatorio) y auditoría
- [x] pedidos.54 Riesgo, alertas, enlaces y avisos por retiro; correo al proveedor por cada retiro
- [x] pedidos.55 API `POST /api/pedidos/retiros` y `POST /api/pedidos/cierre` (el listado va en el detalle) y permisos
- [x] pedidos.56 Interfaz: OC con retiros anidados, saldo por producto, botón "Nuevo retiro", listados filtrados

## orquestador
- [>] orquestador.40 Intenciones "crear retiro" y "consultar saldo" (hecho: la consulta de OC muestra retiros y saldo y reconoce `OC-…-R1`; la intención "crear retiro" se movió al cambio `agregar-retiros-por-asistente`)
- [>] orquestador.41 Ingreso de OC con calendario de entregas (movida a `agregar-retiros-por-asistente`)

## mensajeria
- [>] mensajeria.40 Correo: el modelo extrae `entregas` (ventana y cantidades) y se ingresa la OC con su calendario (movida a `agregar-retiros-por-asistente`)
- [x] mensajeria.41 Asistente del proveedor (web y Telegram): cada retiro aparece como su propia orden en el contexto

## Verificación y cierre
- [x] Pruebas (23/23 con base revertida): saldo y sobre-retiro, cierre automático y con saldo, recepción parcial devuelve saldo, OC clásica intacta, sin riesgo en la OC en ejecución, avisos al proveedor
- [x] Aplicar el delta a `openspec/specs/pedidos/spec.md` y archivar el cambio
