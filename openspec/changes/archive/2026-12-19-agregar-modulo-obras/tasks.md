# Tareas: Módulo Obras

## obras
- [x] obras.1 BD: migración `008_obras.sql` (responsable en `prc.Obras`, `prc.ObrasVentanas`, módulo `/obras`, permisos) y PK en `Database::resolvePrimaryKey()`
- [x] obras.2 Backend: `ObrasModel`, `ObrasService` (CRUD, horarios, `validarVentana`), `ObrasController` y rutas
- [x] obras.3 Frontend: pantalla `/obras` (lista, ficha, alta/edición con editor de horarios, baja) y registro en `router.js`
- [x] obras.4 Pedidos: validar la ventana contra los horarios de la obra; catálogo con horarios y responsable; el formulario los muestra y propone el responsable
- [x] obras.5 Orquestador: horarios y responsable de la obra en la conversación; intención `consultar_obra`
- [x] obras.6 Verificación: 30 pruebas de API (roles, validaciones, solapes, duplicados, reemplazo de horarios, regla de ventana en Pedidos con lunes fuera de horario, sábado, cruce de día, dentro del horario y obra sin horarios), conversación real del orquestador (horarios, ventana fuera de horario, responsable habitual, consultas de obra, baja bloqueada) y pantalla en navegador sin errores de JS

## Cierre
- [x] Crear `openspec/specs/obras/spec.md`
- [x] Actualizar `openspec/modules.md` (módulo `obras` → Implementado)
- [x] Mover el cambio a `changes/archive/2026-12-19-agregar-modulo-obras/`
