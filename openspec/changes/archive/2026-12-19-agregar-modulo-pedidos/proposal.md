# Propuesta: Módulo Pedidos — trazabilidad de órdenes de compra en tiempo real

## Módulos afectados
- `pedidos` — **nuevo** (ruta `/pedidos`, `/api/pedidos/*`, schema `prc`). Se registrará en `openspec/modules.md` con estado `Propuesto`.
- `mensajeria` — existente. Se extiende con la **Etapa C** que quedó pendiente en el cambio `agregar-canal-web-mensajeria`: herramientas del agente de IA sobre pedidos. **Además se modifica el requerimiento "Agente de IA"**: hoy depende solo de la API de Claude (`ANTHROPIC_API_KEY`); pasa a una capa de modelo intercambiable (**Ollama local ahora, OpenRouter después**).
- `admin-roles` — existente, **sin cambio de código**: solo se agregan roles y permisos por migración (ver *Impacto*).

> Fuente del diseño base: `Docs/openspec_agente_orquestado_de_trazabilidad_de_pedidos_oc.md` (SPEC-OC-TRACKING-001).
> Fuente del problema: `Docs/Informe CChC Gemines 2026.pdf` y `Docs/Presentacion CChC Gemines.pdf`.

## Por qué

El estudio Gemines–CChC 2026 (43 empresas mandantes socias, medición octubre 2026) identifica la **trazabilidad del despacho como la brecha más visible entre proveedor y obra**. Datos que justifican el módulo:

| Hallazgo | Dato | Dónde |
|---|---|---|
| Solo una minoría sabe dónde está su pedido | **5%** tiene trazabilidad en tiempo real; 30% depende de llamar o escribir; 30% no ve nada hasta que llega a obra | Informe cap. 10 |
| La falta de visibilidad ya causa daño | **84%** tuvo problemas en obra por no saber dónde estaba su pedido (14% con frecuencia) | Informe cap. 10 |
| El plazo es lo que más importa y lo que más falla | Relevancia 4,9/5; **79%** lo marca entre sus dos principales problemas | Informe cap. 8 |
| El último tramo es el cuello de botella | Coordinar despacho con avance de obra **67%**; cumplir ventanas horarias **65%**; errores/discrepancias de despacho 30%; falta de info post-despacho 28% | Informe cap. 10 |
| El seguimiento vive en conversaciones personales | Correo **93%**, WhatsApp **88%**; plataforma colaborativa 28%; sistema de tracking solo **14%** | Informe caps. 10 y 15 |
| Lo informal no queda registrado | 47% resuelve en terreno sin notificación formal; "lo que se resuelve en terreno no entra en la evaluación del proveedor" | Informe cap. 12 |
| Faltan reglas para cuando algo falla | Solo **28%** tiene política formal de resolución (47% en 2018); solo 21% sigue en las mismas condiciones tras un problema | Informe caps. 12 y 14 |
| La OC no fija lo necesario | El informe recomienda un estándar mínimo de OC: **fecha y ventana de entrega, responsable y plazo de pago** | Informe cap. 19 |
| El circuito de aprendizaje no existe | "Lo aprendido al resolver un problema debería volver a la evaluación del proveedor y a la próxima OC. Ese circuito es hoy la pieza que falta" | Informe cap. 19; Presentación lám. 18 |
| La IA entra, pero no en el despacho | 72% usa o evalúa IA; solo 42% para seguimiento de OC/logística | Informe cap. 15 |

El informe cierra la brecha con tres compromisos que el proveedor debe ofrecer: **aviso de despacho, hora estimada de llegada y alerta temprana de atraso** (cap. 10, "Para el proveedor"). Este módulo los convierte en reglas del sistema, no en buenas intenciones.

Perfil objetivo prioritario: **"Escala bajo presión"** (23% de la muestra, más de 10 obras, 60% sin visibilidad del despacho, 17,5% de la jornada perdida en problemas). Por eso el pedido se asocia a una **obra de destino**: el mismo estándar debe sostenerse en muchas faenas.

## Qué cambia

