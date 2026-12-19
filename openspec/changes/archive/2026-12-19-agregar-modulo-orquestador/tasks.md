# Tareas: Módulo Orquestador

## orquestador
- [x] orquestador.1 BD: migración `006_orquestador.sql` (`prc.OrquestadorEnlaces`, módulo `/orquestador`, permisos GET/POST/DELETE para administrador y Comprador) y PK en `Database::resolvePrimaryKey()`
- [x] orquestador.2 Backend: `OrquestadorModel`, `OrquestadorService` (borrador, faltantes, coincidencia de nombres, consultas, confirmación transaccional), `OrquestadorController`, rutas (públicas decididas explícitamente) y configuración `PEDIDOS_ORQUESTADOR_HORAS`
- [x] orquestador.3 Frontend: página `/c/{token}` (chat, tarjeta del borrador, confirmar/cancelar, voz) y pantalla de gestión de enlaces con registro en `router.js`
- [x] orquestador.4 Pedidos: `crear` acepta canal `ENLACE`; las órdenes pueden asignarse a proveedores sin cuenta del portal; `ProveedoresService::validar` público
- [x] orquestador.5 Seguridad y auditoría: hash del token, vigencia corta, revocación, respuesta uniforme, límite por minuto, sin aprobaciones ni cuentas por enlace; `Audit::log` de emisión, revocación, orden y proveedor
- [x] orquestador.6 Verificación: 46 pruebas de API con el modelo real (emisión y permisos, conversación completa, consultas, proveedor nuevo, cancelar, instrucción maliciosa, token falso/revocado/vencido, auditoría), 65 de regresión de Pedidos y la página en navegador con micrófono simulado
  - Pendiente: probar el dictado con micrófono y parlantes reales en un celular (requiere HTTPS).

## Cierre
- [x] Aplicar deltas a `openspec/specs/orquestador/spec.md` (spec nuevo)
- [x] Actualizar `openspec/modules.md` (módulo `orquestador` → Implementado)
- [x] Mover el cambio a `changes/archive/2026-12-19-agregar-modulo-orquestador/`
