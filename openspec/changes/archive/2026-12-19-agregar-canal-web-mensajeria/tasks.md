# Tareas: Canal web y agente

## mensajeria
- [x] mensajeria.11 BD: migración `002_mensajeria_web.sql` (canal WEB, Atencion, IdUsuario, AgentePendiente, rol Proveedor, módulo `/portal` y permisos)
- [x] mensajeria.12 Backend: `PortalController` (`/api/portal/chat`), traspaso (`PUT conversaciones`), `usuarios-portal`, `idUsuario` en contactos; rutas registradas
- [x] mensajeria.13 Servicio: `enviar` con canal WEB; `AgenteService` y procesamiento en el worker; variables `ANTHROPIC_API_KEY`, `AGENTE_MODELO` en `.env.example`, `config/` y `docker-compose.yml`
- [x] mensajeria.14 Frontend: `portal.js` (chat del proveedor), canal Web y traspaso en la bandeja, selector de usuario en contactos, redirección inicial al portal
- [x] mensajeria.15 Seguridad y auditoría: aislamiento por proveedor (403), límites, sin secretos en logs
- [~] mensajeria.16 Verificación: proveedor ve solo lo suyo, 403 en `/api/mensajeria`, traspaso, agente deshabilitado sin clave
  - Verificado: 41 pruebas de API (aislamiento entre proveedores, 403 en `/api/mensajeria`, traspaso, respuesta del personal) y 16 del agente contra una API simulada (éxito, reintentos, clave rechazada, sin clave, traspaso a persona, instrucciones fijas).
  - Pendiente (requiere clave real): una respuesta del agente con la API de Claude real.

## Cierre
- [x] Aplicar deltas a `openspec/specs/mensajeria/spec.md`
- [x] Actualizar `openspec/modules.md`
- [x] Mover el cambio a `changes/archive/AAAA-MM-DD-agregar-canal-web-mensajeria/`
