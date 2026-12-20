<?php
/**
 * SGR - Modelo de Autenticación (SQL Server 2022)
 * 
 * Maneja:
 * - Login/Logout
 * - Generación del árbol de menú dinámico vía CTE recursiva + FOR JSON PATH
 * - Obtención de perfil de usuario
 * - Control de intentos fallidos (brute-force protection)
 * 
 * Schema: sis.*
 * Nomenclatura: PascalCase, PKs Id+Entidad
 */

namespace App\Models;

use App\Core\Database;

class AuthModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ========================================================
    // AUTENTICACIÓN
    // ========================================================

    /**
     * Autenticar usuario por email y contraseña
     */
    public function authenticate(string $email, string $password, string $ip = ''): ?array
    {
        if ($this->isLockedOut($email, $ip)) {
            return null;
        }

        $user = $this->db->fetchOne(
            "SELECT u.IdUsuario, u.Email, u.PasswordHash, u.Activo, u.RequiereCambioPassword,
                    up.Nombres, up.Apellidos, up.AvatarUrl
             FROM sis.Usuarios u
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = u.IdUsuario
             WHERE u.Email = :email",
            [':email' => strtolower(trim($email))]
        );

        if (!$user) {
            // Ejecutar un password_verify() contra un hash señuelo (mismo
            // costo bcrypt) para que el tiempo de respuesta no delate si el
            // email existe o no en el sistema (mitigación de timing oracle).
            password_verify($password, '$2y$12$Ishi9Bkz9BPdeRDPAvPO9ejAkMfG8UoAxQvmnOp91E/3.0B8BHOje');
            $this->registerFailedAttempt($email, $ip);
            return null;
        }

        // Verificar la contraseña ANTES de mirar Activo: así "cuenta
        // deshabilitada" y "contraseña incorrecta" tardan lo mismo y no se
        // puede distinguir una de otra por tiempo de respuesta.
        if (!password_verify($password, $user['PasswordHash'])) {
            $this->registerFailedAttempt($email, $ip);
            return null;
        }

        if (!$user['Activo']) {
            return null;
        }

        // Login exitoso: limpiar el historial de intentos fallidos de ESTE
        // email (no toca los de otros emails desde la misma IP, que siguen
        // vigentes para la detección de credential stuffing por IP).
        $this->clearFailedAttempts($email);

        $role = $this->getUserPrimaryRole($user['IdUsuario']);

        return [
            'id'                  => $user['IdUsuario'],
            'email'               => $user['Email'],
            'nombres'             => $user['Nombres'] ?? '',
            'apellidos'           => $user['Apellidos'] ?? '',
            'rol'                 => $role['Nombre'] ?? 'sin_rol',
            'rol_id'              => $role['IdRol'] ?? null,
            'avatarUrl'           => $user['AvatarUrl'] ?? null,
            'debeCambiarPassword' => (bool) $user['RequiereCambioPassword'],
        ];
    }

    /**
     * Obtener el rol principal del usuario
     */
    public function getUserPrimaryRole(string $userId): ?array
    {
        return $this->db->fetchOne(
            "SELECT TOP 1 r.IdRol, r.Nombre, r.Descripcion
             FROM sis.Roles r
             JOIN sis.UsuariosRoles ur ON ur.IdRol = r.IdRol
             WHERE ur.IdUsuario = :usuario_id
               AND r.Activo = 1
               AND ur.Activo = 1
             ORDER BY r.Nombre",
            [':usuario_id' => $userId]
        );
    }

    /**
     * Obtener todos los roles asignados al usuario
     */
    public function getUserRoles(string $userId): array
    {
        return $this->db->fetchAll(
            "SELECT r.IdRol, r.Nombre, r.Descripcion
             FROM sis.Roles r
             JOIN sis.UsuariosRoles ur ON ur.IdRol = r.IdRol
             WHERE ur.IdUsuario = :usuario_id
               AND r.Activo = 1
               AND ur.Activo = 1
             ORDER BY r.Nombre",
            [':usuario_id' => $userId]
        );
    }

    // ========================================================
    // MENÚ DINÁMICO (CTE Recursiva + FOR JSON PATH)
    // ========================================================

    /**
     * Obtener el árbol completo de módulos/submódulos permitidos
     * para el usuario autenticado, en formato JSON.
     */
    public function getMenuTree(string $userId): array
    {
        $sql = "
            ;WITH 
            ModulosPermitidos AS (
                SELECT DISTINCT mr.IdModuloRuta
                FROM sis.ModulosRutas mr
                JOIN sis.PermisosAcciones pa ON pa.IdModuloRuta = mr.IdModuloRuta
                JOIN sis.RolesPermisos rp ON rp.IdPermisoAccion = pa.IdPermisoAccion
                JOIN sis.UsuariosRoles ur ON ur.IdRol = rp.IdRol
                JOIN sis.Roles r ON r.IdRol = ur.IdRol
                WHERE ur.IdUsuario = :usuario_id
                  AND pa.MetodoHttp = 'GET'
                  AND mr.Habilitado = 1
                  AND mr.Activo = 1
                  AND r.Activo = 1
                  AND rp.Activo = 1
                  AND ur.Activo = 1
            ),
            ModulosConPadres AS (
                SELECT mr.IdModuloRuta, mr.Nombre, mr.Ruta, mr.Endpoint, mr.Icono,
                       mr.Orden, mr.IdPadre, mr.IdBloque
                FROM sis.ModulosRutas mr
                WHERE mr.IdModuloRuta IN (SELECT IdModuloRuta FROM ModulosPermitidos)
                  AND mr.Habilitado = 1
                  AND mr.Activo = 1

                UNION ALL

                SELECT padre.IdModuloRuta, padre.Nombre, padre.Ruta, padre.Endpoint, padre.Icono,
                       padre.Orden, padre.IdPadre, padre.IdBloque
                FROM sis.ModulosRutas padre
                INNER JOIN ModulosConPadres hijo ON hijo.IdPadre = padre.IdModuloRuta
                WHERE padre.Habilitado = 1
                  AND padre.Activo = 1
            )
            SELECT DISTINCT
                raiz.IdModuloRuta AS id,
                raiz.Nombre AS nombre,
                raiz.Ruta AS ruta,
                raiz.Endpoint AS endpoint,
                raiz.Icono AS icono,
                raiz.Orden AS orden,
                b.IdBloque AS bloque_id,
                b.Nombre AS bloque_nombre,
                ISNULL(b.Orden, 999999) AS orden_bloque_sort,
                ISNULL(b.Nombre, N'') AS nombre_bloque_sort,
                (
                    SELECT DISTINCT
                        hijo.IdModuloRuta AS id,
                        hijo.Nombre AS nombre,
                        hijo.Ruta AS ruta,
                        hijo.Endpoint AS endpoint,
                        hijo.Icono AS icono,
                        hijo.Orden AS orden
                    FROM ModulosConPadres hijo
                    WHERE hijo.IdPadre = raiz.IdModuloRuta
                    ORDER BY hijo.Orden
                    FOR JSON PATH
                ) AS hijos
            FROM ModulosConPadres raiz
            LEFT JOIN sis.BloquesModulos b ON b.IdBloque = raiz.IdBloque AND b.Activo = 1
            WHERE raiz.IdPadre IS NULL
            ORDER BY orden_bloque_sort, nombre_bloque_sort, orden
        ";

        $rows = $this->db->fetchAll($sql, [':usuario_id' => $userId]);

        $menu = [];
        foreach ($rows as $row) {
            $item = [
                'id'            => $row['id'],
                'nombre'        => $row['nombre'],
                'ruta'          => $row['ruta'],
                'endpoint'      => $row['endpoint'],
                'icono'         => $row['icono'],
                'orden'         => $row['orden'],
                'bloque_id'     => $row['bloque_id'] ?? null,
                'bloque_nombre' => $row['bloque_nombre'] ?? null,
                'hijos'         => [],
            ];

            if (!empty($row['hijos'])) {
                $item['hijos'] = json_decode($row['hijos'], true) ?? [];
            }

            $menu[] = $item;
        }

        return $menu;
    }

    // ========================================================
    // PERFIL DE USUARIO
    // ========================================================

    /**
     * Obtener perfil completo del usuario autenticado
     */
    public function getUserProfile(string $userId): ?array
    {
        $profile = $this->db->fetchOne(
            "SELECT 
                u.IdUsuario AS id,
                u.Email AS email,
                u.Activo AS activo,
                u.FechaCreacion AS creado_en,
                u.TelegramChatId AS telegram_chat_id,
                up.Nombres AS nombres,
                up.Apellidos AS apellidos,
                up.Telefono AS telefono,
                up.AvatarUrl AS avatar_url,
                up.Metadata AS metadata
             FROM sis.Usuarios u
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = u.IdUsuario
             WHERE u.IdUsuario = :id",
            [':id' => $userId]
        );

        if (!$profile) {
            return null;
        }

        $profile['roles'] = $this->getUserRoles($userId);

        if (is_string($profile['metadata'])) {
            $profile['metadata'] = json_decode($profile['metadata'], true) ?? [];
        }

        return $profile;
    }

    /**
     * Actualizar la foto de perfil (avatar) del usuario autenticado.
     * Requiere que exista una fila en sis.UsuariosPerfiles para el usuario
     * (se crea siempre al dar de alta el usuario, ver UsuariosModel::store).
     */
    public function updateAvatar(string $userId, string $avatarUrl): bool
    {
        $stmt = $this->db->query(
            "UPDATE sis.UsuariosPerfiles SET AvatarUrl = :url WHERE IdUsuario = :id",
            [':url' => $avatarUrl, ':id' => $userId]
        );
        return $stmt->rowCount() > 0;
    }

    /**
     * Actualizar el teléfono del propio perfil del usuario autenticado.
     * Mismo patrón que updateAvatar(): solo esa columna, requiere que ya
     * exista la fila en sis.UsuariosPerfiles (se crea al dar de alta el usuario).
     */
    public function updateTelefono(string $userId, ?string $telefono): bool
    {
        $stmt = $this->db->query(
            "UPDATE sis.UsuariosPerfiles SET Telefono = :tel WHERE IdUsuario = :id",
            [':tel' => $telefono, ':id' => $userId]
        );
        return $stmt->rowCount() > 0;
    }

    // ========================================================
    // PROTECCIÓN BRUTE-FORCE (persistente en BD, sis.LoginIntentosFallidos)
    //
    // Antes se guardaba en la sesión PHP (Session::set/get), keyed por
    // md5(email). Como la sesión es propia de cada cliente, un atacante
    // que no reutiliza la cookie de sesión entre requests (trivial en
    // cualquier script) nunca acumulaba intentos y el bloqueo nunca se
    // activaba — verificado empíricamente por diferencia de tiempo de
    // respuesta (2026-08-31). Se corrigió primero con un contador en BD
    // por email (migración 008); esta versión (migración 009) usa un log
    // de eventos con ventana deslizante que además bloquea por IP, para
    // cubrir un ataque de credential stuffing (una contraseña común
    // contra muchos emails distintos desde la misma IP), que el bloqueo
    // solo-por-email no detecta.
    // ========================================================

    private function isLockedOut(string $email, string $ip = ''): bool
    {
        $email = strtolower(trim($email));
        $config = require BASE_PATH . '/config/app.php';
        $maxAttemptsEmail = $config['security']['max_attempts'];
        $maxAttemptsIp    = $config['security']['max_attempts_ip'];
        $lockoutTime      = $config['security']['lockout_time'];

        // DATEDIFF hacia adelante (sin negar el parámetro): pdo_sqlsrv liga
        // los parámetros como nvarchar por defecto, y "-:seg" (unario) falla
        // con "Operand data type nvarchar is invalid for minus operator."
        $countEmail = (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM sis.LoginIntentosFallidos
             WHERE Email = :email AND DATEDIFF(SECOND, FechaIntento, SYSDATETIMEOFFSET()) < :seg",
            [':email' => $email, ':seg' => $lockoutTime]
        );
        if ($countEmail >= $maxAttemptsEmail) {
            return true;
        }

        if ($ip !== '' && $ip !== '0.0.0.0') {
            $countIp = (int) $this->db->fetchColumn(
                "SELECT COUNT(*) FROM sis.LoginIntentosFallidos
                 WHERE IpCliente = :ip AND DATEDIFF(SECOND, FechaIntento, SYSDATETIMEOFFSET()) < :seg",
                [':ip' => $ip, ':seg' => $lockoutTime]
            );
            if ($countIp >= $maxAttemptsIp) {
                return true;
            }
        }

        return false;
    }

    private function registerFailedAttempt(string $email, string $ip = ''): void
    {
        $this->db->query(
            "INSERT INTO sis.LoginIntentosFallidos (Email, IpCliente) VALUES (:email, :ip)",
            [':email' => strtolower(trim($email)), ':ip' => $ip ?: 'desconocida']
        );
    }

    private function clearFailedAttempts(string $email): void
    {
        // Ventana deslizante: los intentos viejos se "olvidan" solos por
        // fecha. Al loguear con éxito igual se borra el historial de ESTE
        // email para darle una cuenta limpia (no afecta el conteo por IP
        // de otros emails, que sigue vigente por su propia fecha).
        $this->db->query(
            "DELETE FROM sis.LoginIntentosFallidos WHERE Email = :email",
            [':email' => strtolower(trim($email))]
        );
    }

    // ========================================================
    // CAMBIO DE CONTRASEÑA
    // ========================================================

    public function changePassword(string $userId, string $currentPassword, string $newPassword): bool
    {
        $user = $this->db->fetchOne(
            "SELECT PasswordHash FROM sis.Usuarios WHERE IdUsuario = :id",
            [':id' => $userId]
        );

        if (!$user) {
            return false;
        }

        if (!password_verify($currentPassword, $user['PasswordHash'])) {
            return false;
        }

        $config = require BASE_PATH . '/config/app.php';
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, [
            'cost' => $config['security']['bcrypt_cost'],
        ]);

        $this->db->update(
            'sis.Usuarios',
            ['PasswordHash' => $newHash, 'RequiereCambioPassword' => 0],
            'IdUsuario = :id',
            [':id' => $userId]
        );

        return true;
    }
}
