<?php
/**
 * SGR - Controlador de Autenticación
 * 
 * Endpoints:
 * - POST /api/auth/login   → Iniciar sesión
 * - POST /api/auth/logout  → Cerrar sesión
 * - GET  /api/auth/menu    → Obtener árbol de menú del usuario
 * - GET  /api/auth/perfil  → Obtener perfil del usuario
 */

namespace App\Controllers;

use App\Models\AuthModel;
use App\Core\Session;
use App\Core\Audit;
use App\Middleware\AuthMiddleware;

class AuthController extends BaseController
{
    private AuthModel $authModel;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->authModel = new AuthModel();
    }

    /**
     * POST /api/auth/login
     * Autenticar usuario y establecer sesión
     */
    public function login(): void
    {
        $data = $this->validateRequired(['email', 'password']);
        if ($data === null) return;

        $email    = strtolower(trim($data['email']));
        $password = $data['password'];

        // Validar formato email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->response->error('Formato de email inválido.', 422);
            return;
        }

        // Intentar autenticación (pasa la IP real para el rate limiting
        // por IP, ver Request::getClientIp())
        $user = $this->authModel->authenticate($email, $password, $this->request->getClientIp());

        if ($user === null) {
            $this->response->error('Credenciales inválidas o cuenta bloqueada.', 401);
            return;
        }

        // Establecer sesión
        Session::setAuth($user['id'], $user['rol'], $user['email']);

        // Generar token para API calls
        $token = AuthMiddleware::generateToken($user['id']);

        Audit::log('LOGIN', 'Usuario', $user['id'], null, $user['email'], $user['id']);

        $this->response->success([
            'user' => [
                'id'        => $user['id'],
                'email'     => $user['email'],
                'nombres'   => $user['nombres'],
                'apellidos' => $user['apellidos'],
                'rol'       => $user['rol'],
                'avatarUrl' => $user['avatarUrl'] ?? null,
                // El front fuerza el cambio de clave cuando es true (cuentas nuevas o restablecidas por un admin)
                'debeCambiarPassword' => (bool) ($user['debeCambiarPassword'] ?? false),
            ],
            'token' => $token,
        ], 'Sesión iniciada correctamente.');
    }

    /**
     * POST /api/auth/logout
     * Destruir sesión activa
     */
    public function logout(): void
    {
        $userId = $this->getUserId();

        Session::destroy();

        if ($userId) {
            Audit::log('LOGOUT', 'Usuario', $userId, null, null, $userId);
        }

        $this->response->success(null, 'Sesión cerrada correctamente.');
    }

    /**
     * POST /api/auth/cambiar-password
     * Cambiar la propia contraseña (requiere la actual). Se usa tanto
     * para un cambio voluntario como para el cambio obligatorio tras un
     * restablecimiento asistido por admin (ver UsuariosController::resetPassword).
     */
    public function cambiarPassword(): void
    {
        $data = $this->validateRequired(['password_actual', 'password_nueva']);
        if ($data === null) return;

        $userId = $this->getUserId();
        if (!$userId) {
            $this->response->unauthorized();
            return;
        }

        if (strlen($data['password_nueva']) < 6) {
            $this->response->error('La nueva contraseña debe tener al menos 6 caracteres.', 422);
            return;
        }

        $ok = $this->authModel->changePassword($userId, $data['password_actual'], $data['password_nueva']);

        if (!$ok) {
            $this->response->error('La contraseña actual no es correcta.', 401);
            return;
        }

        Audit::log('USUARIO_PASSWORD_CAMBIADA', 'Usuario', $userId);

        $this->response->success(null, 'Contraseña actualizada correctamente.');
    }

    /**
     * GET /api/auth/menu
     * Obtener árbol de menú dinámico del usuario autenticado
     * Respuesta generada desde SQL Server con CTE + FOR JSON PATH
     */
    public function menu(): void
    {
        $userId = $this->getUserId();

        if (!$userId) {
            $this->response->unauthorized();
            return;
        }

        // Obtener menú usando CTE recursiva
        $menu = $this->authModel->getMenuTree($userId);

        // Obtener permisos del usuario para control de UI
        $permisos = \App\Middleware\RBACMiddleware::getUserPermissions($userId);

        $this->response->success([
            'menu'     => $menu,
            'permisos' => $permisos,
        ]);
    }

    /**
     * GET /api/auth/perfil
     * Obtener perfil completo del usuario autenticado
     */
    public function perfil(): void
    {
        $userId = $this->getUserId();

        if (!$userId) {
            $this->response->unauthorized();
            return;
        }

        $profile = $this->authModel->getUserProfile($userId);

        if ($profile === null) {
            $this->response->notFound('Perfil no encontrado.');
            return;
        }

        $this->response->success([
            'perfil' => $profile,
        ]);
    }

    /**
     * PUT /api/auth/perfil
     * Actualizar datos editables del propio perfil (por ahora, solo
     * teléfono). Siempre sobre el usuario autenticado — nunca acepta un
     * id de otro usuario en el body, a diferencia del CRUD de admin en
     * UsuariosController.
     */
    public function actualizarPerfil(): void
    {
        $userId = $this->getUserId();

        if (!$userId) {
            $this->response->unauthorized();
            return;
        }

        $body = $this->request->getBody();
        $telefono = array_key_exists('telefono', $body) ? trim((string) $body['telefono']) : null;

        if ($telefono !== null && $telefono !== '') {
            $telefono = $this->sanitize($telefono);
            if (strlen($telefono) > 20) {
                $this->response->error('El teléfono no puede superar los 20 caracteres.', 422);
                return;
            }
        } else {
            $telefono = null;
        }

        try {
            $this->authModel->updateTelefono($userId, $telefono);
            $perfil = $this->authModel->getUserProfile($userId);

            Audit::log('PERFIL_ACTUALIZADO', 'Usuario', $userId, ['campos' => ['telefono']]);

            $this->response->success(['perfil' => $perfil], 'Perfil actualizado correctamente.');
        } catch (\Throwable $e) {
            \App\Core\Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al actualizar el perfil.');
        }
    }

    /**
     * POST /api/auth/avatar
     * Subir/actualizar la foto de perfil del usuario autenticado.
     * Recibe multipart/form-data con el campo "avatar" (imagen).
     */
    public function subirAvatar(): void
    {
        $userId = $this->getUserId();
        if (!$userId) {
            $this->response->unauthorized();
            return;
        }

        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            $errorMsg = 'No se recibió una imagen válida.';
            if (isset($_FILES['avatar'])) {
                $errorMsg = match ($_FILES['avatar']['error']) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'La imagen excede el tamaño máximo permitido (2MB).',
                    UPLOAD_ERR_PARTIAL    => 'La imagen se subió parcialmente. Intente de nuevo.',
                    UPLOAD_ERR_NO_FILE    => 'No se seleccionó ninguna imagen.',
                    UPLOAD_ERR_NO_TMP_DIR => 'Error del servidor: directorio temporal no disponible.',
                    UPLOAD_ERR_CANT_WRITE => 'Error del servidor: no se pudo escribir el archivo.',
                    default               => 'Error desconocido al subir la imagen (código: ' . $_FILES['avatar']['error'] . ').',
                };
            }
            $this->response->error($errorMsg, 422);
            return;
        }

        $file = $_FILES['avatar'];

        // Límite de tamaño (2MB)
        $maxBytes = 2 * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            $this->response->error('La imagen no debe superar los 2MB.', 422);
            return;
        }

        // Validar que sea realmente una imagen (por contenido, no solo extensión)
        // y determinar su formato real.
        $info = @getimagesize($file['tmp_name']);
        if ($info === false) {
            $this->response->error('El archivo no es una imagen válida.', 422);
            return;
        }
        $extensionesPermitidas = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_GIF  => 'gif',
            IMAGETYPE_WEBP => 'webp',
        ];
        $tipo = $info[2];
        if (!isset($extensionesPermitidas[$tipo])) {
            $this->response->error('Formato no permitido. Use JPG, PNG, GIF o WEBP.', 422);
            return;
        }
        $extension = $extensionesPermitidas[$tipo];

        // Carpeta de destino (pública, servida directo por Apache)
        $dir = BASE_PATH . '/public/assets/uploads/avatars';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            $this->response->internalError('No se pudo preparar el directorio de subida.');
            return;
        }

        $nombreArchivo = $userId . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $destino = $dir . '/' . $nombreArchivo;

        if (!move_uploaded_file($file['tmp_name'], $destino)) {
            $this->response->internalError('No se pudo guardar la imagen en el servidor.');
            return;
        }

        // Limpieza: borrar el avatar anterior del usuario si existía uno propio
        $perfilActual = $this->authModel->getUserProfile($userId);
        $anterior = $perfilActual['avatar_url'] ?? null;
        if ($anterior && str_starts_with($anterior, '/assets/uploads/avatars/')) {
            $rutaAnterior = BASE_PATH . '/public' . $anterior;
            if (is_file($rutaAnterior)) {
                @unlink($rutaAnterior);
            }
        }

        $avatarUrl = '/assets/uploads/avatars/' . $nombreArchivo;
        $this->authModel->updateAvatar($userId, $avatarUrl);

        $this->response->success(['avatarUrl' => $avatarUrl], 'Foto de perfil actualizada.');
    }

    /**
     * POST /api/auth/telegram
     * Genera el código de vínculo de Telegram del propio usuario (un solo
     * uso, válido 10 minutos). El usuario lo envía como /start <codigo>
     * al bot de ObraSync y su TelegramChatId queda enlazado.
     */
    public function telegramCodigo(): void
    {
        $userId = $this->getUserId();
        if (!$userId) {
            $this->response->unauthorized();
            return;
        }
        $codigo = strtoupper(bin2hex(random_bytes(5)));
        $expira = (new \DateTimeImmutable('now'))->modify('+10 minutes');
        (new \App\Models\MensajeriaModel())->generarCodigoTelegramUsuario(
            (string) $userId, $codigo, $expira->format('c')
        );
        Audit::log('TELEGRAM_CODIGO_GENERADO', 'Usuario', (string) $userId, null, null, (string) $userId);
        $this->response->success([
            'codigo'   => $codigo,
            'expiraEn' => $expira->format('c'),
            'instrucciones' => "Abre Telegram, busca el bot de ObraSync y envía: /start {$codigo} (vale 10 minutos).",
        ], 'Código de vínculo generado.');
    }
}
