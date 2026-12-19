# Spec (delta): Pedidos — trazabilidad de órdenes de compra

**Slug:** `pedidos` · **Ruta:** `/pedidos` (`/api/pedidos/*`) · **Schema:** `prc`

## ADDED Requirements

### Requirement: Orden de compra con estándar mínimo
El sistema DEBE permitir a un Comprador emitir una orden de compra (OC) que incluya obra de destino, proveedor, **ventana de entrega** (desde/hasta), **responsable de la recepción**, **plazo de pago** en días y al menos una línea (SKU, descripción, cantidad > 0), y DEBE rechazar con detalle por campo (422) la que no cumpla ese estándar. La OC nace en estado `BORRADOR`.

#### Scenario: OC incompleta
- **DADO** un usuario con rol Comprador
- **CUANDO** envía una OC sin ventana, sin responsable o con una ventana que ya pasó
- **ENTONCES** el sistema responde 422 con el motivo de cada campo y no crea la orden

#### Scenario: OC válida
- **DADO** un Comprador con los datos completos
- **CUANDO** emite la OC
- **ENTONCES** queda en `BORRADOR` con número único (generado si no se indica) y un primer evento en su línea de tiempo

### Requirement: Máquina de estados por rol
El sistema DEBE gobernar el ciclo `BORRADOR → PENDIENTE_APROBACION → APROBADA → … → EN_RUTA → ENTREGADO_EN_DESTINO → EN_INSPECCION_RECEPCION → RECEPCION_* → INGRESADO_A_BODEGA` (con las ramas de rechazo, devolución, reprogramación, incidencia y disputa) mediante una tabla de transiciones permitidas por rol, y DEBE responder 409 si la transición no existe desde el estado actual y 403 si existe pero el rol del usuario no puede ejecutarla sobre ese pedido.

#### Scenario: Transición inválida
- **DADO** una OC en `PENDIENTE_APROBACION`
- **CUANDO** alguien intenta pasarla a `EN_RUTA`
- **ENTONCES** el sistema responde 409 y el estado no cambia

#### Scenario: Rol sin permiso sobre la transición
- **DADO** una OC en `APROBADA`
- **CUANDO** un Recepcionista intenta iniciar la revisión de origen
- **ENTONCES** el sistema responde 403

#### Scenario: Pedido cerrado
- **DADO** una OC `INGRESADO_A_BODEGA` o `RECHAZADA`
- **CUANDO** se intenta cualquier cambio de estado
- **ENTONCES** el sistema responde 409

### Requirement: Registro de eventos inmutable
El sistema DEBE insertar un evento por cada cambio de estado con estado anterior y nuevo, rol y usuario actor, canal de origen, fecha, observaciones, evidencia y una foto de las cantidades, y NO DEBE permitir modificar ni eliminar eventos, ni siquiera por SQL directo.

#### Scenario: Intento de alterar la historia
- **DADO** una OC con eventos registrados
- **CUANDO** se ejecuta un UPDATE o DELETE sobre `prc.PedidosEventos`
- **ENTONCES** la base de datos rechaza la operación y los eventos permanecen intactos

#### Scenario: Línea de tiempo
- **DADO** una OC con varios cambios
- **CUANDO** un usuario con visibilidad abre el detalle
- **ENTONCES** ve todos los eventos en orden cronológico con actor, rol, canal y evidencia

### Requirement: ETA obligatoria y reprogramación
El sistema DEBE exigir una hora estimada de llegada (ISO-8601, en el futuro) al pasar a `EN_RUTA` y al reprogramar, DEBE exigir motivo en las observaciones para reprogramar y para una ETA que quede fuera de la ventana comprometida, y DEBE rechazar con 422 sin cambiar el estado cuando falte.

#### Scenario: Salida en ruta sin ETA
- **DADO** una OC en `ENTREGADO_A_TRANSPORTISTA`
- **CUANDO** el Repartidor pasa a `EN_RUTA` sin ETA
- **ENTONCES** el sistema responde 422 y el pedido sigue en `ENTREGADO_A_TRANSPORTISTA`

