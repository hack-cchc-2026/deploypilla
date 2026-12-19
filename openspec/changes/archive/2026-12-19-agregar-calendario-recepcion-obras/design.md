# Diseño: Calendario de recepciones

## Datos (`009_obras_calendario.sql`)
`prc.Obras.CapacidadRecepcion TINYINT NULL` (1–20; NULL = sin control, valor de las obras existentes) e índice `IX_OrdenesCompra_ObraVentana (IdObra, VentanaDesde, VentanaHasta)` para buscar traslapes. No hay tabla nueva: la reserva **es** la ventana de la orden.

## Regla (ObrasService, única para toda la app)
`validarReserva(idObra, desde, hasta, exceptoOc)`: toma las órdenes reservantes de la obra que se traslapan con [desde, hasta) y recorre los puntos de inicio; si en algún instante hay `capacidad` o más recepciones simultáneas, hay choque. Devuelve el motivo (con las órdenes en conflicto) y un hueco sugerido: `proponerHueco` recorre hasta 14 días dentro de los horarios de la obra (08:00–18:00 si no define), saltando al término de cada reserva conflictiva, con la misma duración pedida.

## Aplicación
- `PedidosService::validarDatosOc` la usa al crear/editar (422 en `ventanaEntrega`) y, **dentro de la transacción**, vuelve a comprobar con la fila de la obra bloqueada (`UPDLOCK`) → 409 si alguien tomó el hueco en el intertanto.
- `OrquestadorService::evaluarOc`: si choca, agrega a "faltan" el motivo y el hueco libre; `consultar_obra` informa capacidad y próximas recepciones.
- `GET /api/obras/calendario?id=&semana=YYYY-MM-DD[&excepto=ocId]`: horarios, reservas de la semana y capacidad (RBAC heredado de `/obras`).

## Frontend
Vista semanal en `/obras` (botón Calendario): columnas por día, bloques verdes = horario de recepción, azules = reservas (en paralelo si la capacidad es mayor que 1). El formulario de orden muestra las reservas del día elegido.

## Seguridad
Solo administrador y Comprador (RBAC del módulo). Texto dinámico escapado. Sin SQL libre: fechas por prepared statement.
