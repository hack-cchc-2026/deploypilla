# Cambio: Alertas por falta de respuesta del seguimiento y reporte de riesgos por el agente

**Módulos:** `pedidos` (reglas de alerta), `orquestador` (reporte)

## Problema
Las alertas (atraso, ETA, sin despacho, inactividad) ya se generan solas cada 60 s, pero un pedido **en ruta que deja de dar señales** solo se marcaba tras 48 h de inactividad: demasiado tarde. Además las alertas llegaban al proveedor, pero la persona que compra no tenía un lugar donde preguntar "qué está en riesgo".

## Cambio
- Nueva alerta `SIN_SEGUIMIENTO`: pedido en ruta (o entregado al transportista) sin ninguna novedad en `PEDIDOS_SEGUIMIENTO_SILENCIO_HORAS` horas (3 por defecto). Reemplaza a la inactividad de 48 h para esos estados.
- Nueva alerta `SIN_ETA`: pedido en ruta sin hora estimada de llegada cuando la ventana comienza en `PEDIDOS_AVISO_SIN_ETA_HORAS` horas o menos (4 por defecto), o ya comenzó.
- Ambas se avisan al proveedor por su chat (con el enlace de un toque) y se resuelven solas cuando llega una novedad. Migración 011 amplía los tipos permitidos.
- El orquestador **avisa al abrir** ("Atención: hay 1 atrasada y 2 en riesgo (OC-…)") y responde "¿qué riesgos hay?" o "¿alguna sin respuesta del seguimiento?" con el detalle de cada orden y qué conviene hacer según a quién le toca actuar (aprobador, proveedor, transportista, recepcionista).
