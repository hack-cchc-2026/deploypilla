# Proposal

## Why
El texto libre no identifica de forma inequívoca al responsable de recepción de una obra.

## What Changes
- Sustituir el campo de texto en Nueva obra y Editar obra por un selector opcional de usuarios activos con rol Recepcionista.
- Mostrar nombre y correo, guardar la identidad seleccionada y conservar los responsables históricos al editar otros campos.

## Capabilities
### New Capabilities
Ninguna.

### Modified Capabilities
Módulos afectados:
- `obras`: consultar y asignar responsables de recepción desde el formulario.

## Impact
Formulario y API de Obras, referencia opcional a usuarios en la base de datos. Se conserva el nombre para búsqueda, órdenes y agentes. No se modifican los destinatarios de notificaciones ni los permisos de recepción.
