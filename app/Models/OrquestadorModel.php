<?php
/**
 * ObraSync - Modelo del módulo Orquestador (schema prc)
 *
 * Enlaces temporales por persona (solo se guarda el hash del token) y el estado de su conversación
 * (borrador de lo que se está armando). Prepared statements siempre.
 */

namespace App\Models;

use App\Core\Database;

class OrquestadorModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function crearEnlace(string $idUsuario, ?string $etiqueta, string $tokenHash, string $expiraEn, ?string $idEmisor, ?string $tokenCifrado = null, ?string $numeroOC = null, ?int $idOrden = null): int
    {
        return (int) $this->db->insert('prc.OrquestadorEnlaces', [
            'IdUsuario'       => $idUsuario,
            'Etiqueta'        => $etiqueta,
            'TokenHash'       => $tokenHash,
            'TokenCifrado'    => $tokenCifrado,
            'NumeroOC'        => $numeroOC,
            'IdOrdenCompra'   => $idOrden,
            'ExpiraEn'        => $expiraEn,
            'IdUsuarioEmisor' => $idEmisor,
            'UsuarioCreacion' => $idEmisor ?? 'sistema',
        ]);
    }

    /** Enlace vigente (no vencido ni revocado) de un usuario activo, con el estado de la conversación. */
    public function enlacePorHash(string $tokenHash): ?array
    {
        return $this->db->fetchOne(
            'SELECT e.IdOrquestadorEnlace, CONVERT(varchar(36), e.IdUsuario) AS IdUsuario, e.ExpiraEn, e.EstadoJson, e.NumeroOC, e.IdOrdenCompra
             FROM prc.OrquestadorEnlaces e
             JOIN sis.Usuarios u ON u.IdUsuario = e.IdUsuario AND u.Activo = 1
             WHERE e.TokenHash = :h AND e.Activo = 1 AND e.RevocadoEn IS NULL AND e.ExpiraEn > SYSDATETIMEOFFSET()',
            [':h' => $tokenHash]
        );
    }

    public function guardarEstado(int $idEnlace, array $estado): void
    {
        $this->db->query(
            'UPDATE prc.OrquestadorEnlaces SET EstadoJson = :j, Usos = Usos + 1, UltimoUsoEn = SYSDATETIMEOFFSET()
             WHERE IdOrquestadorEnlace = :id',
            [':j' => json_encode($estado, JSON_UNESCAPED_UNICODE), ':id' => $idEnlace]
        );
    }

    /** Cuenta un uso en la ventana de 60 s y devuelve cuántos van (límite de tasa por enlace). */
    public function contarUso(int $idEnlace): int
    {
        $this->db->query(
            "UPDATE prc.OrquestadorEnlaces SET
                ChatEnVentana = CASE WHEN ChatVentanaInicio IS NULL OR ChatVentanaInicio < DATEADD(SECOND, -60, SYSDATETIMEOFFSET())
                                     THEN 1 ELSE ChatEnVentana + 1 END,
                ChatVentanaInicio = CASE WHEN ChatVentanaInicio IS NULL OR ChatVentanaInicio < DATEADD(SECOND, -60, SYSDATETIMEOFFSET())
                                         THEN SYSDATETIMEOFFSET() ELSE ChatVentanaInicio END
             WHERE IdOrquestadorEnlace = :id",
            [':id' => $idEnlace]
        );
        return (int) $this->db->fetchColumn('SELECT ChatEnVentana FROM prc.OrquestadorEnlaces WHERE IdOrquestadorEnlace = :id', [':id' => $idEnlace]);
    }

    /**
     * Enlaces para la pantalla de gestión. $soloDe: usuario (null = todos, solo administrador).
     * @return array<int, array<string, mixed>>
     */
    public function listar(?string $soloDe): array
    {
        $filtro = $soloDe !== null ? 'AND (e.IdUsuario = :u OR e.IdUsuarioEmisor = :u2)' : '';
        $params = $soloDe !== null ? [':u' => $soloDe, ':u2' => $soloDe] : [];
        return $this->db->fetchAll(
            "SELECT TOP (100) e.IdOrquestadorEnlace, e.Etiqueta, e.ExpiraEn, e.RevocadoEn, e.UltimoUsoEn, e.Usos, e.FechaCreacion,
                    CASE WHEN e.EstadoJson IS NULL THEN 0 ELSE 1 END AS TieneBorrador,
                    CASE WHEN e.TokenCifrado IS NULL THEN 0 ELSE 1 END AS PuedeAbrir,
                    e.NumeroOC, e.IdOrdenCompra, oc.EstadoActual AS EstadoOrden,
                    COALESCE(NULLIF(LTRIM(RTRIM(CONCAT(up.Nombres, N' ', up.Apellidos))), N''), u.Email) AS Usuario,
                    CASE WHEN e.RevocadoEn IS NOT NULL THEN 'REVOCADO'
                         WHEN e.ExpiraEn <= SYSDATETIMEOFFSET() THEN 'VENCIDO' ELSE 'VIGENTE' END AS Estado
             FROM prc.OrquestadorEnlaces e
             JOIN sis.Usuarios u ON u.IdUsuario = e.IdUsuario
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = e.IdUsuario
             LEFT JOIN prc.OrdenesCompra oc ON oc.IdOrdenCompra = e.IdOrdenCompra
             WHERE e.Activo = 1 {$filtro}
             ORDER BY e.IdOrquestadorEnlace DESC",
            $params
        );
    }

    public function enlace(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdOrquestadorEnlace, CONVERT(varchar(36), IdUsuario) AS IdUsuario, CONVERT(varchar(36), IdUsuarioEmisor) AS IdUsuarioEmisor, RevocadoEn, ExpiraEn, TokenCifrado,
                    CASE WHEN RevocadoEn IS NULL AND ExpiraEn > SYSDATETIMEOFFSET() THEN 1 ELSE 0 END AS Vigente
             FROM prc.OrquestadorEnlaces WHERE IdOrquestadorEnlace = :id AND Activo = 1',
            [':id' => $id]
        );
    }

    /** El enlace pasó a tener su orden (la conversación la ingresó con el número reservado). */
    public function asociarOrden(int $idEnlace, int $idOrden): void
    {
        $this->db->query('UPDATE prc.OrquestadorEnlaces SET IdOrdenCompra = :o WHERE IdOrquestadorEnlace = :id AND IdOrdenCompra IS NULL', [':o' => $idOrden, ':id' => $idEnlace]);
    }

    /** Órdenes del usuario que todavía se pueden corregir (borrador o devueltas por el aprobador). */
    public function ordenesEditables(string $idUsuario): array
    {
        return $this->db->fetchAll(
            "SELECT TOP (50) oc.IdOrdenCompra, oc.NumeroOC, oc.EstadoActual, o.Nombre AS Obra, COALESCE(NULLIF(c.Organizacion, N''), c.Nombre) AS Proveedor
             FROM prc.OrdenesCompra oc
             JOIN prc.Obras o ON o.IdObra = oc.IdObra JOIN prc.Contactos c ON c.IdContacto = oc.IdProveedor
             WHERE oc.Activo = 1 AND oc.IdEmisor = :u AND oc.EstadoActual IN ('BORRADOR', 'DEVUELTA_EMISOR')
             ORDER BY oc.FechaUltimoEvento DESC",
            [':u' => $idUsuario]
        );
    }

    public function revocar(int $id): void
    {
        $this->db->query(
            'UPDATE prc.OrquestadorEnlaces SET RevocadoEn = SYSDATETIMEOFFSET() WHERE IdOrquestadorEnlace = :id AND RevocadoEn IS NULL',
            [':id' => $id]
        );
    }

    /** Usuarios activos con rol Comprador (a quienes un administrador puede enviar un enlace). */
    public function compradores(): array
    {
        return $this->db->fetchAll(
            "SELECT CONVERT(varchar(36), u.IdUsuario) AS IdUsuario, u.Email,
                    LTRIM(RTRIM(CONCAT(up.Nombres, N' ', up.Apellidos))) AS Nombre
             FROM sis.Usuarios u
             JOIN sis.UsuariosRoles ur ON ur.IdUsuario = u.IdUsuario AND ur.Activo = 1
             JOIN sis.Roles r ON r.IdRol = ur.IdRol AND r.Nombre = N'Comprador' AND r.Activo = 1
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = u.IdUsuario
             WHERE u.Activo = 1 ORDER BY u.Email"
        );
    }

    // ---- Catálogo para entender lo que dice la persona ----

    public function nombresObras(): array
    {
        return $this->db->fetchAll('SELECT IdObra, Nombre, Direccion, ResponsableRecepcion FROM prc.Obras WHERE Activo = 1 ORDER BY Nombre');
    }

    public function contactos(): array
    {
        return $this->db->fetchAll(
            'SELECT IdContacto, Nombre, Organizacion, Email, IdUsuario, Telefono, Rubro, CondicionPagoDias, PlazoEntregaDias
             FROM prc.Contactos WHERE Activo = 1 ORDER BY Organizacion, Nombre'
        );
    }

    /** Pedido por número (visibilidad la verifica el servicio). */
    public function ordenPorNumero(string $numero): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdOrdenCompra FROM prc.OrdenesCompra WHERE NumeroOC = :n AND Activo = 1',
            [':n' => $numero]
        );
    }

    /** Órdenes de un proveedor (para "¿qué órdenes tiene X?"). */
    public function ordenesDeProveedor(int $idContacto, int $limite = 10): array
    {
        $limite = max(1, min(30, $limite));
        return $this->db->fetchAll(
            "SELECT TOP ({$limite}) IdOrdenCompra, NumeroOC, EstadoActual
             FROM prc.OrdenesCompra WHERE IdProveedor = :p AND Activo = 1 ORDER BY FechaUltimoEvento DESC",
            [':p' => $idContacto]
        );
    }
}
