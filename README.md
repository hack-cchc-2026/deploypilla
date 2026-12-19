# Deploypilla

Repositorio del equipo **Deploypilla** en el Hack 2026 CChC (18 al 20 de diciembre de 2026).

**Track:** Agentes para la cadena de valor

---

# ObraSync

ObraSync: plataforma de **trazabilidad de pedidos en obras de construcción** a partir de documentación e instrucciones enviadas desde un dispositivo, procesadas por un orquestador de agentes. Parte del esqueleto SGR Base (login, administración, auditoría y dashboard del sistema); los módulos de negocio se definen en `openspec/`. Conserva lo transversal:

| Incluido | Dónde |
|---|---|
| Login / logout, bloqueo anti fuerza bruta (por email e IP), cambio de contraseña forzado, perfil y avatar | `AuthController`, `AuthModel`, `sis.LoginIntentosFallidos` |
| Administración: **Gestión de Usuarios**, **Gestión de Roles** (matriz de permisos), **Gestor de Módulos** (+ bloques del menú) | `/admin/*` |
| **Auditoría** de acciones (login, altas/bajas/cambios de usuarios, roles, módulos) | `/auditoria`, `app/Core/Audit.php`, `sis.Auditoria` |
| Dashboard con KPIs del propio sistema | `/dashboard` |
| RBAC por método HTTP + ruta, pipeline `Auth → Module → RBAC` | `app/Middleware/`, `app/Core/Router.php` |

Stack: PHP 8.3 nativo (MVC, sin Composer), JS/CSS nativo, SQL Server 2022, Apache/Docker. Ver `CLAUDE.md` para las reglas.

## Puesta en marcha (paso a paso)

### Requisitos

- **Docker Desktop** (incluye Docker Compose). En Windows usa WSL2; el instalador lo activa y puede pedir reiniciar. Instalación: <https://www.docker.com/products/docker-desktop/> o `winget install -e --id Docker.DockerDesktop`.
- **Git** para clonar el repositorio.
- Puertos libres: `8081` (app), `8444` (HTTPS) y `1434` (SQL Server). No hace falta instalar PHP ni SQL Server en tu equipo.

### Instalación

Todos los comandos se ejecutan desde la raíz del proyecto (donde está `docker-compose.yml`).

1. **Clonar el repositorio** y entrar a la carpeta del proyecto.

2. **Abrir Docker Desktop** y esperar a que diga *Engine running*. Verificar con `docker --version` en una terminal nueva.

3. **Crear el archivo `.env`** a partir del ejemplo:

   ```powershell
   # PowerShell (Windows)
   Copy-Item .env.example .env
   ```
   ```bash
   # Git Bash / Linux / macOS
   cp .env.example .env
   ```

4. **Completar `.env`** (está en `.gitignore`: nunca se commitea ni se comparte por chat/correo):
   - `DB_PASSWORD`: contraseña del usuario `sa` de SQL Server. Debe ser compleja (mínimo 8 caracteres, con mayúsculas, minúsculas, números y un símbolo) o el contenedor de la BD no arranca. Ejemplo: `Sgr_Dev#2026`.
   - `TOKEN_SECRET`: cadena aleatoria larga, distinta por persona/entorno. Para generarla en PowerShell:

     ```powershell
     -join ((1..32) | ForEach-Object { '{0:x2}' -f (Get-Random -Maximum 256) })
     ```

     (o `php -r "echo bin2hex(random_bytes(32));"` si tenés PHP).

5. **Levantar los contenedores** (la primera vez descarga imágenes y puede tardar varios minutos):

   ```bash
   docker compose up -d --build
   ```

6. **Esperar a que SQL Server esté sano**. Comprobar con:

   ```bash
   docker ps --format "{{.Names}} {{.Status}}"
   ```

   Deben aparecer `sgr_base_app` y `sgr_base_sqlserver`; el segundo pasa de `health: starting` a `healthy` en ~30-60 s.

7. **Crear la base de datos y el esquema** (solo la primera vez):

   ```bash
   docker exec sgr_base_app php /var/www/html/scripts/apply_migrations.php
   ```

