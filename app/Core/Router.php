<?php
/**
 * SGR - Router
 * 
 * Intercepta la solicitud HTTP, resuelve la ruta contra modulos_rutas,
 * ejecuta la cadena de middlewares y despacha al controlador correcto.
 * 
 * Flujo:
 * 1. Extraer path y método HTTP del Request
 * 2. Buscar ruta en BD (modulos_rutas)
 * 3. Ejecutar Middleware pipeline (sesión → módulo habilitado → permisos RBAC)
 * 4. Despachar al controlador/acción registrado
 */

namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\ModuleMiddleware;
use App\Middleware\RBACMiddleware;

class Router
{
    private Request $request;
    private Response $response;

    /**
     * Rutas registradas manualmente (para endpoints que no están en BD)
     * Formato: ['METHOD' => ['/path' => ['controller' => 'Class', 'action' => 'method']]]
     */
    private array $staticRoutes = [];

    /**
     * Rutas que no requieren autenticación
     */
    private array $publicRoutes = [
        '/api/auth/login',
        '/api/auth/logout',
        '/api/health',
        '/obrasync',
        '/',
        // Confirmación de consultas de seguimiento: la autorización es el token de un solo uso
        '/seguimiento/confirmar',
        // Orquestador por enlace: la credencial es el token del enlace (ver EnlaceController)
        '/api/enlace/estado',
        '/api/enlace/despacho',
        '/api/enlace/despacho/iniciar',
        '/api/enlace/despacho/recepcion',
        '/api/enlace/proveedor',
        '/api/enlace/proveedor/confirmar',
        '/api/enlace/proveedor/qr',
        '/api/enlace/accion',
        // Orquestador conversacional por enlace (la credencial es el token del enlace)
        '/api/orquestador/estado',
        '/api/orquestador/chat',
        '/api/orquestador/accion',
        '/api/orquestador/hablar',
        '/api/orquestador/escuchar',
    ];

    /**
     * Rutas que requieren autenticación pero NO control RBAC
     * (son endpoints internos del sistema, no módulos registrados)
     */
    private array $authOnlyRoutes = [
        '/api/auth/menu',
        '/api/auth/perfil',
        '/api/auth/avatar',
        '/api/auth/cambiar-password',
        '/api/auth/telegram',
        '/correo-ai/adjunto',
    ];

    public function __construct(Request $request, Response $response)
    {
        $this->request  = $request;
        $this->response = $response;
        $this->registerStaticRoutes();
    }

