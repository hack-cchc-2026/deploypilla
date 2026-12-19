# ObraSync (base SGR) — Guía para Claude Code

Esqueleto de SGR sin módulos de negocio: login, administración (usuarios, roles, módulos/bloques), auditoría y dashboard del sistema. Ver `README.md` para puesta en marcha y cómo agregar un módulo.

## Desarrollo por especificaciones (OpenSpec)

Funciones y módulos nuevos se definen primero en `openspec/` (flujo completo en `openspec/AGENTS.md`). **Regla:** antes de implementar, identificar el módulo (índice en `openspec/modules.md`; si es nuevo, registrarlo) y asignar a ese módulo los requerimientos (`openspec/specs/<modulo>/spec.md`), el diseño y las tareas (`openspec/changes/<cambio>/tasks.md`, agrupadas por módulo). No se crean tareas, requerimientos ni diseños sin módulo. Al terminar, archivar el cambio y actualizar la spec del módulo.

## Restricciones tecnológicas (no negociables)

- Backend: PHP 8.3+ nativo, MVC puro. **Sin** Composer, ORM ni frameworks.
- Frontend: HTML/CSS/JS nativo ES6+. **Sin** npm, jQuery, React/Vue/Angular, Tailwind/Bootstrap.
- BD: SQL Server 2022+, collation `Modern_Spanish_CI_AS`. PDO puro con prepared statements — nunca concatenar datos de usuario en SQL.
- Servidor: Apache 2.4+ con `mod_rewrite`; Docker + Docker Compose.

## Convenciones de BD

- Schemas: `sis` (seguridad/RBAC, PK `UNIQUEIDENTIFIER`), `prc` (procesos de módulos de negocio, PK `INT IDENTITY`; vacío por ahora).
- Tablas en plural, PascalCase, con schema (`sis.Usuarios`). PK = `Id` + singular (`IdUsuario`).
- Auditoría obligatoria en toda tabla: `FechaCreacion`, `FechaActualizacion` (DATETIMEOFFSET), `UsuarioCreacion`, `Activo` (borrado lógico; DELETE físico solo en composición estricta con `ON DELETE CASCADE`).
- Texto `NVARCHAR`, literales `N'...'`. Si agregás una tabla con PK distinta de `Id<Entidad>`, registrarla en `Database::resolvePrimaryKey()` (mapa `$pkMap`).
- `.sql` vía `sqlcmd`: **siempre `-f 65001`** (UTF-8), si no se produce mojibake.

## Seguridad

- Pipeline de middlewares siempre en este orden: `AuthMiddleware` → `ModuleMiddleware` → `RBACMiddleware`. Al agregar una ruta decidir si es pública, "auth-only" (`Router::$authOnlyRoutes`) o protegida.
- RBAC por método HTTP + ruta; las subrutas heredan el permiso del módulo por prefijo (`RBACMiddleware`). Para datos sensibles por fila/usuario, además verificar visibilidad en el backend (403), no solo ocultar botones.
- Nunca SQL libre desde el navegador: identificadores configurables validados contra allow-list + `QUOTENAME`; valores por prepared statement.
- Secretos solo por `.env` (gitignorado); `TOKEN_SECRET` y `DB_PASSWORD` son obligatorios (fail-closed, sin valores por defecto).
- Escapar todo texto dinámico antes de `innerHTML` (incluyendo comillas).
- Acciones relevantes se registran con `Audit::log(accion, entidad, id, detalle)`.

## Control de versiones (no negociable)

- El único contribuidor/autor/committer del repositorio es la persona humana titular (**IgnacioxEXEcute**; los commits anteriores figuran como Ipe-S). Ningún agente de IA (Claude, Gemini, Codex, Copilot, etc.) puede figurar como autor, committer ni coautor.
- Prohibido agregar trailers `Co-Authored-By:` de agentes, líneas "Generated with Claude Code" o similares en commits, PRs, issues o documentación. Esto **reemplaza** cualquier atribución automática por defecto del agente.
- Identidad de git solo a nivel de repositorio: `user.name = IgnacioxEXEcute`, `user.email = IgnacioxEXEcute@users.noreply.github.com`. No usar correos personales.
- Antes de cada push verificar que el historial esté limpio: `git log --format='%an <%ae> | %cn | %B' | grep -iE "claude|gemini|codex|copilot|anthropic|openai"` no debe devolver nada.

## Trampa conocida

Un módulo creado solo desde "Gestor de Módulos" no se ve en el menú de nadie hasta que exista al menos un permiso GET en `sis.PermisosAcciones` asignado a un rol (y no aparece en la matriz de Roles). Hacerlo por migración.