### `pedidos` (nuevo)
- **Orden de compra con estándar mínimo** (cap. 19): número de OC, proveedor, obra de destino, responsable de recepción, **ventana de entrega** (fecha + franja horaria), plazo de pago y líneas por SKU (solicitado / despachado / recibido).
- **Máquina de estados (FSM)** del ciclo completo: `BORRADOR → PENDIENTE_APROBACION → APROBADA → … → EN_RUTA → ENTREGADO_EN_DESTINO → EN_INSPECCION_RECEPCION → RECEPCION_CONFORME → INGRESADO_A_BODEGA`, con ramas `RECHAZADA`, `DEVUELTA_EMISOR`, `REVISION_CON_DIFERENCIAS`, `REPROGRAMADO`, `INCIDENCIA_RUTA`, `RECEPCION_PARCIAL`, `RECEPCION_RECHAZADA` y `EN_DISPUTA_O_REPOSICION` (diagrama completo en el spec base).
- **Registro de eventos inmutable (append-only)**: cada transición inserta un evento con actor, rol, canal de origen, observaciones y evidencia; nunca se edita ni se borra. Es la base para que el seguimiento deje de ser "un caso en WhatsApp" y pase a ser "un dato" (cap. 10).
- **ETA y ventana obligatorias** al pasar a `EN_RUTA`; **motivo + nueva ETA** al reprogramar. Responde a "hora estimada de llegada" y "coordinar con el avance de obra".
- **Control por ítem** en revisión de origen y en recepción (solicitado vs despachado vs recibido); un faltante o daño genera `RECEPCION_PARCIAL` y alerta (responde al 30% con errores/discrepancias de despacho).
- **Evidencia de recepción**: foto, número de guía, firma.
- **Segregación de funciones**: quien emite la OC no la aprueba.
- **Alertas de atraso y de inactividad (SLA)**: aviso *antes* del atraso (ETA vencida o próxima a vencer, ventana horaria en riesgo) y por inactividad en un estado (p. ej. > 24 h en `PENDIENTE_APROBACION` o `APROBADA` sin revisión de bodega).
- **Línea de tiempo del pedido** visible para todos los actores que participan en él (cada uno solo ve sus pedidos).
- **Cierre del circuito de aprendizaje** (cap. 19): cada pedido cerrado deja indicadores por proveedor — cumplimiento de ETA, diferencias de recepción, incidencias, tiempo de resolución — para alimentar su evaluación. Solo el cálculo y la consulta; la evaluación formal del proveedor queda fuera de alcance.
- **Disputa / reposición** con registro escrito y plazo objetivo de respuesta (el distribuidor debe resolver en ~1 semana, cap. 11).

### `mensajeria` (extensión — Etapa C)
- El agente de IA del chat web gana **herramientas acotadas** sobre pedidos: consultar estado/timeline de un pedido y proponer una transición a partir de texto libre (*"Recibí 8 cajas de la OC-…, faltan 2"*, *"Llega el martes a las 15:00"*).
- Siempre **human-in-the-loop**: el agente propone, el usuario confirma. Si la confianza es baja o hay discrepancia (faltante/daño), se escala al emisor o se traspasa a persona.
- Cada acción del agente registra canal `AGENTE_IA` y el usuario humano que confirmó.
- Aislamiento: el agente solo ve pedidos del proveedor/usuario de la conversación (403 si no).
- Notificación al siguiente actor tras cada transición, por los canales que ya existen (correo, Telegram, chat web).