    /**
     * Registrar rutas estáticas del sistema (auth, health, etc.)
     */
    private function registerStaticRoutes(): void
    {
        // Autenticación
        $this->addRoute('POST', '/api/auth/login', 'App\\Controllers\\AuthController', 'login');
        $this->addRoute('POST', '/api/auth/logout', 'App\\Controllers\\AuthController', 'logout');
        $this->addRoute('GET', '/api/auth/menu', 'App\\Controllers\\AuthController', 'menu');
        $this->addRoute('GET', '/api/auth/perfil', 'App\\Controllers\\AuthController', 'perfil');
        $this->addRoute('PUT', '/api/auth/perfil', 'App\\Controllers\\AuthController', 'actualizarPerfil');
        $this->addRoute('POST', '/api/auth/avatar', 'App\\Controllers\\AuthController', 'subirAvatar');
        $this->addRoute('POST', '/api/auth/cambiar-password', 'App\\Controllers\\AuthController', 'cambiarPassword');
        // Código de vínculo de Telegram del propio usuario: auth-only (cada quien genera el suyo)
        $this->addRoute('POST', '/api/auth/telegram', 'App\\Controllers\\AuthController', 'telegramCodigo');

        // Health check
        $this->addRoute('GET', '/api/health', 'App\\Controllers\\HealthController', 'check');

        // Auditoría (solo lectura; el módulo ya existía registrado en sis.ModulosRutas)
        $this->addRoute('GET', '/api/auditoria', 'App\\Controllers\\AuditoriaController', 'index');
        $this->addRoute('GET', '/api/auditoria/acciones', 'App\\Controllers\\AuditoriaController', 'acciones');

        // Gestor de Módulos (Switchboard)
        $this->addRoute('GET', '/api/admin/modulos', 'App\\Controllers\\ModulosController', 'index');
        $this->addRoute('POST', '/api/admin/modulos', 'App\\Controllers\\ModulosController', 'store');
        $this->addRoute('PUT', '/api/admin/modulos', 'App\\Controllers\\ModulosController', 'update');
        $this->addRoute('PATCH', '/api/admin/modulos', 'App\\Controllers\\ModulosController', 'toggle');
        $this->addRoute('DELETE', '/api/admin/modulos', 'App\\Controllers\\ModulosController', 'destroy');

        // Bloques de Módulos (secciones del menú lateral) — sub-recurso de Gestor de Módulos,
        // hereda su RBAC vía la regla de prefijo de RBACMiddleware
        $this->addRoute('GET', '/api/admin/modulos/bloques', 'App\\Controllers\\BloquesModulosController', 'index');
        $this->addRoute('POST', '/api/admin/modulos/bloques', 'App\\Controllers\\BloquesModulosController', 'store');
        $this->addRoute('PUT', '/api/admin/modulos/bloques', 'App\\Controllers\\BloquesModulosController', 'update');
        $this->addRoute('PATCH', '/api/admin/modulos/bloques', 'App\\Controllers\\BloquesModulosController', 'toggle');

        // Gestión de Usuarios
        $this->addRoute('GET', '/api/admin/usuarios', 'App\\Controllers\\UsuariosController', 'index');
        $this->addRoute('GET', '/api/admin/agente', 'App\\Controllers\\ConfiguracionAgenteController', 'index');
        $this->addRoute('PUT', '/api/admin/agente', 'App\\Controllers\\ConfiguracionAgenteController', 'update');
        $this->addRoute('POST', '/api/admin/usuarios', 'App\\Controllers\\UsuariosController', 'store');
        $this->addRoute('PUT', '/api/admin/usuarios', 'App\\Controllers\\UsuariosController', 'update');
        $this->addRoute('PATCH', '/api/admin/usuarios', 'App\\Controllers\\UsuariosController', 'toggle');
        $this->addRoute('DELETE', '/api/admin/usuarios', 'App\\Controllers\\UsuariosController', 'destroy');
        $this->addRoute('POST', '/api/admin/usuarios/roles', 'App\\Controllers\\UsuariosController', 'syncRoles');
        $this->addRoute('POST', '/api/admin/usuarios/reset-password', 'App\\Controllers\\UsuariosController', 'resetPassword');

        // Gestión de Roles
        $this->addRoute('GET', '/api/admin/roles', 'App\\Controllers\\RolesController', 'index');
        $this->addRoute('POST', '/api/admin/roles', 'App\\Controllers\\RolesController', 'store');
        $this->addRoute('PUT', '/api/admin/roles', 'App\\Controllers\\RolesController', 'update');
        $this->addRoute('PATCH', '/api/admin/roles', 'App\\Controllers\\RolesController', 'toggle');
        $this->addRoute('DELETE', '/api/admin/roles', 'App\\Controllers\\RolesController', 'destroy');

        // Roles - Matriz de Permisos
        $this->addRoute('GET', '/api/admin/roles/permisos', 'App\\Controllers\\RolesController', 'getPermissions');
        $this->addRoute('POST', '/api/admin/roles/permisos', 'App\\Controllers\\RolesController', 'syncPermissions');
        $this->addRoute('POST', '/api/admin/roles/toggle-permiso', 'App\\Controllers\\RolesController', 'togglePermission');

        // Roles - Usuarios asignados
        $this->addRoute('GET', '/api/admin/roles/usuarios', 'App\\Controllers\\RolesController', 'getUsers');
        $this->addRoute('POST', '/api/admin/roles/usuarios', 'App\\Controllers\\RolesController', 'assignUser');
        $this->addRoute('DELETE', '/api/admin/roles/usuarios', 'App\\Controllers\\RolesController', 'removeUser');

        // Mensajería (correo y Telegram). Las subrutas heredan el permiso del módulo /mensajeria
        // por prefijo (RBACMiddleware); ninguna es pública ni auth-only.
        $this->addRoute('GET', '/api/mensajeria/estado', 'App\\Controllers\\MensajeriaController', 'estado');
        $this->addRoute('GET', '/api/mensajeria/contactos', 'App\\Controllers\\MensajeriaController', 'contactos');
        $this->addRoute('POST', '/api/mensajeria/contactos', 'App\\Controllers\\MensajeriaController', 'crearContacto');
        $this->addRoute('PUT', '/api/mensajeria/contactos', 'App\\Controllers\\MensajeriaController', 'actualizarContacto');
        $this->addRoute('DELETE', '/api/mensajeria/contactos', 'App\\Controllers\\MensajeriaController', 'bajaContacto');
        $this->addRoute('POST', '/api/mensajeria/contactos/vinculo-telegram', 'App\\Controllers\\MensajeriaController', 'vinculoTelegram');
        $this->addRoute('GET', '/api/mensajeria/conversaciones', 'App\\Controllers\\MensajeriaController', 'conversaciones');
        $this->addRoute('PUT', '/api/mensajeria/conversaciones', 'App\\Controllers\\MensajeriaController', 'cambiarAtencion');
        $this->addRoute('GET', '/api/mensajeria/usuarios-portal', 'App\\Controllers\\MensajeriaController', 'usuariosPortal');
        $this->addRoute('GET', '/api/mensajeria/consultas', 'App\\Controllers\\MensajeriaController', 'consultas');
        $this->addRoute('POST', '/api/mensajeria/consultas', 'App\\Controllers\\MensajeriaController', 'crearConsulta');
        $this->addRoute('GET', '/seguimiento/confirmar', 'App\\Controllers\\SeguimientoController', 'formulario');
        $this->addRoute('POST', '/seguimiento/confirmar', 'App\\Controllers\\SeguimientoController', 'confirmar');
        $this->addRoute('GET', '/api/mensajeria/mensajes', 'App\\Controllers\\MensajeriaController', 'mensajes');
        $this->addRoute('POST', '/api/mensajeria/mensajes', 'App\\Controllers\\MensajeriaController', 'enviar');

        $this->addRoute('GET', '/api/correo-ai', 'App\\Controllers\\CorreoAIController', 'index');
        $this->addRoute('POST', '/api/correo-ai', 'App\\Controllers\\CorreoAIController', 'revisar');
        // Descarga de adjuntos: auth-only (la visibilidad se verifica por fila en el controlador)
        $this->addRoute('GET', '/correo-ai/adjunto', 'App\\Controllers\\CorreoAIController', 'adjunto');
        // Pedidos (trazabilidad de órdenes de compra). Las subrutas heredan el permiso del módulo /pedidos
        // por prefijo (RBACMiddleware); ninguna es pública ni auth-only. La visibilidad por fila y la
        // transición permitida para el rol se verifican además en PedidosService (403).
        $this->addRoute('GET', '/api/pedidos', 'App\\Controllers\\PedidosController', 'index');
        $this->addRoute('GET', '/api/chat-agente', 'App\\Controllers\\ChatAgenteController', 'index');
        $this->addRoute('POST', '/api/chat-agente', 'App\\Controllers\\ChatAgenteController', 'preguntar');
        $this->addRoute('POST', '/api/pedidos', 'App\\Controllers\\PedidosController', 'store');
        $this->addRoute('PUT', '/api/pedidos', 'App\\Controllers\\PedidosController', 'update');
        $this->addRoute('GET', '/api/pedidos/detalle', 'App\\Controllers\\PedidosController', 'detalle');
        $this->addRoute('GET', '/api/pedidos/catalogos', 'App\\Controllers\\PedidosController', 'catalogos');
        $this->addRoute('GET', '/api/pedidos/indicadores', 'App\\Controllers\\PedidosController', 'indicadores');
        $this->addRoute('POST', '/api/pedidos/transicion', 'App\\Controllers\\PedidosController', 'transicion');
        $this->addRoute('POST', '/api/pedidos/retiros', 'App\\Controllers\\PedidosController', 'crearRetiro');
        $this->addRoute('POST', '/api/pedidos/cierre', 'App\\Controllers\\PedidosController', 'cerrarOrden');
        $this->addRoute('POST', '/api/pedidos/obras', 'App\\Controllers\\PedidosController', 'crearObra');
        $this->addRoute('GET', '/api/pedidos/enlace/destinatarios', 'App\\Controllers\\PedidosController', 'enlaceDestinatarios');
        $this->addRoute('POST', '/api/pedidos/enlace', 'App\\Controllers\\PedidosController', 'enlace');
        $this->addRoute('POST', '/api/pedidos/enlace/etapa', 'App\\Controllers\\PedidosController', 'enlaceEtapa');
        $this->addRoute('POST', '/api/pedidos/proveedores', 'App\\Controllers\\PedidosController', 'proveedorCrear');

        // Órdenes de compra (documento imprimible, estándar CChC-Gemines). Las subrutas heredan el permiso del módulo /ordenes-compra
        $this->addRoute('GET', '/api/ordenes-compra', 'App\\Controllers\\OrdenesCompraController', 'index');
        $this->addRoute('POST', '/api/ordenes-compra', 'App\\Controllers\\OrdenesCompraController', 'store');
        $this->addRoute('GET', '/api/ordenes-compra/catalogos', 'App\\Controllers\\OrdenesCompraController', 'catalogos');
        $this->addRoute('GET', '/ordenes-compra/documento', 'App\\Controllers\\OrdenesCompraController', 'documento');

        // Guías de despacho recibidas (revisión en formato estándar). Las subrutas heredan el permiso del módulo /guias-despacho
        $this->addRoute('GET', '/api/guias-despacho', 'App\\Controllers\\GuiasDespachoController', 'index');
        $this->addRoute('GET', '/guias-despacho/documento', 'App\\Controllers\\GuiasDespachoController', 'documento');

        // Acciones públicas: el token del enlace es la credencial.
        $this->addRoute('GET', '/obrasync', 'App\\Controllers\\EnlaceController', 'promocion');
        $this->addRoute('GET', '/o/recepcion/gestion', 'App\\Controllers\\EnlaceController', 'pagina');
        $this->addRoute('GET', '/o/{token}', 'App\\Controllers\\EnlaceController', 'pagina');
        $this->addRoute('GET', '/o/despacho/{token}', 'App\\Controllers\\EnlaceController', 'paginaDespacho');
        $this->addRoute('GET', '/o/proveedor/gestion', 'App\\Controllers\\EnlaceController', 'paginaProveedor');
        $this->addRoute('POST', '/api/enlace/proveedor', 'App\\Controllers\\EnlaceController', 'proveedor');
        $this->addRoute('POST', '/api/enlace/proveedor/confirmar', 'App\\Controllers\\EnlaceController', 'confirmarProveedor');
        $this->addRoute('POST', '/api/enlace/proveedor/qr', 'App\\Controllers\\EnlaceController', 'qrProveedor');
        $this->addRoute('POST', '/api/enlace/despacho', 'App\\Controllers\\EnlaceController', 'despacho');
        $this->addRoute('POST', '/api/enlace/despacho/iniciar', 'App\\Controllers\\EnlaceController', 'iniciarDespacho');
        $this->addRoute('POST', '/api/enlace/despacho/recepcion', 'App\\Controllers\\EnlaceController', 'recepcionDespacho');
        $this->addRoute('POST', '/api/enlace/estado', 'App\\Controllers\\EnlaceController', 'estado');
        $this->addRoute('POST', '/api/enlace/accion', 'App\\Controllers\\EnlaceController', 'accion');

        // Orquestador (órdenes de compra por conversación). Gestión: protegida por RBAC sobre /orquestador
        // (administrador y Comprador). Uso del enlace: PÚBLICO, con el token del enlace como credencial.
        $this->addRoute('GET', '/api/orquestador', 'App\\Controllers\\OrquestadorController', 'index');
        $this->addRoute('DELETE', '/api/orquestador', 'App\\Controllers\\OrquestadorController', 'revocar');
        $this->addRoute('POST', '/api/orquestador/enlace', 'App\\Controllers\\OrquestadorController', 'emitir');
        $this->addRoute('GET', '/api/orquestador/abrir', 'App\\Controllers\\OrquestadorController', 'abrir');
        $this->addRoute('GET', '/api/orquestador/ordenes', 'App\\Controllers\\OrquestadorController', 'ordenes');
        $this->addRoute('GET', '/c/{token}', 'App\\Controllers\\OrquestadorController', 'pagina');
        $this->addRoute('POST', '/api/orquestador/estado', 'App\\Controllers\\OrquestadorController', 'estado');
        $this->addRoute('POST', '/api/orquestador/chat', 'App\\Controllers\\OrquestadorController', 'chat');
        $this->addRoute('POST', '/api/orquestador/accion', 'App\\Controllers\\OrquestadorController', 'accion');
        $this->addRoute('POST', '/api/orquestador/hablar', 'App\\Controllers\\OrquestadorController', 'hablar');
        $this->addRoute('POST', '/api/orquestador/escuchar', 'App\\Controllers\\OrquestadorController', 'escuchar');

        // Proveedores (administración de la ficha). Protegidas por RBAC sobre /proveedores
        $this->addRoute('GET', '/api/proveedores', 'App\\Controllers\\ProveedoresController', 'index');
        $this->addRoute('POST', '/api/proveedores', 'App\\Controllers\\ProveedoresController', 'crear');
        $this->addRoute('PUT', '/api/proveedores', 'App\\Controllers\\ProveedoresController', 'actualizar');
        $this->addRoute('DELETE', '/api/proveedores', 'App\\Controllers\\ProveedoresController', 'baja');

        // Obras y sus ventanas de entrega. Protegidas por RBAC sobre /obras
        $this->addRoute('GET', '/api/obras', 'App\\Controllers\\ObrasController', 'index');
        $this->addRoute('GET', '/api/obras/recepcionistas', 'App\\Controllers\\ObrasController', 'recepcionistas');
        $this->addRoute('GET', '/api/obras/calendario', 'App\\Controllers\\ObrasController', 'calendario');
        $this->addRoute('POST', '/api/obras', 'App\\Controllers\\ObrasController', 'crear');
        $this->addRoute('PUT', '/api/obras', 'App\\Controllers\\ObrasController', 'actualizar');
        $this->addRoute('DELETE', '/api/obras', 'App\\Controllers\\ObrasController', 'baja');

        // Portal del proveedor (chat web). La identidad sale de la sesión; el rol Proveedor solo tiene /portal.
        $this->addRoute('GET', '/api/portal/chat', 'App\\Controllers\\PortalController', 'leer');
        $this->addRoute('POST', '/api/portal/chat', 'App\\Controllers\\PortalController', 'escribir');

        // Dashboard
        $this->addRoute('GET', '/api/dashboard', 'App\\Controllers\\DashboardController', 'index');

        // Vista principal (SPA shell)
        $this->addRoute('GET', '/', 'App\\Controllers\\AppController', 'index');
    }

