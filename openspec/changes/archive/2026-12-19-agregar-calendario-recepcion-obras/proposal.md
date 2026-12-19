# Propuesta: Calendario de recepciones por obra (evitar choques)

**Módulo:** `obras` (existente) · **Ruta:** `/obras`, `/api/obras/calendario` · **Schema:** `prc`

## Problema
Los horarios de recepción dicen *cuándo* puede recibir una obra, pero nada impide que dos o más proveedores reciban la **misma hora**: la bodega no da abasto, los camiones esperan en la calle y las recepciones se hacen apuradas o se pierden. Hoy cada orden pide su ventana sin saber qué otra ya está agendada.

## Cambio propuesto
1. **Calendario de recepciones de la obra** (vista semanal): muestra los horarios de recepción y, sobre ellos, las ventanas ya reservadas por las órdenes (número, proveedor, estado).
2. **Cada orden reserva su ventana** en el calendario de su obra. Una ventana que choca con otra reserva se **rechaza** indicando con qué orden choca y **proponiendo el próximo espacio libre**.
3. **Capacidad de recepción** por obra: cuántas recepciones puede atender a la vez (1 = sin traslapes). "Sin control" para obras que no lo necesitan (las existentes quedan así: compatibilidad).
4. **Los agentes y la pantalla de pedidos lo usan**: el orquestador no ingresa una orden que choca y ofrece el hueco libre; el formulario de orden muestra lo ya ocupado del día elegido.
5. **Sin carreras**: la reserva se vuelve a comprobar dentro de la transacción con la obra bloqueada, para que dos compradores no tomen el mismo hueco a la vez.

## Qué reserva y qué no
Reservan todas las órdenes no cerradas (incluido el borrador, para evitar que dos compradores tomen el mismo hueco). No reservan las rechazadas ni las ya recibidas/ingresadas.

## Fuera de alcance
Bloqueos manuales por feriado o mantención, arrastrar y soltar para reagendar, notificar al proveedor un hueco alternativo.