### `mensajeria` (modificación — capa de modelo de IA intercambiable)
Decisión del usuario: el flujo de agentes corre con **un modelo local en Ollama** y **más adelante con OpenRouter**. Hoy `AgenteService` está atado a `https://api.anthropic.com/v1/messages` y `config/mensajeria.php` lee `ANTHROPIC_API_KEY`.
- **Un solo cliente compatible con OpenAI** (`/v1/chat/completions`): Ollama y OpenRouter exponen ese mismo contrato, así que pasar de uno a otro es **cambiar variables de entorno**, sin tocar código. Queda como interfaz `LlmClient` con un único adaptador.
- Configuración por `.env`: `LLM_PROVIDER` (`ollama` | `openrouter`), `LLM_BASE_URL`, `LLM_MODEL`, `LLM_API_KEY` (obligatoria solo con OpenRouter), `LLM_TIMEOUT`. Fail-closed: sin configuración válida el agente no responde y el chat indica atención por el equipo (mismo comportamiento que hoy sin clave).
- `ANTHROPIC_API_KEY` deja de ser requisito; el adaptador de Anthropic **no se mantiene** (ver *Fuera de alcance*).
- **Diseño pensado para modelos locales pequeños**, que fallan más que un modelo grande:
  - El modelo solo **extrae/propone** en JSON con esquema fijo; el backend **valida el esquema y la transición** contra la tabla de transiciones. Nunca se ejecuta lo que el modelo "decide".
  - Reintento acotado ante JSON inválido; si persiste, traspaso a persona.
  - No se depende de *function calling* nativo (varía según el modelo de Ollama): se usa salida estructurada validada.
  - Tiempos de respuesta largos (CPU/GPU local): el chat muestra "el agente está escribiendo" y el timeout es configurable.
- Desde el contenedor, Ollama se alcanza en el host (`http://host.docker.internal:11434`); queda documentado en `.env.example` y `docker-compose.yml`.

## Adaptaciones al spec base (necesarias por las reglas del proyecto)

El documento de ejemplo es un buen punto de partida, pero **no se puede copiar tal cual**. Cambios obligatorios:

| Ejemplo | En este proyecto | Motivo |
|---|---|---|
| Tablas `OrdenCompra`, `PedidoTrackingLog` sin schema | `prc.OrdenesCompra`, `prc.OrdenesCompraDetalle`, `prc.PedidosEventos` (plural, PascalCase, schema `prc`) | Convenciones de BD (`CLAUDE.md`) |
| `IdEmisor INT`, `IdUsuarioActor INT` | `UNIQUEIDENTIFIER` referenciando `sis.Usuarios` | PK de `sis` es GUID |
| `VARCHAR`, `DATETIME2` | `NVARCHAR`, `DATETIMEOFFSET` | Convención; textos con `N'...'` |
| Sin columnas de auditoría | `FechaCreacion`, `FechaActualizacion`, `UsuarioCreacion`, `Activo` en toda tabla | Auditoría obligatoria |
| `PedidoTrackingLog` "nunca se elimina" | Tabla de eventos **sin** `Activo` ni UPDATE/DELETE desde la aplicación; el borrado lógico no aplica a un log inmutable | Compatible con la regla de auditoría: es una tabla de solo inserción |
| `POST /api/v1/pedidos/{numeroOC}/transicion` | `POST /api/pedidos/{id}/transicion` bajo el pipeline `Auth → Module → RBAC` | Rutas y router del proyecto |
| `rolActor` e `idUsuarioActor` en el cuerpo de la petición | El actor y su rol **salen de la sesión**, nunca del cliente | Evita suplantación (seguridad) |
| `canalOrigen` libre (`WHATSAPP`, `EMAIL`…) | `WEB`, `CORREO`, `TELEGRAM`, `AGENTE_IA` (valores validados contra lista permitida) | WhatsApp no existe como canal hoy; ver *Fuera de alcance* |
| `AGENTE_IA` ejecuta transiciones delegadas | El agente **propone**; ejecuta un humano con identidad verificada | Reduce el riesgo de transiciones falsas por texto no confiable |
| `HTTP 422` / `409` / `403` | Se respetan; el proyecto ya usa 403 para RBAC y errores de validación | — |
| Permisos por rol en una sola tabla de transiciones | Permiso de **ruta** por RBAC existente + permiso de **transición por rol** dentro del servicio de pedidos (tabla de transiciones permitidas) | RBAC actual es por método HTTP + ruta; no sabe de estados |

## Decisiones de alcance

