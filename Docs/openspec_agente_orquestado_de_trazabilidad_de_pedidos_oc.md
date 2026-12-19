# Specification: Orquestador de Trazabilidad de Pedidos en Tiempo Real (OC)

## 1. Metadata
- **Spec ID:** `SPEC-OC-TRACKING-001`
- **Version:** `1.0.0`
- **Status:** `Draft`
- **Domain:** Supply Chain / Procurement / Real-Time Order Tracking
- **Pattern:** Event-Driven Finite State Machine (FSM) + AI Orchestrator Agent

---

## 2. Purpose & Scope
Implementar un **agente orquestado** capaz de trazar en tiempo real el ciclo de vida completo de un pedido asociado a una **Orden de Compra (OC)**, desde su emisión hasta su ingreso final en bodega.

El sistema debe garantizar **trazabilidad inmutable (append-only)** de cada transición, validar precondiciones por rol, gestionar discrepancias (faltantes o daños), registrar la fecha estimada de entrega (ETA) por parte del transportista y permitir la confirmación final del recepcionista.

### Out of Scope
- Procesamiento de pagos y conciliación bancaria/contable.
- Gestión de WMS interno (ubicación por pasillo/estante dentro de la bodega).

---

## 3. Actors & Permissions (RBAC)

| Actor / Rol | Código de Rol | Responsabilidad Principal | Transiciones Permitidas |
| :--- | :--- | :--- | :--- |
| **Emisor (Comprador)** | `EMISOR` | Crea y emite la OC con SKUs, cantidades y proveedor. | `BORRADOR -> PENDIENTE_APROBACION`, `DEVUELTA_EMISOR -> PENDIENTE_APROBACION` |
| **Aprobador (Jefatura/Finanzas)** | `APROBADOR` | Autoriza, devuelve o rechaza la OC. | `PENDIENTE_APROBACION -> APROBADA \| RECHAZADA \| DEVUELTA_EMISOR` |
| **Bodega Origen (Proveedor)** | `BODEGA_ORIGEN` | Revisa stock contra OC, prepara el pedido y lo entrega al transporte. | `APROBADA -> EN_REVISION_ORIGEN`, `EN_REVISION_ORIGEN -> EN_PREPARACION \| REVISION_CON_DIFERENCIAS`, `EN_PREPARACION -> EMPACADO -> LISTO_PARA_RETIRO -> ENTREGADO_A_TRANSPORTISTA` |
| **Repartidor / Transportista** | `REPARTIDOR` | Retira el pedido, informa ETA e hitos de despacho/entrega. | `ENTREGADO_A_TRANSPORTISTA -> EN_RUTA`, `EN_RUTA -> REPROGRAMADO \| INCIDENCIA_RUTA \| ENTREGADO_EN_DESTINO` |
| **Recepcionista (Empresa)** | `RECEPCIONISTA` | Inspecciona físicamente el pedido contra la OC, valida estado e ingresa a bodega. | `ENTREGADO_EN_DESTINO -> EN_INSPECCION_RECEPCION`, `EN_INSPECCION_RECEPCION -> RECEPCION_CONFORME \| RECEPCION_PARCIAL \| RECEPCION_RECHAZADA`, `RECEPCION_CONFORME -> INGRESADO_A_BODEGA` |
| **Agente Orquestador (Sistema)** | `AGENTE_IA` | Interpreta mensajes/documentos no estructurados, valida reglas FSM y dispara alertas/SLAs. | Ejecuta transiciones delegadas con verificación de identidad y evidencia. |

---

## 4. State Machine (FSM)

```text
[BORRADOR]
   └──> [PENDIENTE_APROBACION]
           ├──> [RECHAZADA] (Final)
           ├──> [DEVUELTA_EMISOR] ──> [PENDIENTE_APROBACION]
           └──> [APROBADA]
                   └──> [EN_REVISION_ORIGEN]
                           ├──> [REVISION_CON_DIFERENCIAS] ──> [EN_PREPARACION]
                           └──> [EN_PREPARACION]
                                   └──> [EMPACADO]
                                           └──> [LISTO_PARA_RETIRO]
                                                   └──> [ENTREGADO_A_TRANSPORTISTA]
                                                           └──> [EN_RUTA] (Requiere ETA)
                                                                   ├──> [REPROGRAMADO] ──> [EN_RUTA]
                                                                   ├──> [INCIDENCIA_RUTA] ──> [EN_RUTA]
                                                                   └──> [ENTREGADO_EN_DESTINO]
                                                                           └──> [EN_INSPECCION_RECEPCION]
                                                                                   ├──> [RECEPCION_PARCIAL] ──> [EN_DISPUTA_O_REPOSICION]
                                                                                   ├──> [RECEPCION_RECHAZADA] ──> [EN_DISPUTA_O_REPOSICION]
                                                                                   └──> [RECEPCION_CONFORME]
                                                                                           └──> [INGRESADO_A_BODEGA] (Final)
```