8. **Crear la contraseña del administrador** (solo la primera vez):

   ```bash
   docker exec sgr_base_app php /var/www/html/scripts/seed_admin.php
   ```

   Imprime una contraseña aleatoria **que no se vuelve a mostrar**: anotala. Si la perdés, volvé a ejecutar este comando para generar otra.

9. **Entrar a la app**: <http://localhost:8081> con usuario `admin@sgr.local` y la contraseña del paso anterior. Al primer ingreso el sistema pide cambiarla.

### Uso diario

| Acción | Comando |
|---|---|
| Arrancar (ya instalado) | `docker compose up -d` |
| Parar (conserva los datos) | `docker compose stop` |
| Ver logs de la app | `docker logs -f sgr_base_app` |
| Reconstruir tras cambios en `docker/` | `docker compose up -d --build` |
| Borrar todo, **incluida la BD** | `docker compose down -v` (luego repetir pasos 5 a 8) |

El código del proyecto está montado como volumen en el contenedor, así que los cambios en `app/` y `public/` se ven sin reconstruir.

### Problemas frecuentes

- **`docker` no se reconoce**: cerrar y abrir la terminal (o reiniciar) tras instalar Docker Desktop.
- **`failed to connect to the docker API` / `docker_engine`**: Docker Desktop no está abierto; iniciarlo y esperar a *Engine running*.
- **`sgr_base_sqlserver` queda `unhealthy` o se reinicia**: `DB_PASSWORD` no cumple la complejidad exigida. Corregir `.env`, luego `docker compose down -v` y `docker compose up -d --build`.
- **Puerto ocupado** (`8081`, `8444` o `1434`): cerrar el programa que lo usa o cambiar el puerto izquierdo en `docker-compose.yml`.
- **Error de conexión al aplicar migraciones**: la BD aún está arrancando; esperar a `healthy` y reintentar.
- **Caracteres raros al ejecutar `.sql` a mano**: usar siempre `sqlcmd -f 65001`.

### Sin Docker

 exportar `DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASSWORD/TOKEN_SECRET`, correr los mismos scripts con `php scripts/...` y servir `public/` con Apache + `mod_rewrite` (o `php -S` con un router que delegue en `public/index.php`). Requiere las extensiones `pdo_sqlsrv` y `sqlsrv`.

## Roles sembrados

`admin` (todo), `operador` (dashboard + ver usuarios), `auditor` (dashboard + auditoría).

## Agregar un módulo

1. **BD** (migración numerada en `database/migrations/`, con `sqlcmd -f 65001`): fila en `sis.ModulosRutas`, **al menos un permiso GET** en `sis.PermisosAcciones` (más POST/PUT/PATCH/DELETE si aplica) y su asignación en `sis.RolesPermisos`. Crear el módulo solo desde "Gestor de Módulos" no basta: sin permiso GET asignado a un rol no aparece en el menú ni en la matriz de Roles.
2. **Backend**: `app/Models/<X>Model.php`, `app/Controllers/<X>Controller.php` (extiende `BaseController`) y rutas en `Router::registerStaticRoutes()`.
3. **Frontend**: `public/assets/js/modules/<x>.js` y registrarlo en `SGR_Router.modules` y `SGR_Router.scriptMap` (`public/assets/js/router.js`).
4. Tablas de negocio en el schema `prc` (PK `INT IDENTITY`), con las columnas de auditoría estándar y borrado lógico.

## Diferencias respecto al SGR completo

- Sin Asistente (Ollama), validador de firmas, cargas masivas, reportes, gráficas, jobs, beneficios, formateador/validador de archivos ni conexiones a BD externas (`ExternalDatabase`, `config/databases.php`).
- `database/init.sql` es un esquema consolidado (reemplaza init + migraciones 008-010, 014-015 del original). Políticas RLS (desactivadas) y la función `fn_ObtenerMenuUsuario` (sin uso) no se portaron.
- BD, contenedores y puertos con nombres distintos (`sgr_base_db`, `sgr_base_*`, 8081/8444/1434) para convivir con el SGR original.
- `seed_admin.php` ya no usa una contraseña fija.