1. **Actores = roles de `sis.Roles`**, creados por migración: `Comprador` (emisor), `Aprobador`, `Proveedor` (ya existe; actúa como bodega de origen), `Repartidor`, `Recepcionista`. El agente no es un rol: es un canal.
2. **Un pedido = una OC** (sin dividir despachos en varios envíos ni consolidar varias OC) en esta primera versión.
3. **Obra de destino como texto/catálogo simple** (`prc.Obras`), sin módulo de obras completo.
4. **Actualización de pantalla por consulta periódica** (como el chat web), sin WebSockets.
5. **Alertas por un proceso en segundo plano** (el mismo patrón del worker de mensajería), no por cron externo.
6. **Evidencia como URL/metadatos y firma como texto/imagen pequeña** guardados en la BD; sin almacenamiento de archivos grandes en esta versión.
7. El módulo se entrega **por etapas**: A) OC + FSM + log + timeline + permisos; B) alertas y SLA + indicadores; C) herramientas del agente en `mensajeria`.
8. **Modelo de IA: Ollama local primero, OpenRouter después**, ambos por API compatible con OpenAI y solo por configuración. Modelo verificado: `qwen2.5-coder:7b`.
9. **Las alertas y los avisos de atraso no dependen del modelo**: son reglas deterministas (ETA vencida, ventana en riesgo, inactividad). La IA solo interpreta texto libre; si el modelo está caído, el módulo sigue funcionando completo.
10. **Privacidad por etapa**: con Ollama los datos de pedidos no salen de la máquina. Al pasar a OpenRouter sí salen a un tercero; antes de esa migración se enviará al modelo solo lo mínimo necesario (sin datos de otros proveedores, sin evidencias ni firmas) y se dejará constancia en el diseño.

## Impacto

- **BD** (migraciones `.sql` con `sqlcmd -f 65001`):
  - Tablas nuevas en `prc`: `OrdenesCompra`, `OrdenesCompraDetalle`, `PedidosEventos`, `Obras`, y tabla de transiciones permitidas (`PedidosTransiciones`: estado origen, estado destino, rol, requiere ETA/evidencia/observación).
  - Registrar en `Database::resolvePrimaryKey()` (`$pkMap`) las PK que no sean `Id<Entidad>`.
  - Módulo y rutas en `sis.Modulos` / `sis.ModulosRutas` y **al menos un permiso GET en `sis.PermisosAcciones` asignado a un rol** (trampa conocida de `CLAUDE.md`); si no, el módulo no aparece en el menú.
  - Roles nuevos y su matriz de permisos, por migración.
- **Backend**: `PedidoModel`, `PedidoEventoModel`, `PedidoService` (FSM, reglas y validaciones), `PedidoController`; rutas `/api/pedidos/*`; proceso de alertas (worker). Extensión de `mensajeria` con servicio de herramientas del agente.
- **Frontend**: `modules/pedidos.js` (listado, detalle, timeline, formulario de transición, alertas) + registro en `router.js`. JS/CSS nativo; todo texto dinámico escapado antes de `innerHTML`.
- **Seguridad/RBAC**: ruta `/pedidos` **protegida** (ni pública ni auth-only). Visibilidad por fila verificada en backend (403): el `Proveedor` solo ve OC propias; el `Repartidor`, las asignadas; el `Recepcionista`, las de su obra. El actor sale de la sesión. Estado y rol validados contra la tabla de transiciones, no contra lo que envía el cliente. `Audit::log` en creación, aprobación, rechazo, cada transición, disputa y acciones del agente.
- **Operación**: variables nuevas `LLM_PROVIDER`, `LLM_BASE_URL`, `LLM_MODEL`, `LLM_API_KEY`, `LLM_TIMEOUT` (en `.env.example` y `docker-compose.yml`) y umbrales de SLA con valores por defecto; ningún secreto en el código. `LLM_API_KEY` solo por `.env` (gitignorado), nunca al navegador, logs ni auditoría. Requisito local: Ollama instalado con el modelo descargado (`ollama pull <modelo>`).
- **Código afectado en `mensajeria`**: `app/Services/AgenteService.php` (URL y cabeceras de Anthropic), `config/mensajeria.php` (lee `ANTHROPIC_API_KEY`), `scripts/mensajeria_worker.php` (mensaje de "nada configurado"), `.env.example`, `docker-compose.yml`. Se actualizan también los escenarios del spec que mencionan `ANTHROPIC_API_KEY`.

## Fuera de alcance

