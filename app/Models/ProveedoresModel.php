<?php
/**
 * ObraSync - Modelo del módulo Proveedores (schema prc)
 *
 * Un proveedor es un contacto (prc.Contactos) con su ficha: RUT, teléfono, dirección, rubro, condición de pago
 * y plazo de entrega habituales, notas. Prepared statements siempre.
 */

namespace App\Models;

use App\Core\Database;

class ProveedoresModel
{
    /** Estados de una orden que ya no están en curso (no cuentan como activas). */
    private const ESTADOS_CERRADOS = "'RECHAZADA', 'INGRESADO_A_BODEGA'";

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private const COLUMNAS = 'c.IdContacto, c.Nombre, c.Organizacion, c.Email, c.Rut, c.Telefono, c.Direccion, c.Rubro,
                              c.CondicionPagoDias, c.PlazoEntregaDias, c.Notas, c.IdUsuario, c.FechaCreacion, c.Activo';

    /** Listado con cuántas órdenes tiene cada uno. @return array<int, array<string, mixed>> */
    public function listar(?string $texto, bool $incluirInactivos = false): array
    {
        $where = $incluirInactivos ? '1 = 1' : 'c.Activo = 1';
        $params = [];
        if ($texto !== null && $texto !== '') {
            $like = '%' . str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $texto) . '%';   // ! como escape (la barra invertida confunde al parser de PDO)
            $cond = [];
            foreach (['c.Nombre', 'c.Organizacion', 'c.Email', 'c.Rut', 'c.Rubro'] as $i => $col) {
                $cond[] = "{$col} LIKE :q{$i} ESCAPE '!'";
                $params[":q{$i}"] = $like;
            }
            $where .= ' AND (' . implode(' OR ', $cond) . ')';
        }
        $cerrados = self::ESTADOS_CERRADOS;
        return $this->db->fetchAll(
            "SELECT " . self::COLUMNAS . ",
                    u.Email AS UsuarioEmail,
                    (SELECT COUNT(*) FROM prc.OrdenesCompra oc WHERE oc.IdProveedor = c.IdContacto AND oc.Activo = 1) AS OrdenesTotal,
                    (SELECT COUNT(*) FROM prc.OrdenesCompra oc WHERE oc.IdProveedor = c.IdContacto AND oc.Activo = 1
                        AND oc.EstadoActual NOT IN ({$cerrados}, 'BORRADOR')) AS OrdenesActivas
             FROM prc.Contactos c
             LEFT JOIN sis.Usuarios u ON u.IdUsuario = c.IdUsuario
             WHERE {$where}
             ORDER BY COALESCE(NULLIF(c.Organizacion, N''), c.Nombre), c.Nombre",
            $params
        );
    }

    public function ficha(int $id): ?array
    {
        return $this->db->fetchOne(
            "SELECT " . self::COLUMNAS . ", u.Email AS UsuarioEmail
             FROM prc.Contactos c LEFT JOIN sis.Usuarios u ON u.IdUsuario = c.IdUsuario
             WHERE c.IdContacto = :id AND c.Activo = 1",
            [':id' => $id]
        );
    }

    /** Últimas órdenes del proveedor (para la ficha). */
    public function ordenes(int $idProveedor, int $limite = 15): array
    {
        $limite = max(1, min(50, $limite));
        return $this->db->fetchAll(
            "SELECT TOP ({$limite}) oc.IdOrdenCompra, oc.NumeroOC, oc.EstadoActual, oc.VentanaHasta, o.Nombre AS Obra
             FROM prc.OrdenesCompra oc JOIN prc.Obras o ON o.IdObra = oc.IdObra
             WHERE oc.IdProveedor = :p AND oc.Activo = 1 ORDER BY oc.FechaUltimoEvento DESC",
            [':p' => $idProveedor]
        );
    }

    public function ordenesActivas(int $idProveedor): int
    {
        $cerrados = self::ESTADOS_CERRADOS;
        return (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM prc.OrdenesCompra
             WHERE IdProveedor = :p AND Activo = 1 AND EstadoActual NOT IN ({$cerrados}, 'BORRADOR')",
            [':p' => $idProveedor]
        );
    }

    public function rutEnUso(string $rut, ?int $exceptoId = null): bool
    {
        return $this->db->exists(
            'prc.Contactos',
            'Rut = :r AND Activo = 1 AND (:x IS NULL OR IdContacto <> :x2)',
            [':r' => $rut, ':x' => $exceptoId, ':x2' => $exceptoId]
        );
    }

    public function emailEnUso(string $email, ?int $exceptoId = null): bool
    {
        return $this->db->exists(
            'prc.Contactos',
            'Email = :e AND Activo = 1 AND (:x IS NULL OR IdContacto <> :x2)',
            [':e' => $email, ':x' => $exceptoId, ':x2' => $exceptoId]
        );
    }

    private static function campos(array $d): array
    {
        return [
            'Nombre'            => $d['nombre'],
            'Organizacion'      => $d['organizacion'],
            'Email'             => $d['email'],
            'Rut'               => $d['rut'] ?? null,
            'Telefono'          => $d['telefono'] ?? null,
            'Direccion'         => $d['direccion'] ?? null,
            'Rubro'             => $d['rubro'] ?? null,
            'CondicionPagoDias' => $d['condicionPagoDias'] ?? null,
            'PlazoEntregaDias'  => $d['plazoEntregaDias'] ?? null,
            'Notas'             => $d['notas'] ?? null,
        ];
    }

    public function crear(array $d, string $usuario): int
    {
        $c = self::campos($d);
        $c['IdUsuario'] = $d['idUsuario'] ?? null;
        $c['UsuarioCreacion'] = $usuario;
        return (int) $this->db->insert('prc.Contactos', $c);
    }

    public function actualizar(int $id, array $d): void
    {
        $this->db->update('prc.Contactos', self::campos($d), 'IdContacto = :id AND Activo = 1', [':id' => $id]);
    }

    public function baja(int $id): void
    {
        $this->db->update(
            'prc.Contactos',
            ['Activo' => 0, 'TelegramCodigoVinculo' => null, 'TelegramCodigoExpira' => null],
            'IdContacto = :id',
            [':id' => $id]
        );
    }

    /** Proveedores con su ficha resumida para los agentes (nombre, rubro, condiciones). */
    public function catalogoAgentes(int $limite = 60): array
    {
        $limite = max(1, min(200, $limite));
        return $this->db->fetchAll(
            "SELECT TOP ({$limite}) IdContacto, Nombre, Organizacion, Email, Rubro, CondicionPagoDias, PlazoEntregaDias
             FROM prc.Contactos WHERE Activo = 1 ORDER BY Organizacion, Nombre"
        );
    }
}
