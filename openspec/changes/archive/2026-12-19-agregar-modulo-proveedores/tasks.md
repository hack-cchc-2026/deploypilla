# Tareas: Módulo Proveedores

## proveedores
- [x] proveedores.1 BD: migración `007_proveedores.sql` (columnas de ficha en `prc.Contactos`, índice único de RUT, módulo `/proveedores`, permisos GET/POST/PUT/DELETE para administrador y Comprador)
- [x] proveedores.2 Backend: `ProveedoresModel`, ampliar `ProveedoresService` (validación con RUT, listar, detalle, actualizar, baja bloqueada con órdenes activas), `ProveedoresController` y rutas
- [x] proveedores.3 Frontend: pantalla `/proveedores` (lista con búsqueda y filtros, ficha con órdenes, alta, edición, baja) y registro en `router.js`
- [x] proveedores.4 Agentes: el orquestador usa rubro y condiciones (plazo de pago por defecto, plazo de entrega, ficha en consultas, extracción de datos al crear); el formulario de Pedidos propone el plazo de pago
- [x] proveedores.6 Pedidos: botón "¿No existe? Agregar proveedor por voz" en el formulario de orden; el proveedor nuevo queda seleccionado (probado en navegador sin errores de JS)
- [x] proveedores.5 Verificación: 22 pruebas de API (roles, RUT, teléfono, días, correo y RUT duplicados, búsqueda con comodines, edición, baja), conversación real del orquestador (sugerencia por rubro, plazo de pago habitual, aviso de entrega, ficha en consultas, proveedor con ficha, baja bloqueada con orden en curso) y pantalla en navegador sin errores de JS

## Cierre
- [x] Crear `openspec/specs/proveedores/spec.md`
- [x] Actualizar `openspec/modules.md` (módulo `proveedores` → Implementado)
- [x] Mover el cambio a `changes/archive/2026-12-19-agregar-modulo-proveedores/`
