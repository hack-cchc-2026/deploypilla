# Tareas: Alertas de seguimiento y reporte de riesgos

## pedidos
- [x] pedidos.1 BD: migración `011_alertas_seguimiento.sql` (tipos `SIN_SEGUIMIENTO` y `SIN_ETA`)
- [x] pedidos.2 Reglas en `evaluarRiesgo` y umbrales en `config/pedidos.php` (`PEDIDOS_SEGUIMIENTO_SILENCIO_HORAS`, `PEDIDOS_AVISO_SIN_ETA_HORAS`)

## orquestador
- [x] orquestador.13 Intención `reporte_riesgos` (con filtro por seguimiento), aviso de riesgos en el saludo y sugerencia según a quién le toca actuar
- [x] orquestador.14 Verificación: pedido en ruta con 5 h sin novedades y sin ETA → el worker abre `SIN_SEGUIMIENTO` y `SIN_ETA`; el agente las reporta al abrir y al preguntar; al restablecer la orden las alertas pasan a RESUELTA

## Cierre
- [x] Deltas aplicados a `openspec/specs/pedidos/spec.md` y `openspec/specs/orquestador/spec.md`
