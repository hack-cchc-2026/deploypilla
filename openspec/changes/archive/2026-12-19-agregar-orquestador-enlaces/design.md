# Diseño: Orquestador por enlace

**Módulo:** `pedidos`

## Contexto
La app exige sesión. Quien está en terreno necesita actuar en segundos desde el celular. El orquestador reutiliza `PedidosService` (FSM, permisos, validaciones, registro inmutable) y `PedidosAsistente` (propuesta validada), y agrega la credencial por enlace y la página.

## Decisiones
- **Enlace atado a (pedido, persona), no a un estado** — la persona suele hacer varios pasos seguidos (bodega: revisar, preparar, empacar…). Un enlace por estado obligaría a reenviar cinco links. La FSM valida cada paso, así que un enlace "viejo" no puede saltarse el flujo.
- **El actor es la persona del enlace** — se usa su contexto real (roles, visibilidad), no un usuario genérico; el evento y la auditoría quedan a su nombre.
- **Solo roles operativos** (`BODEGA_ORIGEN`, `REPARTIDOR`, `RECEPCIONISTA`): aprobar es una decisión de control interno que exige sesión.
- **Emisión**: cada persona puede generarse el suyo; el Comprador y el administrador pueden enviarlo a la persona responsable. El destinatario debe poder actuar sobre ese pedido.
- **Modo = f(acciones disponibles)**: `CHECK` si todas las acciones del usuario son "simples" (sin ETA, motivo, evidencia ni cantidades); `CHAT` si alguna necesita datos; `CONSULTA` si no tiene acciones; `FINAL` si el pedido está cerrado. Calculado en el servidor.
- **Chat sin estado en el servidor**: el cliente reenvía los últimos 4 mensajes de la persona; así un diálogo de varios turnos ("llego mañana a las 15" → "falta el motivo" → "hay tráfico") no requiere sesión ni tabla de conversaciones.
- **Doble toque en el check** — evita registrar por accidente en un celular.
- **Token en el cuerpo de las llamadas a la API** y en la URL solo de la página; `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `noindex`.
- **Límite de uso del chat por enlace** (8/min, en la BD) porque cada mensaje cuesta una consulta al modelo.

## Modelo de datos
`prc.PedidosEnlaces`: pedido, usuario, `TokenHash` CHAR(64) único (SHA-256), vencimiento, revocación, último uso, usos, contador de chat, emisor. Canales `ENLACE` y `VOZ` en `CK_PedidosEventos_Canal`.

## API
| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| GET | `/o/{token}` | Público | Página móvil (igual para cualquier token) |
| POST | `/api/enlace/estado` | Público (token) | Modo, pedido, acciones, resumen |
| POST | `/api/enlace/chat` | Público (token) | Consulta o propuesta; nunca ejecuta |
| POST | `/api/enlace/accion` | Público (token) | Ejecuta un paso (check, o propuesta confirmada) |
| POST | `/api/pedidos/enlace` | RBAC `/pedidos` POST | Genera un enlace |
| GET | `/api/pedidos/enlace/destinatarios` | RBAC `/pedidos` GET | Personas que pueden recibirlo |

## UI
Página móvil: tarjeta del pedido (estado, semáforo, ventana, ETA, alertas), bloque de acción según el modo, chat con micrófono y lectura en voz alta, últimos movimientos. Conversación por voz manos libres: habla, escucha, y con una propuesta pendiente acepta "confirmo" o "cancela".

## Riesgos
- **Reenvío del enlace**: quien lo tenga actúa como esa persona. Mitigado con vigencia corta, alcance a un pedido y a pasos operativos, revocación y auditoría.
- **Token en logs de Apache**: la URL queda en el access log del servidor. Aceptado; tratar los logs como sensibles.
- **Voz**: depende del navegador (Chrome/Edge/Safari) y de HTTPS en celulares; no se probó con micrófono real, solo el chat de texto y la página.
- **Modelo local**: la primera consulta del día tarda ~40 s; el check no depende del modelo.