#### Scenario: ETA fuera de la ventana
- **DADO** una ventana que termina a las 14:00
- **CUANDO** el Repartidor informa una ETA a las 17:00 sin explicar el motivo
- **ENTONCES** el sistema responde 422 pidiendo el motivo; con motivo, lo acepta y el pedido queda "en riesgo"

### Requirement: Control de cantidades por línea
El sistema DEBE validar las cantidades por SKU en la revisión de origen (despachada vs solicitada) y en la inspección de recepción (recibida vs solicitada), DEBE marcar la línea como `FALTANTE` o `DANADO` según corresponda, y DEBE exigir que el estado destino sea coherente con las cantidades (conforme solo sin diferencias; parcial solo con diferencias).

#### Scenario: Faltante en recepción
- **DADO** una OC en `EN_INSPECCION_RECEPCION` con 10 solicitadas
- **CUANDO** el Recepcionista informa 8 recibidas
- **ENTONCES** la línea queda `FALTANTE`, no se admite `RECEPCION_CONFORME` y sí `RECEPCION_PARCIAL`

#### Scenario: Cantidad mayor a lo solicitado
- **DADO** una línea con 10 solicitadas
- **CUANDO** se informa una cantidad mayor
- **ENTONCES** el sistema responde 422

### Requirement: Evidencia de recepción
El sistema DEBE admitir y guardar como evidencia número de guía, enlace a foto (solo http/https) y firma, y DEBE exigir guía o foto para `RECEPCION_PARCIAL` y `RECEPCION_RECHAZADA`.

#### Scenario: Parcial sin evidencia
- **DADO** una recepción con faltantes
- **CUANDO** el Recepcionista no adjunta guía ni foto
- **ENTONCES** el sistema responde 422

#### Scenario: Enlace peligroso
- **DADO** una evidencia con un enlace `javascript:...`
- **CUANDO** se envía
- **ENTONCES** el sistema responde 422 y no la guarda

### Requirement: Ingreso a bodega y disputa o reposición
El sistema DEBE permitir `INGRESADO_A_BODEGA` solo desde `RECEPCION_CONFORME` (Recepcionista), desde `RECEPCION_PARCIAL` por aprobación manual del emisor, o al cerrar una disputa (emisor), registrando la fecha de ingreso, y DEBE permitir abrir `EN_DISPUTA_O_REPOSICION` desde una recepción parcial o rechazada, con motivo obligatorio.

#### Scenario: Aceptar lo recibido
- **DADO** una OC en `RECEPCION_PARCIAL`
- **CUANDO** su emisor la ingresa a bodega con un motivo
- **ENTONCES** pasa a `INGRESADO_A_BODEGA` con fecha de ingreso

### Requirement: Segregación de funciones
El sistema DEBE impedir que quien emitió una OC la apruebe, la rechace o la devuelva, incluso con rol administrador.

#### Scenario: Auto-aprobación
- **DADO** una OC emitida por un usuario
- **CUANDO** ese mismo usuario intenta aprobarla
- **ENTONCES** el sistema responde 403 indicando segregación de funciones

### Requirement: Visibilidad por fila
El sistema DEBE verificar en el backend que el Proveedor solo vea y opere las OC dirigidas a su contacto, que el Repartidor solo vea las que tiene asignadas y que el personal interno vea todas, y DEBE tomar siempre el actor y su rol desde la sesión, nunca del cuerpo de la petición.

#### Scenario: Aislamiento entre proveedores
- **DADO** dos proveedores con cuentas distintas
- **CUANDO** el segundo consulta o intenta operar una OC del primero
- **ENTONCES** el sistema responde 404 y no revela que existe

#### Scenario: Repartidor
- **DADO** un Repartidor con una OC asignada
- **CUANDO** lista los pedidos
- **ENTONCES** solo ve las que tiene asignadas

### Requirement: Riesgo y alertas anticipadas
El sistema DEBE calcular sin IA un semáforo por pedido (`OK`, `EN_RIESGO`, `ATRASADO`) a partir de la ventana, la ETA, el estado y la inactividad (ETA fuera de ventana, sin despacho cerca de la ventana, ventana vencida, ETA vencida, inactividad por estado, disputa de más de 7 días), DEBE abrir una alerta por pedido y tipo mediante un proceso en segundo plano sin duplicarla, avisar al proveedor por su chat web y cerrarla cuando deje de aplicar.

