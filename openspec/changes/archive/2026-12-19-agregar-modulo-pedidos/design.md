# Diseño: Módulo Pedidos y capa de IA intercambiable

**Módulos:** `pedidos` (nuevo), `mensajeria` (extensión)

## Contexto
El informe CChC-Gemines 2026 mide que solo 5% de las constructoras ve en tiempo real dónde está su pedido y que 84% tuvo problemas en obra por eso; el plazo es lo más importante (4,9/5) y lo que más falla (79%); el seguimiento vive en correo y WhatsApp (93% y 88%) sin registro; solo 28% tiene reglas escritas para resolver problemas. El diseño base es SPEC-OC-TRACKING-001 (`Docs/openspec_agente_orquestado_de_trazabilidad_de_pedidos_oc.md`), adaptado a las convenciones del proyecto. El agente de IA corre con un modelo local en Ollama y más adelante con OpenRouter.

## Decisiones
- **La máquina de estados vive en datos** (`prc.PedidosTransiciones`: origen, destino, rol, y si exige ETA, observación, evidencia o cantidades) — porque se puede revisar, auditar y ajustar sin tocar código ni el cliente. Alternativa descartada: constantes en PHP/JS (el cliente y el servidor se desincronizan).
- **Permiso por ruta (RBAC) + permiso por transición (servicio)** — el RBAC del proyecto es por método HTTP + ruta y no conoce estados. Los roles reciben GET/POST sobre `/pedidos`; el servicio decide qué transición puede ejecutar cada uno sobre cada pedido.
- **Actor y rol siempre desde la sesión** — el ejemplo base los recibía en el cuerpo (suplantable). Aquí un usuario con varios roles actúa con el que habilita la transición.
- **Registro de eventos de solo inserción, forzado en la BD** — un trigger `INSTEAD OF UPDATE, DELETE` lanza error (BR-01). No depende de que el código se porte bien. Alternativa descartada: columna `Activo` con borrado lógico (rompería la inmutabilidad).
- **Riesgo calculado sin IA** (`PedidosService::evaluarRiesgo`, función pura) — un modelo local pequeño no es fiable para decidir cuándo avisar un atraso; una regla sí. Funciona con el modelo apagado y se puede probar con una fecha fija.
- **El modelo extrae, el servidor decide.** `PedidosAsistente` pide JSON con esquema fijo, valida cada campo, restringe orden y estado a lo que ese usuario puede ejecutar, **deduce el destino coherente desde las cantidades** y corre `validarTransicion` (la misma que una transición real). Nunca ejecuta: devuelve una propuesta que la persona confirma. Alternativa descartada: *function calling* nativo (varía entre modelos de Ollama y delegaría decisiones al modelo).
- **Un único cliente compatible con OpenAI** (`AgenteService`) — Ollama (`/v1`) y OpenRouter exponen el mismo contrato; cambiar de proveedor es cambiar `LLM_PROVIDER`, `LLM_BASE_URL`, `LLM_MODEL`, `LLM_API_KEY`. Fail-closed: sin proveedor+modelo (y clave en OpenRouter) el agente no responde. El adaptador de Anthropic se eliminó.
- **El proveedor es un contacto con cuenta** (`prc.Contactos.IdUsuario`) — reutiliza el vínculo ya construido para el chat web; así el aislamiento por proveedor es el mismo.
- **Avisos al proveedor por su chat web**, como mensaje del sistema (remitente `AGENTE`, no cambia la atención a PERSONA). Mejor esfuerzo: una falla del aviso nunca revierte el cambio de estado.
- **`viaAgente` solo etiqueta el canal** (`AGENTE_IA`); no otorga permisos. Un usuario podría etiquetar a mano su propia acción: es un riesgo aceptado porque el actor sigue siendo él y todo queda auditado.

