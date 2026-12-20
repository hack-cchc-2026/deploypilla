<?php
/**
 * SGR - Database Wrapper (SQL Server 2022)
 * 
 * Clase PDO pura con:
 * - Patrón Singleton para conexión única
 * - Soporte transaccional completo con savepoints
 * - Inyección de SESSION_CONTEXT para RLS en SQL Server
 * - Prepared statements obligatorios (Zero Trust)
 */

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;
    private array $config;
    private int $transactionDepth = 0;

    /**
     * Constructor privado - Singleton
     */
    private function __construct()
    {
        $this->config = require BASE_PATH . '/config/database.php';
        $this->connect();
    }

    /**
     * Obtener instancia única
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Establecer conexión PDO con SQL Server
     */
    private function connect(): void
    {
        $dsn = sprintf(
            'sqlsrv:Server=%s,%s;Database=%s;TrustServerCertificate=yes',
            $this->config['host'],
            $this->config['port'],
            $this->config['name']
        );

        try {
            $this->pdo = new PDO($dsn, $this->config['user'], $this->config['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

        } catch (PDOException $e) {
            Logger::exception($e, ['origen' => __METHOD__, 'host' => $this->config['host'] ?? null]);
            $appConfig = require BASE_PATH . '/config/app.php';
            if ($appConfig['app']['debug']) {
                throw $e;
            }
            throw new PDOException('Error de conexión a la base de datos.');
        }
    }

    /**
     * Inyectar contexto de usuario para Row-Level Security
     * Usa sp_set_session_context de SQL Server.
     * Persiste en la conexión actual sin necesidad de transacción.
     * 
     * @param string $userId UUID del usuario autenticado
     * @param string $userRole Rol principal del usuario
     */
    public function setRLSContext(string $userId, string $userRole = ''): void
    {
        $this->pdo->prepare("EXEC sp_set_session_context @key = N'user_id', @value = ?")->execute([$userId]);

        if (!empty($userRole)) {
            $this->pdo->prepare("EXEC sp_set_session_context @key = N'user_role', @value = ?")->execute([$userRole]);
        }
    }

    /**
     * Limpiar contexto RLS al final de la operación
     */
    public function clearRLSContext(): void
    {
        $this->pdo->exec("EXEC sp_set_session_context @key = N'user_id', @value = NULL");
        $this->pdo->exec("EXEC sp_set_session_context @key = N'user_role', @value = NULL");
    }

    // ========================================================
    // TRANSACCIONES (con soporte para nested/savepoints)
    // ========================================================

    /**
     * Iniciar transacción o savepoint si ya hay una activa
     */
    public function beginTransaction(): bool
    {
        if ($this->transactionDepth === 0) {
            $result = $this->pdo->beginTransaction();
        } else {
            $this->pdo->exec("SAVE TRANSACTION sp_{$this->transactionDepth}");
            $result = true;
        }
        $this->transactionDepth++;
        return $result;
    }

    /**
     * Confirmar transacción o liberar savepoint
     */
    public function commit(): bool
    {
        $this->transactionDepth--;

        if ($this->transactionDepth === 0) {
            return $this->pdo->commit();
        }

        // SQL Server no tiene RELEASE SAVEPOINT, simplemente no hacemos nada
        return true;
    }

    /**
     * Revertir transacción o rollback a savepoint
     */
    public function rollback(): bool
    {
        $this->transactionDepth--;

        if ($this->transactionDepth === 0) {
            return $this->pdo->rollBack();
        }

        $this->pdo->exec("ROLLBACK TRANSACTION sp_{$this->transactionDepth}");
        return true;
    }

    /**
     * Ejecutar callback dentro de una transacción
     * 
     * @param callable $callback Función a ejecutar dentro de la transacción
     * @param string|null $userId ID del usuario para RLS (opcional)
     * @param string|null $userRole Rol del usuario para RLS (opcional)
     * @return mixed Resultado del callback
     */
    public function transaction(callable $callback, ?string $userId = null, ?string $userRole = null): mixed
    {
        $this->beginTransaction();

        try {
            if ($userId !== null) {
                $this->setRLSContext($userId, $userRole ?? '');
            }

            $result = $callback($this);
            $this->commit();
            return $result;

        } catch (\Throwable $e) {
            \App\Core\Logger::exception($e, ['origen' => __METHOD__]);
            $this->rollback();
            throw $e;
        }
    }

    // ========================================================
    // CONSULTAS
    // ========================================================

    /**
     * Preparar y ejecutar una consulta con parámetros
     * 
     * @param string $sql Consulta SQL con placeholders
     * @param array $params Parámetros para bind
     * @return PDOStatement
     */
    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Obtener un solo registro
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->query($sql, $params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Obtener todos los registros
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll();
    }

    /**
     * Obtener un valor escalar
     */
    public function fetchColumn(string $sql, array $params = [], int $column = 0): mixed
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchColumn($column);
    }

    /**
     * Ejecutar INSERT y retornar el ID generado (UNIQUEIDENTIFIER)
     * Usa OUTPUT INSERTED.[PK] para capturar el UUID generado por NEWID()
     * 
     * Convención PK: Id + NombreTabla en singular (PascalCase)
     * Ejemplo: sis.Usuarios → IdUsuario, sis.Roles → IdRol
     */
    public function insert(string $table, array $data): string
    {
        $columns = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_map(fn($k) => ":$k", array_keys($data)));

        $pkColumn = $this->resolvePrimaryKey($table);
        $sql = "INSERT INTO {$table} ({$columns}) OUTPUT INSERTED.{$pkColumn} VALUES ({$placeholders})";
        $stmt = $this->query($sql, $data);

        return $stmt->fetchColumn();
    }

    /**
     * Resolver el nombre de la columna PK basado en la convención:
     * Id + NombreTabla en singular
     * 
     * Mapeo de tablas del sistema:
     * sis.Usuarios → IdUsuario
     * sis.UsuariosPerfiles → IdUsuarioPerfil
     * sis.Roles → IdRol
     * sis.UsuariosRoles → IdUsuarioRol
     * sis.ModulosRutas → IdModuloRuta
     * sis.PermisosAcciones → IdPermisoAccion
     * sis.RolesPermisos → IdRolPermiso
     */
    private function resolvePrimaryKey(string $table): string
    {
        // Mapa explícito de PKs por tabla
        $pkMap = [
            'sis.Usuarios'          => 'IdUsuario',
            'sis.ConfiguracionesAgente' => 'IdConfiguracionAgente',
            'sis.UsuariosPerfiles'  => 'IdUsuarioPerfil',
            'sis.Roles'             => 'IdRol',
            'sis.UsuariosRoles'     => 'IdUsuarioRol',
            'sis.ModulosRutas'      => 'IdModuloRuta',
            'sis.PermisosAcciones'  => 'IdPermisoAccion',
            'sis.RolesPermisos'     => 'IdRolPermiso',
            'sis.BloquesModulos'    => 'IdBloque',
            'sis.Auditoria'                 => 'IdAuditoria',
            // Módulo mensajeria (schema prc)
            'prc.Contactos'                 => 'IdContacto',
            'prc.Conversaciones'            => 'IdConversacion',
            'prc.Mensajes'                  => 'IdMensaje',
            'prc.EstadoSincronizacion'      => 'IdEstadoSincronizacion',
            // Módulo pedidos (schema prc)
            'prc.Obras'                     => 'IdObra',
            'prc.OrdenesCompra'             => 'IdOrdenCompra',
            'prc.OrdenesCompraDetalle'      => 'IdOrdenCompraDetalle',
            'prc.PedidosEventos'            => 'IdPedidoEvento',
            'prc.PedidosTransiciones'       => 'IdPedidoTransicion',
            'prc.PedidosAlertas'            => 'IdPedidoAlerta',
            'prc.PedidosEnlaces'            => 'IdPedidoEnlace',
            'prc.ChatsAgente'               => 'IdChatAgente',
            'prc.TurnosAgente'              => 'IdTurnoAgente',
            'prc.OrquestadorEnlaces'        => 'IdOrquestadorEnlace',
            'prc.ObrasVentanas'             => 'IdObraVentana',
            'prc.ConsultasSeguimiento'     => 'IdConsulta',
            'prc.IngresosCorreo'           => 'IdIngresoCorreo',
            'prc.AdjuntosCorreo'           => 'IdAdjuntoCorreo',
        ];

        return $pkMap[$table] ?? 'id';
    }

    /**
     * Ejecutar UPDATE con condición WHERE
     * 
     * @return int Número de filas afectadas
     */
    public function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $setParts = array_map(fn($k) => "{$k} = :set_{$k}", array_keys($data));
        $setClause = implode(', ', $setParts);

        $sql = "UPDATE {$table} SET {$setClause} WHERE {$where}";

        $params = [];
        foreach ($data as $key => $value) {
            $params[":set_{$key}"] = $value;
        }
        foreach ($whereParams as $key => $value) {
            $params[$key] = $value;
        }

        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }

    /**
     * Ejecutar DELETE con condición WHERE
     * 
     * @return int Número de filas afectadas
     */
    public function delete(string $table, string $where, array $params = []): int
    {
        $sql = "DELETE FROM {$table} WHERE {$where}";
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }

    /**
     * Verificar si existe un registro
     */
    public function exists(string $table, string $where, array $params = []): bool
    {
        $sql = "SELECT CASE WHEN EXISTS(SELECT 1 FROM {$table} WHERE {$where}) THEN 1 ELSE 0 END";
        return (bool) $this->fetchColumn($sql, $params);
    }

    /**
     * Obtener la instancia PDO directa (para casos especiales)
     */
    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Prevenir clonación del singleton
     */
    private function __clone() {}

    /**
     * Prevenir deserialización del singleton
     */
    public function __wakeup()
    {
        throw new \RuntimeException('No se permite deserializar la conexión a BD.');
    }
}