- Pagos, facturación y conciliación (el plazo de pago se **registra** en la OC, no se procesa).
- WMS interno (ubicación por pasillo/estante).
- **WhatsApp** como canal: es el 88% del seguimiento hoy, pero requiere proveedor de mensajería y plantillas aprobadas; se deja como siguiente cambio sobre `mensajeria`.
- Integración con plataformas externas (iConstruye, ERP, BIM) y GPS en tiempo real del vehículo.
- Evaluación y homologación formal de proveedores (Sello Pro, puntaje): solo se **exponen indicadores** para alimentarla.
- Tipología de clientes (clusters) y segmentación de oferta.
- División de un pedido en varios despachos, devoluciones/logística inversa completa y post-venta en terreno.
- Autoregistro de usuarios; los crea un administrador.
- Mantener el adaptador de la API de Claude/Anthropic en paralelo; se reemplaza por la capa Ollama/OpenRouter.
- Instalar, descargar o administrar Ollama; entrenar o ajustar modelos; *fine-tuning*.
- Selección automática de modelo, balanceo entre modelos o *fallback* de Ollama a OpenRouter (cambio manual por `.env`).

## Decisiones delegadas por el usuario ("implementa la mejor alternativa que cumpla con los dolores del informe")

Las preguntas abiertas de la primera versión de esta propuesta se resolvieron así, siempre eligiendo lo que más reduce los dolores medidos por el informe:

| Pregunta | Decisión | Dolor del informe que atiende |
|---|---|---|
| ¿Desde qué lado se opera? | **Ambos, con cuentas y roles separados** (Comprador, Aprobador, Recepcionista del lado de la constructora; Proveedor y Repartidor externos). Cada uno solo ve lo suyo. | El pedido se pierde entre las partes (84% con problemas por falta de visibilidad). |
| ¿WhatsApp? | **No en esta entrega.** El aviso al proveedor va por su chat web. WhatsApp requiere un proveedor de mensajería y plantillas aprobadas; es un cambio posterior sobre `mensajeria`. | Hoy el seguimiento vive en correo (93%) y WhatsApp (88%); aquí queda registrado y medible. |
| ¿Repartidor con cuenta? | **Sí, con cuenta propia** (rol Repartidor): solo así la ETA y los hitos de entrega quedan firmados por quien los informa. | 65% no logra cumplir ventanas horarias; sin ETA propia no hay aviso anticipado. |
| ¿Etapas A, B y C? | **Las tres en este cambio.** | Cada etapa cubre un dolor distinto: trazabilidad (A), aviso anticipado e indicadores (B), seguimiento sin tipear en pantallas (C). |
| ¿Ventana obligatoria? | **Sí, en toda OC.** | Estándar mínimo de OC recomendado por el informe (cap. 19). |
| ¿Modelo de Ollama? | **`qwen2.5-coder:7b`** (ya instalado en esta máquina), configurable por `LLM_MODEL`. Verificado contra el modelo real. | 72% usa o evalúa IA, pero solo 14% la aplica al seguimiento de pedidos. |
| ¿Ollama dónde? | En el host; el contenedor lo alcanza por `host.docker.internal` (`extra_hosts` agregado para Linux). | — |
| ¿Varios agentes? | **Un agente de interpretación + reglas deterministas para alertas.** Un modelo local pequeño no es fiable para decidir cuándo avisar un atraso; una regla sí lo es y funciona con el modelo apagado. | Aviso *antes* del atraso (cap. 10) sin depender de que el modelo esté disponible. |

### Decisiones de diseño adicionales

- **El servidor manda, el modelo propone.** El destino de una recepción o revisión se **deduce de las cantidades** (si 8 de 10, es parcial aunque el modelo diga "conforme"). Se comprobó con el modelo real que, sin esa regla, un modelo de 7B se equivoca.
- **El agente del chat informa el estado de los pedidos del propio proveedor** (solo lectura), para responder "¿cómo va mi pedido?" sin que nadie tenga que buscarlo.
- **Un pedido = una OC**; sin despachos parciales ni consolidación en esta versión.
- **Recepcionista ve todos los pedidos** (no hay todavía asignación de personas a obras). Queda como mejora.