## Modelo de datos
Schema `prc`, PK `INT IDENTITY`, toda tabla con `FechaCreacion`, `FechaActualizacion`, `UsuarioCreacion`, `Activo`.
- `Obras` — destino del pedido (nombre único activo).
- `OrdenesCompra` — número único, obra, proveedor (`Contactos`), emisor/aprobador/repartidor (`sis.Usuarios`, GUID), estado (CHECK con los 21 estados), ventana desde/hasta (CHECK hasta > desde), responsable de recepción, plazo de pago (0–365), ETA, ingreso a bodega, último evento.
- `OrdenesCompraDetalle` — líneas (SKU único por OC; solicitada > 0; despachada/recibida ≥ 0; estado PENDIENTE/OK/FALTANTE/DANADO). `ON DELETE CASCADE`: composición estricta con la cabecera.
- `PedidosEventos` — **solo inserción** (trigger). Estado anterior/nuevo, rol, actor, canal, fecha, ETA vigente, observaciones, evidencia JSON y foto de las cantidades JSON (`ISJSON`).
- `PedidosTransiciones` — 30 transiciones sembradas (idempotente).
- `PedidosAlertas` — una abierta por (pedido, tipo) con índice único filtrado; notificada/resuelta.
- Roles nuevos: `Comprador`, `Aprobador`, `Repartidor`, `Recepcionista` (`Proveedor` ya existía). Módulo `/pedidos` con GET/POST/PUT.
- `Database::resolvePrimaryKey()` registra las PK nuevas.

## API
| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| GET | `/api/pedidos` | GET `/pedidos` | Lista con riesgo y KPIs; filtros estado, obra, proveedor, q, riesgo, mios, activos |
| GET | `/api/pedidos/detalle?id=` | GET | Cabecera, líneas, línea de tiempo, acciones del usuario |
| GET | `/api/pedidos/catalogos` | GET | Obras, proveedores y repartidores (según rol) |
| GET | `/api/pedidos/indicadores` | GET | Cumplimiento por proveedor y por obra |
| POST | `/api/pedidos` | POST | Crear OC (borrador) |
| PUT | `/api/pedidos` | PUT | Editar OC en borrador o devuelta |
| POST | `/api/pedidos/transicion` | POST | Cambio de estado (403/404/409/422 según la regla) |
| POST | `/api/pedidos/interpretar` | POST | Propuesta de la IA a partir de texto libre (no ejecuta) |
| POST | `/api/pedidos/obras` | POST | Crear obra |

Códigos: 403 rol sin permiso o segregación; 404 pedido no visible (no revela existencia); 409 transición inexistente o pedido cerrado; 422 datos faltantes con detalle por campo.

## UI
`modules/pedidos.js`: tarjetas KPI (activos, pendientes de mi acción, en riesgo, atrasados, en disputa; clic filtra), lista con semáforo y "Tu turno", detalle con alertas, líneas, acciones del rol y línea de tiempo, formulario de transición según lo que exige cada paso (ETA, cantidades por SKU, evidencia, transportista), nueva OC con estándar mínimo, asistente de IA (propuesta → revisar → confirmar) e indicadores. Todo texto dinámico se escapa antes de `innerHTML`.

## Riesgos
- **Modelo local pequeño (7B):** puede elegir mal el estado o inventar datos. Mitigado: el servidor valida y deduce el destino desde datos duros; el humano confirma; baja confianza se advierte. La primera consulta tarda (~40 s al cargar el modelo); timeout configurable (`LLM_TIMEOUT`).
- **Privacidad al pasar a OpenRouter:** el texto del usuario y un resumen de sus pedidos salen a un tercero. Se envía solo lo mínimo (sin evidencias, firmas ni datos de otros proveedores); documentado en `.env.example`.
- **Visibilidad del Recepcionista:** ve todos los pedidos hasta que exista asignación de personas a obras.
- **Zona horaria:** las ventanas sin zona se interpretan en America/Santiago; el navegador envía ISO con zona.
- **Un worker, dos tareas:** las alertas viven en `mensajeria_worker` (una sola instancia); si el proceso cae, Docker lo reinicia.