    /**
     * Registrar una ruta estática
     */
    public function addRoute(string $method, string $path, string $controller, string $action): void
    {
        $this->staticRoutes[strtoupper($method)][$path] = [
            'controller' => $controller,
            'action'     => $action,
        ];
    }

    /**
     * Despachar la solicitud
     */
    public function dispatch(): void
    {
        $method = $this->request->getMethod();
        $path   = $this->request->getPath();

        // 1. Buscar en rutas estáticas
        $route = $this->resolveStaticRoute($method, $path);

        if ($route === null) {
            // Si es una petición API, devolver JSON 404
            if (str_starts_with($path, '/api/')) {
                $this->response->notFound("Ruta no encontrada: [{$method}] {$path}");
                return;
            }

            // Para peticiones de navegador, mostrar página 404 con redirección al login
            $this->response->view('errors.404', [], 404);
            return;
        }

        // 2. Ejecutar pipeline de middlewares (excepto rutas públicas)
        if (!$this->isPublicRoute($path)) {
            $middlewareResult = $this->executeMiddlewarePipeline($method, $path);

            if ($middlewareResult !== true) {
                // El middleware ya envió la respuesta de error
                return;
            }
        }

        // 3. Despachar al controlador
        $this->dispatchToController($route['controller'], $route['action']);
    }

