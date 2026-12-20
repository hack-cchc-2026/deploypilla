# Design

## Context
`obras` guarda `ResponsableRecepcion` como texto opcional. Pedidos y los agentes consumen ese nombre.

## Goals / Non-Goals
Identificar al usuario sin depender de coincidencias de nombres ni modificar otros canales.

## Decisions
- `obras`: agregar `IdResponsableRecepcion UNIQUEIDENTIFIER NULL` con referencia a `sis.Usuarios`. Mantener el texto existente, sin inferir identidades.
- `obras`: proteger `GET /api/obras/recepcionistas` con el flujo de autorización del módulo. Reutilizar la consulta de usuarios por rol; devolver solo ID, nombre y correo. Usar el correo si falta nombre.
- `obras`: validar la selección al guardar en la transacción de la obra, derivar el nombre en servidor y conservar la auditoría. En edición, omitir el ID conserva el valor previo; enviar null lo quita.
- `obras`: recargar las opciones al abrir cada formulario. Distinguir catálogo vacío de error de carga; no sobrescribir el responsable por un fallo de red.

## Risks / Trade-offs
El nombre guardado es una copia para compatibilidad. El selector identifica a la persona por ID y muestra los datos actuales. Los valores históricos no se migran automáticamente.