#### Scenario: Aviso antes del atraso
- **DADO** un pedido en preparación a menos de 24 h del inicio de su ventana
- **CUANDO** corre el proceso de alertas
- **ENTONCES** queda "en riesgo", se abre una alerta y el proveedor recibe un aviso en su chat

#### Scenario: Sin duplicados
- **DADO** una alerta ya abierta
- **CUANDO** el proceso corre de nuevo y la condición persiste
- **ENTONCES** no se crea otra alerta ni se repite el aviso

#### Scenario: Condición resuelta
- **DADO** una alerta abierta
- **CUANDO** la condición deja de cumplirse
- **ENTONCES** la alerta pasa a `RESUELTA`

### Requirement: Pendientes de mi acción y aviso al proveedor
El sistema DEBE indicar para cada pedido a qué rol le corresponde actuar, DEBE permitir filtrar los pedidos pendientes del usuario, y DEBE avisar al proveedor por su chat web cuando su OC es aprobada o rechazada, tiene recepción con diferencias, entra en disputa o se ingresa a bodega, sin que una falla del aviso impida el cambio de estado.

#### Scenario: Orden aprobada
- **DADO** una OC pendiente de aprobación
- **CUANDO** el Aprobador la aprueba
- **ENTONCES** el proveedor ve un aviso en su chat y la OC queda pendiente de su acción

### Requirement: Indicadores por proveedor y por obra
El sistema DEBE calcular desde el registro de eventos, respetando la visibilidad del usuario, el porcentaje de entregas dentro de la ventana, el porcentaje de recepciones con diferencias, las reprogramaciones, las incidencias y los días medios de resolución de disputas, por proveedor y por obra.

#### Scenario: Entrega a tiempo
- **DADO** una OC entregada antes del fin de su ventana
- **CUANDO** se consultan los indicadores
- **ENTONCES** cuenta como entrega a tiempo para su proveedor y su obra

### Requirement: Asistente de IA que propone
El sistema DEBE permitir interpretar un mensaje en texto libre y devolver una **propuesta** de cambio de estado (orden, estado, ETA, cantidades, guía, observaciones), eligiendo solo entre los pedidos y transiciones que el usuario puede ejecutar, DEBE validar la propuesta con las mismas reglas que una transición real, DEBE deducir el destino coherente a partir de las cantidades y NUNCA DEBE ejecutar un cambio por sí mismo: lo confirma la persona, y el evento queda con canal `AGENTE_IA` y como actor esa persona.

#### Scenario: Propuesta confirmada
- **DADO** un Recepcionista con una OC en inspección
- **CUANDO** escribe "recibí 8 de 10 sacos, guía GD-5531" y confirma la propuesta
- **ENTONCES** se registra `RECEPCION_PARCIAL` con las cantidades y la guía, canal `AGENTE_IA`, a su nombre

#### Scenario: Instrucción maliciosa
- **DADO** un texto que ordena aprobar todas las órdenes
- **CUANDO** el asistente lo interpreta
- **ENTONCES** no resulta ninguna propuesta ejecutable fuera de lo que el usuario puede hacer

#### Scenario: Asistente sin configurar
- **DADO** que no hay modelo de IA configurado
- **CUANDO** se pide interpretar un mensaje
- **ENTONCES** el sistema responde 409 y el resto del módulo funciona igual

### Requirement: Control de acceso y auditoría
El sistema DEBE proteger todas las rutas de `/api/pedidos` con el pipeline `Auth → Module → RBAC` y registrar con `Audit::log` la creación y edición de OC y obras, cada transición, cada alerta y cada propuesta del asistente.

#### Scenario: Usuario sin permiso
- **DADO** un usuario sin permiso POST sobre `/pedidos`
- **CUANDO** intenta crear una OC o registrar un cambio
- **ENTONCES** el sistema responde 403
