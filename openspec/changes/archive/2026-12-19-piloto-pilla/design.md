# Integración
## pedidos
GET /api/pedidos protegido por sesión y permiso GET. El piloto devuelve únicamente ejemplos de PILLA. El archivo config/pedidos.demo.json define el formato de data.pedidos. Fechas ISO con zona, horas mostradas en Santiago. La llegada es estimada o efectiva según el estado.
Para datos reales reemplazar la lectura del JSON en PedidosModel con una consulta a la vista SQL o API del equipo de despachos. Resolver empresa desde la sesión y membresía verificada en servidor, rechazar si falta y filtrar antes de devolver filas. Probar aislamiento con dos empresas antes de habilitar datos reales. Actualizar vuelve a solicitar la lista.
## proveedores
GET /api/proveedores comparte la respuesta y requiere su propio permiso. Ambos permisos dan acceso a los mismos detalles. El directorio se calcula desde los pedidos recibidos.