---

## 5. Business Rules & Validation Requirements

- **BR-01 (Trazabilidad Inmutable):** Todo cambio de estado **DEBE** insertar un nuevo registro en `PedidoTrackingLog` con `timestamp`, `estado_anterior`, `estado_nuevo`, `rol_actor`, `id_usuario_actor` y `canal_origen`. Nunca se debe sobrescribir ni eliminar un evento histórico.
- **BR-02 (Control por Ítem):** En `EN_REVISION_ORIGEN` y `EN_INSPECCION_RECEPCION`, se deben validar las cantidades por SKU (`CantidadSolicitada` vs `CantidadDespachada` vs `CantidadRecibida`).
- **BR-03 (ETA Obligatoria):** La transición `ENTREGADO_A_TRANSPORTISTA -> EN_RUTA` **DEBE** rechazar la solicitud (`HTTP 422`) si no incluye `fecha_estimada_entrega` (ISO-8601).
- **BR-04 (Reprogramación):** Todo paso a `REPROGRAMADO` debe incluir una nueva `fecha_estimada_entrega` y un motivo en `observaciones`.
- **BR-05 (Evidencia de Recepción):** Al pasar a `RECEPCION_PARCIAL`, `RECEPCION_RECHAZADA` o `RECEPCION_CONFORME`, el sistema debe admitir y persistir evidencia (`url_foto`, `numero_guia`, `firma_digital`) en `payload_evidencia_json`.
- **BR-06 (Ingreso a Bodega):** Solo un pedido en `RECEPCION_CONFORME` (o aprobado manualmente por el `EMISOR` tras una recepción parcial) puede transicionar a `INGRESADO_A_BODEGA`, registrando `fecha_ingreso_bodega`.
- **BR-07 (Segregación de Funciones):** El `EMISOR` de una OC no puede actuar como `APROBADOR` de esa misma OC.

---

## 6. Data Model (SQL Schema)

```sql
CREATE TABLE OrdenCompra (
    IdOrdenCompra        INT IDENTITY(1,1) PRIMARY KEY,
    NumeroOC             VARCHAR(50) NOT NULL UNIQUE,
    IdEmisor             INT NOT NULL,
    IdAprobador          INT NULL,
    IdProveedor          INT NOT NULL,
    EstadoActual         VARCHAR(40) NOT NULL,
    FechaEmision         DATETIME2 NOT NULL DEFAULT SYSDATETIME(),
    FechaEstimadaEntrega DATETIME2 NULL,
    FechaIngresoBodega   DATETIME2 NULL
);

CREATE TABLE OrdenCompraDetalle (
    IdDetalle            INT IDENTITY(1,1) PRIMARY KEY,
    IdOrdenCompra        INT NOT NULL FOREIGN KEY REFERENCES OrdenCompra(IdOrdenCompra),
    SKU                  VARCHAR(50) NOT NULL,
    Descripcion          VARCHAR(200) NOT NULL,
    CantidadSolicitada   DECIMAL(12,2) NOT NULL,
    CantidadDespachada   DECIMAL(12,2) NULL,
    CantidadRecibida     DECIMAL(12,2) NULL,
    EstadoItem           VARCHAR(30) NOT NULL DEFAULT 'PENDIENTE' -- PENDIENTE, OK, FALTANTE, DANADO
);

CREATE TABLE PedidoTrackingLog (
    IdLog                BIGINT IDENTITY(1,1) PRIMARY KEY,
    IdOrdenCompra        INT NOT NULL FOREIGN KEY REFERENCES OrdenCompra(IdOrdenCompra),
    EstadoAnterior       VARCHAR(40) NULL,
    EstadoNuevo          VARCHAR(40) NOT NULL,
    RolActor             VARCHAR(30) NOT NULL,
    IdUsuarioActor       INT NULL,
    CanalOrigen          VARCHAR(30) NOT NULL, -- WEB, API, WHATSAPP, EMAIL, AGENTE_IA
    FechaEvento          DATETIME2 NOT NULL DEFAULT SYSDATETIME(),
    Observaciones        NVARCHAR(MAX) NULL,
    PayloadEvidenciaJson NVARCHAR(MAX) NULL
);
```

