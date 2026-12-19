# Índice de módulos

Todo requerimiento, diseño y tarea se asigna a uno de estos módulos. Si el módulo no existe, se agrega aquí **antes** de especificar.

| Slug | Nombre | Ruta | Schema | Estado | Spec |
|---|---|---|---|---|---|
| `autenticacion` | Autenticación y perfil | `/login`, `/api/auth/*` | `sis` | Implementado | [spec](specs/autenticacion/spec.md) |
| `dashboard` | Dashboard | `/dashboard` | `sis` | Implementado | [spec](specs/dashboard/spec.md) |
| `admin-usuarios` | Gestión de Usuarios | `/admin/usuarios` | `sis` | Implementado | [spec](specs/admin-usuarios/spec.md) |
| `admin-roles` | Gestión de Roles | `/admin/roles` | `sis` | Implementado | [spec](specs/admin-roles/spec.md) |
| `admin-modulos` | Gestor de Módulos | `/admin/modulos` | `sis` | Implementado | [spec](specs/admin-modulos/spec.md) |
| `auditoria` | Auditoría | `/auditoria` | `sis` | Implementado | [spec](specs/auditoria/spec.md) |
| `mensajeria` | Mensajería (correo, Telegram, chat web y consultas de seguimiento) | `/mensajeria`, `/api/mensajeria/*` | `prc` | Implementado | [spec](specs/mensajeria/spec.md) |
| `pedidos` | Mis pedidos | `/pedidos` | `prc` | Implementado | [spec](specs/pedidos/spec.md) |
| `proveedores` | Proveedores | `/proveedores` | `prc` | Implementado | [spec](specs/proveedores/spec.md) |

Estados: `Propuesto` → `En desarrollo` → `Implementado` → `Obsoleto`.
