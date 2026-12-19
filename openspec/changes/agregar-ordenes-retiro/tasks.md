# Tareas: Órdenes de retiro

## pedidos
- [ ] pedidos.50 BD: migración `014_ordenes_retiro.sql` (`Tipo`, `IdOrdenCompraPadre`, estados `EN_EJECUCION` y `CERRADA`, índices; crea el retiro único de las OC existentes)
- [ ] pedidos.51 Servicio: crear retiro con validación de saldo, horario de obra y choques; saldo por producto
- [ ] pedidos.52 Servicio: al validar la OC crear el retiro único o el calendario; paso automático a `EN_EJECUCION` y `CERRADA`
- [ ] pedidos.53 Cierre de la OC con saldo (motivo obligatorio) y auditoría
- [ ] pedidos.54 Riesgo, alertas, enlaces y avisos por retiro; correo al proveedor por cada retiro
- [ ] pedidos.55 API `/api/pedidos/{id}/retiros` (listar y crear) y permisos
- [ ] pedidos.56 Interfaz: OC con retiros anidados, saldo por producto, botón "Nuevo retiro", listados filtrados

## orquestador
- [ ] orquestador.40 Intenciones "crear retiro" y "consultar saldo" y consulta de OC con sus retiros
- [ ] orquestador.41 Ingreso de OC con calendario de entregas

## mensajeria
- [ ] mensajeria.40 Correo: el modelo extrae `entregas` (ventana y cantidades) y se ingresa la OC con su calendario
- [ ] mensajeria.41 Asistente del proveedor (web y Telegram): contexto con retiros, saldo y estado por retiro

## Verificación y cierre
- [ ] Pruebas: saldo y sobre-retiro, OC sin calendario, calendario completo, cierre automático y con saldo, recepción parcial devuelve saldo, migración de OC existentes, alertas por retiro
- [ ] Aplicar el delta a `openspec/specs/pedidos/spec.md` y archivar el cambio
