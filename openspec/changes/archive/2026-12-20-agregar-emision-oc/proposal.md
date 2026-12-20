# Propuesta: Emitir orden de compra desde el módulo Órdenes de compra

## Módulos afectados
<!-- OBLIGATORIO. Slugs de openspec/modules.md. Si es módulo nuevo, indicarlo y agregarlo a modules.md -->
- `ordenes-compra` — existente

## Por qué
El módulo `/ordenes-compra` quedó de solo lectura (listado + documento imprimible). El flujo natural del usuario es entrar al módulo, **emitir** la OC y obtener su documento; hoy tiene que ir a `/pedidos` para crearla. Emitir desde el mismo módulo cierra ese circuito sin duplicar reglas de negocio.

## Qué cambia
- `ordenes-compra`: botón "Nueva orden de compra" con el formulario del estándar mínimo (obra, proveedor, ventana, responsable, plazo de pago, líneas); al crearla (borrador) abre su documento para imprimir/guardar como PDF.
- `ordenes-compra`: nuevo endpoint `POST /api/ordenes-compra` que delega en `PedidosService::crear` (misma validación, máquina de estados y auditoría) y `GET /api/ordenes-compra/catalogos` para obras/proveedores.
- `ordenes-compra`: permiso POST en `sis.PermisosAcciones` asignado a los roles que pueden emitir (admin y Comprador; el servicio exige el actor EMISOR igual que en pedidos).

## Capabilities

### New Capabilities
<!-- Ninguna: es una capacidad del módulo existente ordenes-compra. -->

### Modified Capabilities
- `ordenes-compra`: se agrega la emisión de la OC; el requerimiento "Módulo de solo lectura" cambia: la pantalla permite **crear** órdenes nuevas (nacen en `BORRADOR`), pero sigue sin modificar las existentes.

## Impacto
- BD: migración `026_ordenes_compra_emitir.sql` (solo permiso POST + `sis.RolesPermisos` para admin y Comprador; sin tablas).
- Backend: `OrdenesCompraController::store` y `catalogos` (delegan en `PedidosService`); 2 rutas nuevas en `Router`.
- Frontend: `ordenes-compra.js` gana el modal de emisión (campos del estándar, ayudas de horarios de la obra, condición de pago habitual del proveedor, editor de líneas) y abre el documento tras crear.
- Seguridad/RBAC: POST queda protegido por Auth → Module → RBAC con su propio permiso; el servicio verifica el actor EMISOR por sesión.

## Fuera de alcance
- Editar una OC existente, cambiarla de estado o programar retiros (sigue en `pedidos`).
- Agregar proveedores u obras nuevas desde el formulario (se reusan los catálogos; alta de obra puntual sí, como en pedidos).