    /**
     * Resolver ruta en el registro estático
     */
    private function resolveStaticRoute(string $method, string $path): ?array
    {
        // Match exacto
        if (isset($this->staticRoutes[$method][$path])) {
            return $this->staticRoutes[$method][$path];
        }

        // Match con parámetros de ruta (ej: /api/admin/modulos/uuid)
        foreach ($this->staticRoutes[$method] ?? [] as $routePath => $routeConfig) {
            $pattern = $this->pathToRegex($routePath);
            if (preg_match($pattern, $path, $matches)) {
                // Extraer parámetros nombrados
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                $routeConfig['params'] = $params;
                return $routeConfig;
            }
        }

        return null;
    }

    /**
     * Convertir path con placeholders a regex
     * Ejemplo: /api/users/{id} → /^\/api\/users\/(?P<id>[^\/]+)$/
     */
    private function pathToRegex(string $path): string
    {
        $pattern = preg_replace('/\{(\w+)\}/', '(?P<$1>[^\/]+)', $path);
        return '#^' . $pattern . '$#';
    }

    /**
     * Verificar si la ruta es pública (no requiere auth)
     */
    private function isPublicRoute(string $path): bool
    {
        // Página del enlace de acción: /o/{token} (el token se valida en las llamadas a /api/enlace/*)
        if (str_starts_with($path, '/o/') || str_starts_with($path, '/c/')) {
            return true;
        }
        foreach ($this->publicRoutes as $publicPath) {
            if ($path === $publicPath) {
                return true;
            }
        }
        return false;
    }

