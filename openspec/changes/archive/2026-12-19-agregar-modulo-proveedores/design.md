# Diseño: Módulo Proveedores

## Datos (`007_proveedores.sql`, módulo `proveedores`)
`prc.Contactos` + `Rut NVARCHAR(12)`, `Telefono NVARCHAR(30)`, `Direccion NVARCHAR(250)`, `Rubro NVARCHAR(150)`, `CondicionPagoDias INT` (0–365), `PlazoEntregaDias INT` (0–365), `Notas NVARCHAR(1000)`. Índice único filtrado por `Rut` (activos, no nulo). Módulo `/proveedores` (`A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0005`), permisos GET/POST/PUT/DELETE para administrador y Comprador.

## Backend
- `ProveedoresModel`: listado con métricas (órdenes totales/activas), ficha, alta, edición, baja, catálogo para agentes. Prepared statements.
- `ProveedoresService` (existente, ampliado): validación única (`validar`) para la pantalla, el agente por voz y el orquestador; `listar`, `detalle`, `actualizar`, `baja`, `fichaParaAgente`.
- `ProveedoresController`: `GET /api/proveedores[?id=]`, `POST`, `PUT`, `DELETE`. Contexto de usuario desde la sesión; solo administrador y Comprador (EMISOR).
- Validaciones: nombre/empresa, correo válido y único, RUT chileno (módulo 11, normalizado `12.345.678-5` → `12345678-5`), teléfono, días en rango.

## Uso por los agentes (solo propone, nunca decide)
- `OrquestadorService`: el prompt recibe cada proveedor con rubro y condiciones; `evaluarOc` completa **en el plan** (no en el borrador guardado) el plazo de pago con la condición del proveedor y avisa; al pedir la ventana informa el plazo de entrega habitual; `consultar_proveedor` responde con la ficha y sus órdenes activas; `crear_proveedor` extrae también teléfono, rubro y condiciones.
- `PedidosService::catalogos` entrega `condicionPagoDias` y `plazoEntregaDias`; el formulario de OC prellena el plazo de pago al elegir proveedor (editable).

## Seguridad
RBAC por módulo (`AuthMiddleware → ModuleMiddleware → RBACMiddleware`); el rol Proveedor y los demás no acceden. Todo texto dinámico escapado en el frontend. Auditoría: `PROVEEDOR_CREADO`, `PROVEEDOR_EDITADO`, `PROVEEDOR_BAJA`. La baja es lógica y se bloquea con órdenes activas.
