# Diseño: Órdenes de retiro

## Decisión principal: el retiro es una fila de `prc.OrdenesCompra`
Se agregan a `prc.OrdenesCompra` dos columnas:
- `Tipo` (`COMPRA` | `RETIRO`, por defecto `COMPRA`).
- `IdOrdenCompraPadre` (FK a la misma tabla; solo en los retiros).

Un retiro **es** una fila `Tipo = RETIRO` con su propio `NumeroOC` (`OC-2026-00010-R1`, `-R2`…), su ventana, ETA, estado, líneas y eventos. Así la máquina de estados, los eventos inmutables, las alertas, los enlaces de acción, el chat, la visibilidad por fila y el cálculo de riesgo **siguen funcionando sin cambios**, porque ya operan sobre `IdOrdenCompra`.

**Alternativa descartada:** tablas nuevas `OrdenesRetiro` y `OrdenesRetiroDetalle` y volver a apuntar eventos, alertas y enlaces al retiro. Es más "limpio" pero obliga a reescribir `PedidosService`, `EnlacesService`, el asistente y la interfaz; mucho más riesgo para el mismo resultado.

## Estados
- **OC (`COMPRA`):** `BORRADOR → PENDIENTE_APROBACION → APROBADA` (+ `RECHAZADA`, `DEVUELTA_EMISOR`) como hoy; luego `EN_EJECUCION` (hay retiros en curso) y `CERRADA` (todo recibido o cierre con saldo). La OC **no** recorre los estados de bodega, ruta y recepción: eso lo hace cada retiro.
- **Retiro (`RETIRO`):** nace en `APROBADA` (la validación ya se hizo en la OC) y recorre la máquina actual hasta `INGRESADO_A_BODEGA`.
- `EN_EJECUCION` y `CERRADA` son estados nuevos del CHECK de `EstadoActual`; pasan solos (los cambia el sistema, no una persona) y quedan en la línea de tiempo con actor "sistema".

## Cantidades y saldo
- `OrdenesCompraDetalle` de la OC conserva `CantidadSolicitada` = **pactada**.
- Los retiros tienen sus propias líneas (`CantidadSolicitada` = la del retiro).
- Saldo por producto = pactada − suma de retiros no rechazados (programado) ; recibido = suma de `CantidadRecibida` de los retiros ingresados.
- Un retiro no puede superar el saldo programable (409). Una recepción parcial o rechazada devuelve la cantidad faltante al saldo.

## Ventana y obra
- La **ventana de la OC** pasa a ser el **plazo total de entrega** (desde–hasta) y no reserva la agenda de la obra.
- Cada **retiro** sí valida horario de recepción de la obra y choques de ventana (`ObrasService::validarVentana` y `validarReserva`), como hoy una OC.

## Flujo
1. Ingreso de la OC (Orquestador, pantalla o correo), opcionalmente con **calendario de entregas** (`entregas: [{ventana, items}]`).
2. Validación (Aprobador) de la OC. Segregación de funciones sin cambios.
3. Al validarse: si traía calendario, se crean sus retiros; si no, se crea **un retiro único** con todo y la ventana de la OC. La OC pasa a `EN_EJECUCION`.
4. El Comprador puede **agregar retiros** mientras haya saldo (Orquestador, pantalla o correo).
5. Cada retiro avanza con sus enlaces y avisos. El proveedor recibe un correo por cada retiro creado, con su enlace.
6. Al ingresar a bodega el último saldo, la OC pasa a `CERRADA`. El Comprador puede cerrarla antes, indicando el motivo.

## Impacto en otros módulos
- **orquestador:** nuevas intenciones "crear retiro" y "consultar saldo"; la consulta de una OC muestra sus retiros y su saldo.
- **mensajeria:** el correo puede traer el calendario de entregas (el modelo extrae `entregas`); el asistente del proveedor recibe los retiros con su saldo y estado.
- **dashboard / indicadores / alertas:** el riesgo y los atrasos se calculan por **retiro**; la OC muestra el peor estado de sus retiros.

## Migración de datos
Las OC existentes son `COMPRA` con un retiro único creado automáticamente con sus mismas líneas y eventos (los eventos ya existentes quedan en el retiro). Migración idempotente.

## Riesgos
- Listados y filtros de Pedidos mezclan hoy OC y entregas; hay que mostrar la OC con sus retiros anidados y filtrar los retiros por defecto.
- Los números de OC y retiro deben seguir siendo únicos y legibles para los agentes de IA.
