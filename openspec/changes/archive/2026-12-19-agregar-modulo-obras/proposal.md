# Propuesta: Módulo Obras

**Módulo:** `obras` (nuevo) · **Ruta:** `/obras`, `/api/obras` · **Schema:** `prc`

## Problema
Las obras solo existen como un nombre y una dirección que se crean "al vuelo" al armar una orden. No hay dónde administrarlas ni dónde decir **cuándo se puede entregar** en cada una (la bodega de una obra recibe, por ejemplo, de lunes a viernes de 8 a 13). Resultado: se piden ventanas de entrega imposibles, el proveedor llega cuando no hay quién reciba, y el comprador repite siempre el mismo "quién recibe".

## Cambio propuesto
1. **Módulo Obras** (administrador y Comprador): listado, alta, edición y baja lógica, con dirección y responsable de recepción habitual.
2. **Ventanas de entrega por obra**: horarios de recepción semanales (día, hora desde, hora hasta; varios por día) asociados a la obra.
3. **Se hacen cumplir y los agentes las usan**:
   - Una orden cuya ventana de entrega no cae dentro de los horarios de recepción de su obra se rechaza con el detalle de los horarios válidos (solo si la obra tiene horarios definidos; sin horarios, todo sigue igual).
   - El orquestador informa los horarios al pedir la ventana, vuelve a preguntar si lo dicho no calza, propone el responsable de recepción habitual de la obra y responde "¿cuándo se puede entregar en X?".
   - El formulario de Pedidos muestra los horarios de la obra elegida y propone el responsable.

## Fuera de alcance
Feriados y excepciones por fecha, ventanas que cruzan la medianoche, geolocalización de la obra.

## Riesgos y decisiones
- Reutiliza `prc.Obras`; las órdenes existentes no cambian. Las obras sin horarios no restringen nada (compatibilidad).
- La ventana de una orden debe empezar y terminar el mismo día, dentro de un único horario de ese día.
- La baja de una obra se bloquea mientras tenga órdenes en curso.
