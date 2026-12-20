# Propuesta: Módulo de órdenes de compra en PDF

## Módulos afectados
<!-- OBLIGATORIO. Slugs de openspec/modules.md. Si es módulo nuevo, indicarlo y agregarlo a modules.md -->
- `ordenes-compra` — nuevo

## Por qué
Las órdenes de compra (`prc.OrdenesCompra`) ya cumplen en datos el estándar mínimo de OC del informe CChC-Gemines 2026 cap. 19 (ventana de entrega, responsable de recepción y plazo de pago), pero el sistema no produce el **documento**: hoy no hay forma de emitir una OC en un formato presentable para enviar al proveedor o adjuntar por correo. El módulo `pedidos` se centra en la trazabilidad (estados, eventos, alertas), no en el documento.

## Qué cambia
- `ordenes-compra` (nuevo): pantalla que lista las OC visibles para el usuario con acción "Ver documento".
- `ordenes-compra` (nuevo): página de documento imprimible `GET /ordenes-compra/documento?id=<id>` que renderiza la OC con el estándar mínimo CChC-Gemines (número, emisor, proveedor, obra, ventana de entrega, responsable de recepción, productos, plazo de pago, condiciones, firma) y botón "Imprimir / Guardar como PDF" (genera el PDF con el navegador, sin dependencias nuevas).

## Capabilities

### New Capabilities
- `ordenes-compra`: emisión del documento imprimible de una orden de compra conforme al estándar mínimo de construcción (CChC-Gemines 2026 cap. 19), con listado de OC visibles para el usuario.

### Modified Capabilities
<!-- Sin cambios de comportamiento en módulos existentes: pedidos sigue igual;
     el nuevo módulo solo lee sus tablas. -->

## Impacto
- BD: migración numerada que registra `/ordenes-compra` en `sis.ModulosRutas` y sus permisos en `sis.PermisosAcciones` asignados a roles (sin tablas nuevas: lee `prc.OrdenesCompra`, `prc.OrdenesCompraDetalle`, `prc.Obras`, `prc.Contactos`, `sis.Usuarios`).
- Backend: `OrdenesCompraModel`, `OrdenesCompraController` y rutas (`GET /api/ordenes-compra`, `GET /ordenes-compra/documento`); reutiliza la visibilidad por fila de `PedidosModel`/`PedidosService`.
- Frontend: `public/assets/js/modules/ordenes-compra.js` + registro en `router.js`; vista independiente `app/Views/ordenes-compra/documento.php` con CSS de impresión.
- Seguridad/RBAC: rutas protegidas (Auth → Module → RBAC); `/ordenes-compra/documento` hereda el permiso GET del módulo por prefijo; el documento verifica la visibilidad por fila en el backend (403 si la OC no es visible para el usuario).

## Fuera de alcance
- Generación del PDF en el servidor (se resolvió usar la vista imprimible del navegador).
- Envío automático del documento por correo al proveedor.
- Edición de la OC o de sus líneas (sigue en `pedidos` y el orquestador).
- Firmas electrónicas o digitales; el documento incluye línea de firma manuscrita.
