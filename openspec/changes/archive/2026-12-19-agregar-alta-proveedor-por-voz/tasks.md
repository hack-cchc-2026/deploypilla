# Tareas: Alta de proveedores por voz

## pedidos
- [x] pedidos.18 Backend: `ProveedoresService` (propuesta validada, alta de contacto y cuenta), rutas autenticadas de interpretación, alta y voz
- [x] pedidos.19 Frontend: `voz-cliente.js` reutilizable y modal "Agregar proveedor por voz" con tarjeta editable
- [x] pedidos.20 Seguridad: cuenta solo por administrador, clave temporal solo en pantalla, cambio de clave obligatorio (corrección de `debeCambiarPassword` en el login), auditoría sin secretos
- [x] pedidos.21 Verificación: 11 pruebas de API con el modelo real (dictado completo con correo hablado, dos turnos, instrucción maliciosa, permisos por rol, duplicados, creación con y sin acceso, login de la cuenta nueva) y el modal en navegador con micrófono simulado (voz → propuesta → confirmar)

## Cierre
- [x] Aplicar deltas a `openspec/specs/pedidos/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-19-agregar-alta-proveedor-por-voz/`