---

## 7. API Contract (Core Endpoints)

### 7.1 Execute State Transition
- **Endpoint:** `POST /api/v1/pedidos/{numeroOC}/transicion`
- **Description:** Valida permisos, reglas FSM y ejecuta un cambio de estado registrando la auditoría.

**Request Payload:**
```json
{
  "estadoNuevo": "EN_RUTA",
  "rolActor": "REPARTIDOR",
  "idUsuarioActor": 402,
  "canalOrigen": "WHATSAPP",
  "fechaEstimadaEntrega": "2026-12-22T15:00:00Z",
  "observaciones": "Pedido retirado de bodega origen, en camino a sucursal central.",
  "items": [
    {
      "sku": "SKU-10023",
      "cantidadDespachada": 10,
      "cantidadRecibida": null,
      "estadoItem": "OK"
    }
  ],
  "evidencia": {
    "numeroGuia": "GD-99812",
    "urlFoto": "https://storage.example.com/evidencia/gd-99812.jpg"
  }
}
```

**Success Response (`200 OK`):**
```json
{
  "numeroOC": "OC-2026-00451",
  "estadoAnterior": "ENTREGADO_A_TRANSPORTISTA",
  "estadoActual": "EN_RUTA",
  "fechaEvento": "2026-12-19T14:22:10Z",
  "idLog": 10542,
  "siguienteActorNotificado": "RECEPCIONISTA"
}
```

**Error Responses:**
- `403 Forbidden`: El `rolActor` no tiene permiso para ejecutar esa transición.
- `409 Conflict`: Transición inválida desde el `estadoActual` según la FSM.
- `422 Unprocessable Entity`: Faltan campos obligatorios (ej. `fechaEstimadaEntrega` en `EN_RUTA`).

### 7.2 Get Order Timeline
- **Endpoint:** `GET /api/v1/pedidos/{numeroOC}/tracking`
- **Description:** Retorna el estado actual de la OC, el detalle por SKU y la línea de tiempo cronológica de eventos.

---

## 8. AI Orchestrator Agent Behavior

El agente orquestado debe exponer las siguientes capacidades:
1. **Ingesta Omnicanal:** Procesar mensajes entrantes desde Email, WhatsApp o Webhooks (ej. *"Recibí 8 cajas de la OC-2026-00451, faltan 2"* o *"Llega el martes a las 15:00"*).
2. **Extracción Estructurada:** Convertir texto libre o PDFs (guías de despacho) al contrato JSON de `/transicion`.
3. **Human-in-the-Loop (Confirmación):** Si la confianza de extracción es baja o detecta una discrepancia (`FALTANTE`/`DANADO`), el agente debe solicitar confirmación antes de cerrar el estado o escalar al `EMISOR`.
4. **Notificaciones Reactivas y SLA:**
   - Notificar automáticamente al siguiente actor responsable tras cada transición exitosa.
   - Emitir alertas cuando una orden supere un umbral de inactividad (ej. `> 24h` en `PENDIENTE_APROBACION` o `APROBADA` sin revisión de bodega).

---

## 9. Acceptance Criteria (Given / When / Then)

- **Scenario 1: Transición exitosa a EN_RUTA con ETA**
  - **Given** una OC en estado `ENTREGADO_A_TRANSPORTISTA`
  - **When** el `REPARTIDOR` envía una transición a `EN_RUTA` incluyendo `fechaEstimadaEntrega`
  - **Then** el sistema actualiza `EstadoActual = EN_RUTA`, guarda `FechaEstimadaEntrega`, registra un evento en `PedidoTrackingLog` y notifica al `RECEPCIONISTA`.

- **Scenario 2: Bloqueo por falta de ETA**
  - **Given** una OC en estado `ENTREGADO_A_TRANSPORTISTA`
  - **When** el `REPARTIDOR` intenta pasar a `EN_RUTA` sin `fechaEstimadaEntrega`
  - **Then** el sistema rechaza la operación con `HTTP 422` y mantiene el estado anterior.

- **Scenario 3: Detección de faltante en recepción**
  - **Given** una OC en `EN_INSPECCION_RECEPCION` con `CantidadSolicitada = 10`
  - **When** el `RECEPCIONISTA` reporta `CantidadRecibida = 8`
  - **Then** el sistema marca el ítem como `FALTANTE`, cambia el estado a `RECEPCION_PARCIAL` y alerta al `EMISOR` y `BODEGA_ORIGEN`.