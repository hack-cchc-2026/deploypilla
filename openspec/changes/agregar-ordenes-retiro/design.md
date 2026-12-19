# Diseño: Órdenes de retiro

## Decisión principal: el retiro es una fila de `prc.OrdenesCompra`
Se agregan a `prc.OrdenesCompra` dos columnas:
- `Tipo` (`COMPRA` | `RETIRO`, por defecto `COMPRA`).
- `IdOrdenCompraPadre` (FK a la misma tabla; solo en los retiros).

Un retiro **es** una fila `Tipo = RETIRO` con su propio `NumeroOC` (`OC-2026-00010-R1`, `-R2`…), su ventana, ETA, estado, líneas y eventos. Así la máquina de estados, los eventos inmutables, las alertas, los enlaces de acción, el chat, la visibilidad por fila y el cálculo de riesgo **siguen funcionando sin cambios**, porque ya operan sobre `IdOrdenCompra`.

**Alternativa descartada:** tablas nuevas `OrdenesRetiro` y `OrdenesRetiroDetalle` y volver a apuntar eventos, alertas y enlaces al retiro. Es más "limpio" pero obliga a reescribir `PedidosService`, `EnlacesService`, el asistente y la interfaz; mucho más riesgo para el mismo resultado.

## Estados
- **OC (`COMPRA`):** `BORRADOR → PENDIENTE_APROBACION → APROBADA` (+ `RECHAZADA`, `DEVUELTA_EMISOR`) como hoy. Una OC **simple** (sin retiros) sigue su recorrido clásico (`EN_REVISION_ORIGEN` … `INGRESADO_A_BODEGA`) sin cambios. **El primer retiro programado** la pasa a `EN_EJECUCION`; desde ahí ya no recorre los estados de bodega, ruta y recepción (lo hace cada retiro) y termina en `CERRADA` (todo recibido o cierre con saldo).
- **Retiro (`RETIRO`):** nace en `APROBADA` (la validación ya se hizo en la OC) y recorre la máquina actual hasta `INGRESADO_A_BODEGA`.
- `EN_EJECUCION` y `CERRADA` son estados nuevos del CHECK de `EstadoActual`; pasan solos (los cambia el sistema, no una persona) y quedan en la línea de tiempo con actor "sistema".

## Cantidades y saldo
- `OrdenesCompraDetalle` de la OC conserva `CantidadSolicitada` = **pactada**.
- Los retiros tienen sus propias líneas (`CantidadSolicitada` = la del retiro).
- Saldo por producto = pactada − suma de retiros no rechazados (programado) ; recibido = suma de `CantidadRecibida` de los retiros ingresados.
- Un retiro no puede superar el saldo programable (409). Una recepción parcial o rechazada devuelve la cantidad faltante al saldo.

## Ventana y obra
- La ventana de la OC se conserva solo como **referencia**; una OC `EN_EJECUCION` o `CERRADA` no reserva el calendario de la obra ni genera riesgo o alertas (`ObrasModel::ESTADOS_LIBRES`, `evaluarRiesgo`). No hay regla de contención: cada retiro se valida por separado.
- Cada **retiro** sí valida horario de recepción de la obra y choques de ventana (`ObrasService::validarVentana` y `validarReserva`), como hoy una OC.

## Flujo
1. Ingreso de la OC (Orquestador, pantalla o correo), opcionalmente con **calendario de entregas** (`entregas: [{ventana, items}]`).
2. Validación (Aprobador) de la OC. Segregación de funciones sin cambios.
3. Al validarse la OC queda `APROBADA`. No se crea ningún retiro automático: el Comprador programa los retiros (el primero mueve la OC a `EN_EJECUCION`). Si no programa ninguno, la OC opera como una compra simple.
4. El Comprador puede **agregar retiros** mientras haya saldo (pantalla y API hoy; Orquestador y correo, pendientes). El retiro nace `APROBADA` (hereda la validación de la OC).
5. Cada retiro avanza con sus enlaces y avisos. El proveedor recibe un correo por cada retiro creado, con su enlace.
6. Al ingresar a bodega el último saldo, la OC pasa a `CERRADA`. El Comprador puede cerrarla antes, indicando el motivo.

## Impacto en otros módulos
- **orquestador:** nuevas intenciones "crear retiro" y "consultar saldo"; la consulta de una OC muestra sus retiros y su saldo.
- **mensajeria:** el correo puede traer el calendario de entregas (el modelo extrae `entregas`); el asistente del proveedor recibe los retiros con su saldo y estado.
- **dashboard / indicadores / alertas:** el riesgo y los atrasos se calculan por **retiro**; la OC muestra el peor estado de sus retiros.

## Migración de datos
Migración `021_ordenes_retiro.sql` (idempotente): agrega `Tipo`, `IdOrdenCompraPadre`, `MotivoCierre`, restricciones y los estados nuevos. **Sin migración de datos:** las OC existentes quedan como `COMPRA` y siguen operando por la máquina clásica.

## Riesgos
- Listados y filtros de Pedidos mezclan hoy OC y entregas; hay que mostrar la OC con sus retiros anidados y filtrar los retiros por defecto.
- Los números de OC y retiro deben seguir siendo únicos y legibles para los agentes de IA.
