# Diseño: Orquestador conversacional de órdenes de compra

**Módulo:** `orquestador`

## Contexto
Ya existen el enlace operativo de Pedidos (un paso de un pedido), el asistente que extrae datos de texto libre y el motor de voz. Falta una conversación que **arme una orden desde cero**, con estado entre mensajes, y que cubra proveedor y obra.

## Decisiones
- **Un enlace = una persona + una conversación**: `prc.OrquestadorEnlaces` guarda el hash del token y `EstadoJson` (borrador de la orden, datos del proveedor nuevo, acción pendiente, última orden creada, última pregunta). Alternativa descartada: tabla de conversaciones y mensajes — innecesaria; lo que importa es el borrador.
- **Extracción con ejemplos**: un modelo mediano confundía proveedor con obra y pegaba la cantidad a la descripción. Se resolvió con reglas explícitas y ejemplos en el prompt, y con limpieza defensiva en el servidor (quita "(contacto)" final y la cantidad inicial).
- **Intenciones cerradas**: `crear_oc`, `crear_proveedor`, `consultar_oc`, `consultar_proveedor`, `listar_ordenes`, `enviar_aprobacion`, `confirmar`, `cancelar`, `otra`. Cualquier otra cosa cae en `otra` y recibe la lista de lo que sí se puede hacer.
- **Faltantes deterministas**: `evaluarOc` revisa obra, proveedor, ventana futura, responsable, plazo (0–365) y productos, y detecta ambigüedades ("hay varias obras: A, B"). El agente pregunta exactamente eso.
- **Coincidencia de nombres** sin tildes ni signos: igual → único → ambiguo → inexistente (se creará). Evita duplicar proveedores y obras.
- **Una sola confirmación por escritura** (`pendiente`): crear OC (con obra y proveedor si faltan, en una transacción), registrar proveedor, enviar a aprobación. Tras ingresar una OC se ofrece enviarla a aprobación.
- **Sin cuentas ni aprobaciones por enlace** — son decisiones de control interno; el enlace es una credencial que puede estar en un chat.
- **Proveedor sin cuenta permitido**: la orden queda asignada y el personal opera por él; el aviso por chat y los enlaces del proveedor se omiten hasta que tenga acceso.

## Modelo de datos
`prc.OrquestadorEnlaces(IdOrquestadorEnlace, IdUsuario, Etiqueta, TokenHash CHAR(64) único, ExpiraEn, RevocadoEn, UltimoUsoEn, Usos, ChatVentanaInicio, ChatEnVentana, EstadoJson, IdUsuarioEmisor, auditoría)`. Canal `ENLACE` en el primer evento de la línea de tiempo de la orden.

## API
| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| GET | `/api/orquestador` | RBAC GET | Enlaces y destinatarios |
| POST | `/api/orquestador/enlace` | RBAC POST | Genera un enlace (token una sola vez) |
| DELETE | `/api/orquestador` | RBAC DELETE | Revoca un enlace |
| GET | `/c/{token}` | Público | Página de la conversación |
| POST | `/api/orquestador/estado` | Público (token) | Saludo, borrador y pendiente |
| POST | `/api/orquestador/chat` | Público (token) | Un mensaje → pregunta, confirmación o consulta |
| POST | `/api/orquestador/accion` | Público (token) | Confirmar o cancelar lo pendiente |
| POST | `/api/orquestador/hablar` · `/escuchar` | Público (token) | Voz con el modelo de audio |

## UI
Página móvil: chat con la tarjeta del borrador (campos reunidos, lo que falta y avisos como "la obra X no existe: se creará"), botones de confirmar/cancelar, sugerencias de inicio, micrófono y voz continua. Pantalla de gestión: tabla de enlaces (estado, uso, borrador pendiente) y generación con la URL visible una sola vez.

## Riesgos
- **Enlace filtrado**: quien lo tenga ingresa órdenes y crea proveedores a nombre del Comprador durante 12 h. Mitigado con vigencia corta, revocación, límite por minuto, auditoría de cada acción y alcance reducido.
- **Extracción errónea** (modelo): el borrador es visible en pantalla y nada se escribe sin confirmar; el servidor valida fechas, cantidades y nombres.
- **Duplicados por nombres parecidos**: la coincidencia ignora tildes y mayúsculas, pero "Ferretería Sur" y "Ferretería del Sur" se consideran distintos; ante ambigüedad pregunta.
