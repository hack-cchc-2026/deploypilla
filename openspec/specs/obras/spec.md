# Spec: Obras — administración y ventanas de entrega

**Slug:** `obras` · **Ruta:** `/obras`, `/api/obras` · **Schema:** `prc`

## Propósito
Administrar las obras (nombre, dirección, responsable de recepción habitual) y definir **cuándo recibe entregas cada una** (ventanas de entrega: horarios semanales), de modo que las órdenes de compra pidan ventanas posibles y los agentes sepan preguntar lo correcto.

## Requirements

### Requirement: Administración de obras
El sistema DEBE permitir a un administrador y a un Comprador listar y buscar obras (por nombre, dirección o responsable), ver su ficha con horarios y órdenes, crearlas, editarlas y darlas de baja. Los demás roles DEBEN recibir 403 (401 sin sesión). El nombre DEBE ser único entre las obras activas.

#### Scenario: Acceso por rol
- **DADO** un Aprobador, un Proveedor o una sesión sin permiso sobre `/obras`
- **CUANDO** consulta o modifica obras
- **ENTONCES** el sistema responde 403 (401 sin sesión)

#### Scenario: Baja con órdenes en curso
- **DADO** una obra con una orden pendiente de aprobación
- **CUANDO** se intenta darla de baja
- **ENTONCES** el sistema responde 409 y la obra sigue activa

### Requirement: Ventanas de entrega por obra
Cada obra PUEDE tener varios horarios de recepción (día de la semana, hora desde, hora hasta; varios por día). El sistema DEBE validar que el día esté entre 1 y 7, que el término sea posterior al inicio y que los horarios de un mismo día no se solapen, y DEBE reemplazar el conjunto completo al guardar, en una transacción.

#### Scenario: Horarios solapados
- **DADO** dos horarios del lunes, 08:00–12:00 y 11:00–14:00
- **CUANDO** se guarda la obra
- **ENTONCES** el sistema responde 422 indicando el solape y no guarda nada

### Requirement: La ventana de una orden debe caber en los horarios de la obra
Si la obra tiene horarios definidos, el sistema DEBE rechazar (422, con los horarios válidos) toda orden cuya ventana de entrega no empiece y termine el mismo día dentro de uno de esos horarios. Si la obra no tiene horarios, DEBE aceptar cualquier ventana (compatibilidad).

#### Scenario: Ventana fuera de horario
- **DADO** una obra que recibe lunes 08:00–13:00
- **CUANDO** se ingresa una orden con ventana el lunes 15:00–16:00, un sábado, o que cruza de día
- **ENTONCES** el sistema responde 422 con el motivo y los horarios de la obra

#### Scenario: Ventana válida
- **DADO** la misma obra
- **CUANDO** la orden pide el lunes 09:00–11:00
- **ENTONCES** la orden se ingresa

### Requirement: Los agentes usan los horarios y el responsable de la obra
El orquestador DEBE informar los horarios de la obra al pedir la ventana, volver a preguntar si la ventana dicha no cabe, proponer el responsable de recepción habitual cuando la persona no lo dice (avisándolo) y responder consultas de una obra (horarios, responsable, órdenes en curso). El formulario de Pedidos DEBE mostrar los horarios de la obra elegida y proponer su responsable. El orquestador DEBE entregar al modelo un calendario explícito de los próximos días para resolver "el lunes" o "el próximo viernes".

#### Scenario: Conversación con una obra con horarios
- **DADO** una obra que recibe lunes y miércoles de 08:00 a 13:00
- **CUANDO** la persona pide una orden para esa obra y dice "el sábado"
- **ENTONCES** el agente pide una ventana dentro de los horarios y, al decir "el lunes de 9 a 11", propone el responsable habitual y pide confirmar

### Requirement: Auditoría
Crear, editar y dar de baja una obra DEBE registrarse con `Audit::log` (`OBRA_CREADA`, `OBRA_EDITADA`, `OBRA_BAJA`).

### Requirement: Calendario de recepciones por obra
Cada obra DEBE tener un calendario semanal de recepciones donde se ven sus horarios de recepción y, sobre ellos, las ventanas reservadas por las órdenes (número, proveedor, estado). La obra PUEDE definir una capacidad de recepción (1 a 20 recepciones a la vez) o quedar sin control (valor de las obras existentes).

#### Scenario: Ver el calendario
- **DADO** una obra con órdenes agendadas
- **CUANDO** un Comprador abre su calendario y cambia de semana
- **ENTONCES** ve los horarios de recepción y las reservas de esa semana (en paralelo si la capacidad es mayor que 1); un Proveedor recibe 403

### Requirement: Una orden reserva su ventana sin chocar con otras
Toda orden de compra DEBE reservar su ventana de entrega en el calendario de su obra. Si la obra tiene capacidad definida y en algún instante de la ventana pedida ya hay tantas recepciones como la capacidad, el sistema DEBE rechazar la orden indicando con qué órdenes choca y DEBE proponer el próximo espacio libre de la misma duración dentro de los horarios de la obra. Reservan las órdenes no cerradas (incluido el borrador); no reservan las rechazadas ni las ya recibidas. Una orden que se edita NO choca consigo misma.

#### Scenario: Choque con capacidad 1
- **DADO** una obra que recibe una a la vez con una orden el lunes 09:00–11:00
- **CUANDO** otra orden pide el lunes 10:00–12:00
- **ENTONCES** el sistema responde 422 indicando el choque y proponiendo el lunes 11:00–13:00

#### Scenario: Recepciones contiguas y capacidad mayor
- **DADO** la misma obra
- **CUANDO** otra orden pide el lunes 11:00–13:00 (contigua), o se sube la capacidad a 2 y se pide 10:00–12:00 sin que haya 2 a la vez
- **ENTONCES** la orden se acepta

#### Scenario: Dos compradores toman el mismo hueco a la vez
- **DADO** un hueco libre y tres solicitudes simultáneas para ese mismo hueco
- **CUANDO** se procesan
- **ENTONCES** exactamente una se acepta y las demás se rechazan (la reserva se vuelve a comprobar dentro de la transacción con la obra bloqueada)

### Requirement: Los agentes y el formulario respetan el calendario
El orquestador NO DEBE ingresar una orden cuya ventana choca: DEBE pedir otra ventana informando el choque y el próximo espacio libre, y al consultar una obra DEBE informar su capacidad y próximas recepciones. El formulario de orden DEBE mostrar las recepciones ya reservadas del día elegido.