    /**
     * Verificar si la ruta solo requiere autenticación (sin RBAC)
     */
    private function isAuthOnlyRoute(string $path): bool
    {
        foreach ($this->authOnlyRoutes as $authPath) {
            if ($path === $authPath) {
                return true;
            }
        }
        return false;
    }

    /**
     * Ejecutar la cadena de middlewares en orden
     * 
     * Pipeline:
     * 1. AuthMiddleware - Validar sesión/token activo
     * 2. ModuleMiddleware - Verificar que el módulo esté habilitado
     * 3. RBACMiddleware - Verificar permisos del rol para método+ruta
     * 
     * @return bool|void true si todos pasan, void si alguno envía error
     */
    private function executeMiddlewarePipeline(string $method, string $path): bool
    {
        // 1. Autenticación (siempre)
        $authMiddleware = new AuthMiddleware($this->request, $this->response);
        if (!$authMiddleware->handle()) {
            return false;
        }

        // Rutas que solo requieren auth (sin RBAC ni verificación de módulo)
        if ($this->isAuthOnlyRoute($path)) {
            return true;
        }

        // 2. Módulo habilitado
        $moduleMiddleware = new ModuleMiddleware($this->request, $this->response);
        if (!$moduleMiddleware->handle($path)) {
            return false;
        }

        // 3. Control de acceso RBAC
        $rbacMiddleware = new RBACMiddleware($this->request, $this->response);
        if (!$rbacMiddleware->handle($method, $path)) {
            return false;
        }

        return true;
    }

    /**
     * Instanciar controlador y ejecutar acción
     */
    private function dispatchToController(string $controllerClass, string $action): void
    {
        // Verificar que el controlador existe
        if (!class_exists($controllerClass)) {
            $this->response->internalError("Controlador no encontrado: {$controllerClass}");
            return;
        }

        $controller = new $controllerClass($this->request, $this->response);

        // Verificar que el método existe
        if (!method_exists($controller, $action)) {
            $this->response->internalError("Acción no encontrada: {$controllerClass}::{$action}");
            return;
        }

        // Ejecutar acción
        $controller->$action();
    }
}
