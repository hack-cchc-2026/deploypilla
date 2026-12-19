# Tareas: Módulo Pedidos y capa de IA intercambiable

## pedidos
- [x] pedidos.1 BD: migración `004_pedidos.sql` (Obras, OrdenesCompra, OrdenesCompraDetalle, PedidosEventos con trigger de solo inserción, PedidosTransiciones sembrada, PedidosAlertas; roles Comprador/Aprobador/Repartidor/Recepcionista; módulo `/pedidos` y permisos GET/POST/PUT asignados a roles)
- [x] pedidos.2 Backend: `PedidosModel`, `PedidosService` (máquina de estados, permisos por rol y fila, validaciones, riesgo, alertas, indicadores), `PedidosException`, `PedidosController`, rutas en `Router`, PK en `Database::resolvePrimaryKey()`, `config/pedidos.php`
- [x] pedidos.3 Frontend: `modules/pedidos.js` (lista, detalle, línea de tiempo, acciones por rol, nueva OC, indicadores, asistente) + registro en `router.js` + estilos
- [x] pedidos.4 Auditoría: `Audit::log` en creación/edición de OC y obras, cada transición, alertas y propuestas del asistente
- [x] pedidos.5 Asistente: `PedidosAsistente` (propuesta validada, destino deducido de las cantidades, sin ejecución, límite de uso) y `POST /api/pedidos/interpretar`
- [x] pedidos.6 Alertas: `procesarAlertas()` en el worker (sin duplicar, aviso al proveedor, cierre automático) y aviso al proveedor por transición relevante
- [x] pedidos.7 Verificación: 65 pruebas de API (flujo completo, 403/404/409/422, aislamiento entre proveedores, ETA, cantidades, evidencia, indicadores, edición), trigger de inmutabilidad, alertas y avisos, y UI en navegador sin errores de consola
  - Verificado con el modelo real `qwen2.5-coder:7b` en Ollama: propuesta de ETA, de recepción parcial con guía (el servidor corrigió "conforme" → "parcial"), rechazo de instrucción maliciosa.

## mensajeria
- [x] mensajeria.17 Backend: `AgenteService` pasa a cliente compatible con OpenAI (Ollama/OpenRouter); `config/mensajeria.php` con `LLM_*`; resumen de pedidos del propio proveedor para el agente del chat
- [x] mensajeria.18 Entorno: `.env.example`, `docker-compose.yml` (`LLM_*`, `PEDIDOS_*`, `extra_hosts` para Ollama) y worker (alertas de pedidos)
- [x] mensajeria.19 Verificación: el agente respondió con el estado real del pedido usando Ollama; sin configuración no responde

## Cierre
- [x] Aplicar deltas a `openspec/specs/pedidos/spec.md` y `openspec/specs/mensajeria/spec.md`
- [x] Actualizar `openspec/modules.md`
- [x] Mover el cambio a `changes/archive/2026-12-19-agregar-modulo-pedidos/`
