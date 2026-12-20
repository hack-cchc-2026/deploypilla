# Índice de módulos

Todo requerimiento, diseño y tarea se asigna a uno de estos módulos. Si el módulo no existe, se agrega aquí **antes** de especificar.

| Slug | Nombre | Ruta | Schema | Estado | Spec |
|---|---|---|---|---|---|
| `autenticacion` | Autenticación y perfil | `/login`, `/api/auth/*` | `sis` | Implementado | [spec](specs/autenticacion/spec.md) |
| `dashboard` | Dashboard | `/dashboard` | `sis` | Implementado | [spec](specs/dashboard/spec.md) |
| `admin-usuarios` | Gestión de Usuarios | `/admin/usuarios` | `sis` | Implementado | [spec](specs/admin-usuarios/spec.md) |
| `admin-roles` | Gestión de Roles | `/admin/roles` | `sis` | Implementado | [spec](specs/admin-roles/spec.md) |
| `admin-agente` | Configuración del agente | `/admin/agente`, `/api/admin/agente` | `sis` | Implementado | [spec archivada](changes/archive/2026-12-20-configurar-recordatorios-agente/specs/admin-agente/spec.md) |
| `admin-modulos` | Gestor de Módulos | `/admin/modulos` | `sis` | Implementado | [spec](specs/admin-modulos/spec.md) |
| `auditoria` | Auditoría | `/auditoria` | `sis` | Implementado | [spec](specs/auditoria/spec.md) |
| `mensajeria` | Mensajería (correo, Telegram, chat web, consultas de seguimiento, órdenes de compra por correo y agente de IA) | `/mensajeria`, `/api/mensajeria/*` | `prc` | Implementado | [spec](specs/mensajeria/spec.md) |
| `pedidos` | Pedidos (trazabilidad de órdenes de compra) | `/pedidos`, `/api/pedidos/*` | `prc` | Implementado | [spec](specs/pedidos/spec.md) |
| `chat-agente` | Chat con el agente | `/chat-agente`, `/api/chat-agente` | `prc` | Implementado | [spec archivada](changes/archive/2026-12-20-crear-chat-agente/specs/chat-agente/spec.md) |
| `orquestador` | Orquestador (órdenes de compra por conversación desde un enlace) | `/orquestador`, `/c/{token}`, `/api/orquestador/*` | `prc` | Implementado | [spec](specs/orquestador/spec.md) |
| `proveedores` | Proveedores (administración de la ficha y uso por los agentes) | `/proveedores`, `/api/proveedores` | `prc` | Implementado | [spec](specs/proveedores/spec.md) |
| `obras` | Obras (administración y ventanas de entrega por obra) | `/obras`, `/api/obras` | `prc` | Implementado | [spec](specs/obras/spec.md) |

| `correo-ai` | Correo y revisión (bandeja del agente, adjuntos almacenados y descarga) | `/correo-ai` | `prc` | En desarrollo | [spec](specs/correo-ai/spec.md) |
| `ordenes-compra` | Órdenes de compra en PDF (documento imprimible estándar CChC-Gemines) | `/ordenes-compra` | `prc` | Implementado | [spec](specs/ordenes-compra/spec.md) |
| `guias-despacho` | Guías de despacho recibidas del proveedor (revisión en formato estándar imprimible) | `/guias-despacho` | `prc` | Implementado | [spec](specs/guias-despacho/spec.md) |

Estados: `Propuesto` → `En desarrollo` → `Implementado` → `Obsoleto`.
