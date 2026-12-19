# Tareas: Orquestador por enlace

## pedidos
- [x] pedidos.8 BD: migración `004_pedidos_enlaces.sql` (`prc.PedidosEnlaces`, canales `ENLACE` y `VOZ`) y PK en `Database::resolvePrimaryKey()`
- [x] pedidos.9 Backend: `EnlacesService` (emisión, validación, modos, chat, acción), `EnlaceController`, rutas públicas `/o/{token}` y `/api/enlace/*` (decididas como públicas), emisión autenticada en `PedidosController`
- [x] pedidos.10 Asistente: intención consultar/actualizar, pedido único por defecto, alcance a un pedido y a roles operativos
- [x] pedidos.11 Frontend: página `enlace` (check, chat, voz) sin dependencias y botón "Enlace al celular" en el detalle
- [x] pedidos.12 Avisos al proveedor con enlace de un toque (aprobada, disputa y alertas); `APP_URL` y `PEDIDOS_ENLACE_HORAS` en `.env.example` y `docker-compose.yml`
- [x] pedidos.13 Seguridad y auditoría: hash del token, vigencia, revocación, respuesta uniforme ante token inválido, límite de chat, cabeceras, `Audit::log` con el usuario del enlace
- [x] pedidos.14 Verificación: 32 pruebas de API (emisión, modos, check, chat, voz, vencido/revocado, límites) con Ollama real, 65 de regresión, y la página en navegador móvil emulado (check y diálogo de varios turnos hasta confirmar)
  - Pendiente: dictado por voz con micrófono real (el entorno de prueba no lo permite).

## Cierre
- [x] Aplicar deltas a `openspec/specs/pedidos/spec.md`
- [x] Actualizar `openspec/modules.md` (sin cambios de estado)
- [x] Mover el cambio a `changes/archive/2026-12-19-agregar-orquestador-enlaces/`
