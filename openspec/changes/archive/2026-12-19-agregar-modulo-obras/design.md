# Diseño: Módulo Obras

## Datos (`008_obras.sql`)
- `prc.Obras` + `ResponsableRecepcion NVARCHAR(150) NULL`.
- `prc.ObrasVentanas` (PK `IdObraVentana`, `IdObra` FK con `ON DELETE CASCADE` —composición estricta—, `DiaSemana TINYINT` 1=lunes…7=domingo, `HoraDesde TIME(0)`, `HoraHasta TIME(0)`, columnas de auditoría). Restricciones: día 1–7, desde < hasta, único por (obra, día, desde). Registrada en `Database::resolvePrimaryKey()`.
- Módulo `/obras` (`A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0006`), permisos GET/POST/PUT/DELETE para administrador y Comprador.

## Backend
- `ObrasModel`, `ObrasService`, `ObrasController` (`GET /api/obras[?id=]`, `POST`, `PUT`, `DELETE`). Al guardar, los horarios se reemplazan completos en una transacción. Validación: nombre único, horarios sin solaparse dentro de un día.
- `ObrasService::validarVentana(idObra, desde, hasta)`: única regla, usada por Pedidos y por el orquestador. Devuelve `null` si la obra no tiene horarios o la ventana cabe; si no, el mensaje con los horarios válidos.
- `PedidosService::validarDatosOc` aplica la regla (error 422 en `ventanaEntrega`). `catalogos` entrega horarios y responsable de cada obra.
- `OrquestadorService`: `evaluarOc` agrega a "faltan" una ventana válida (con los horarios), completa el responsable de recepción en el plan desde la obra (avisándolo) y nueva intención `consultar_obra`.

## Seguridad
RBAC por módulo; solo administrador y Comprador. Auditoría `OBRA_CREADA`, `OBRA_EDITADA`, `OBRA_BAJA`. Escape de texto dinámico en el frontend.
