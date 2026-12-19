<?php
/**
 * ObraSync - Modelo del módulo Obras (schema prc)
 *
 * Obras y sus ventanas de entrega (horarios semanales de recepción). Prepared statements siempre.
 */

namespace App\Models;

use App\Core\Database;

class ObrasModel
{
    private const ESTADOS_CERRADOS = "'RECHAZADA', 'INGRESADO_A_BODEGA'";

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function db(): Database
    {
        return $this->db;
    }

    /** @return array<int, array<string, mixed>> */
    public function listar(?string $texto): array
    {
        $where = 'o.Activo = 1';
        $params = [];
        if ($texto !== null && $texto !== '') {
            $like = '%' . str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $texto) . '%';
            $where .= " AND (o.Nombre LIKE :q0 ESCAPE '!' OR o.Direccion LIKE :q1 ESCAPE '!' OR o.ResponsableRecepcion LIKE :q2 ESCAPE '!')";
            $params = [':q0' => $like, ':q1' => $like, ':q2' => $like];
        }
        $cerrados = self::ESTADOS_CERRADOS;
        return $this->db->fetchAll(
            "SELECT o.IdObra, o.Nombre, o.Direccion, o.ResponsableRecepcion, o.FechaCreacion,
                    (SELECT COUNT(*) FROM prc.ObrasVentanas v WHERE v.IdObra = o.IdObra AND v.Activo = 1) AS Horarios,
                    (SELECT COUNT(*) FROM prc.OrdenesCompra oc WHERE oc.IdObra = o.IdObra AND oc.Activo = 1) AS OrdenesTotal,
                    (SELECT COUNT(*) FROM prc.OrdenesCompra oc WHERE oc.IdObra = o.IdObra AND oc.Activo = 1
                        AND oc.EstadoActual NOT IN ({$cerrados}, 'BORRADOR')) AS OrdenesActivas
             FROM prc.Obras o WHERE {$where} ORDER BY o.Nombre",
            $params
        );
    }

    public function ficha(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdObra, Nombre, Direccion, ResponsableRecepcion, FechaCreacion FROM prc.Obras WHERE IdObra = :id AND Activo = 1',
            [':id' => $id]
        );
    }

    /** Horarios de una obra, ordenados. HoraDesde/HoraHasta como 'HH:MM'. */
    public function ventanas(int $idObra): array
    {
        return $this->db->fetchAll(
            "SELECT DiaSemana, CONVERT(char(5), HoraDesde, 108) AS HoraDesde, CONVERT(char(5), HoraHasta, 108) AS HoraHasta
             FROM prc.ObrasVentanas WHERE IdObra = :o AND Activo = 1 ORDER BY DiaSemana, HoraDesde",
            [':o' => $idObra]
        );
    }

    /** Horarios de todas las obras activas, agrupados por obra (para catálogos y agentes). @return array<int, array> */
    public function ventanasPorObra(): array
    {
        $filas = $this->db->fetchAll(
            "SELECT v.IdObra, v.DiaSemana, CONVERT(char(5), v.HoraDesde, 108) AS HoraDesde, CONVERT(char(5), v.HoraHasta, 108) AS HoraHasta
             FROM prc.ObrasVentanas v JOIN prc.Obras o ON o.IdObra = v.IdObra AND o.Activo = 1
             WHERE v.Activo = 1 ORDER BY v.IdObra, v.DiaSemana, v.HoraDesde"
        );
        $por = [];
        foreach ($filas as $f) {
            $por[(int) $f['IdObra']][] = ['DiaSemana' => (int) $f['DiaSemana'], 'HoraDesde' => $f['HoraDesde'], 'HoraHasta' => $f['HoraHasta']];
        }
        return $por;
    }

    public function ordenes(int $idObra, int $limite = 15): array
    {
        $limite = max(1, min(50, $limite));
        return $this->db->fetchAll(
            "SELECT TOP ({$limite}) oc.IdOrdenCompra, oc.NumeroOC, oc.EstadoActual, oc.VentanaDesde, oc.VentanaHasta,
                    COALESCE(NULLIF(c.Organizacion, N''), c.Nombre) AS Proveedor
             FROM prc.OrdenesCompra oc JOIN prc.Contactos c ON c.IdContacto = oc.IdProveedor
             WHERE oc.IdObra = :o AND oc.Activo = 1 ORDER BY oc.FechaUltimoEvento DESC",
            [':o' => $idObra]
        );
    }

    public function ordenesActivas(int $idObra): int
    {
        $cerrados = self::ESTADOS_CERRADOS;
        return (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM prc.OrdenesCompra
             WHERE IdObra = :o AND Activo = 1 AND EstadoActual NOT IN ({$cerrados}, 'BORRADOR')",
            [':o' => $idObra]
        );
    }

    public function nombreEnUso(string $nombre, ?int $exceptoId = null): bool
    {
        return $this->db->exists(
            'prc.Obras',
            'Nombre = :n AND Activo = 1 AND (:x IS NULL OR IdObra <> :x2)',
            [':n' => $nombre, ':x' => $exceptoId, ':x2' => $exceptoId]
        );
    }

    public function crear(array $d, string $usuario): int
    {
        return (int) $this->db->insert('prc.Obras', [
            'Nombre' => $d['nombre'], 'Direccion' => $d['direccion'], 'ResponsableRecepcion' => $d['responsable'], 'UsuarioCreacion' => $usuario,
        ]);
    }

    public function actualizar(int $id, array $d): void
    {
        $this->db->update(
            'prc.Obras',
            ['Nombre' => $d['nombre'], 'Direccion' => $d['direccion'], 'ResponsableRecepcion' => $d['responsable']],
            'IdObra = :id AND Activo = 1',
            [':id' => $id]
        );
    }

    /** Reemplaza todos los horarios de la obra (composición: se borran y se vuelven a crear). */
    public function reemplazarVentanas(int $idObra, array $ventanas, string $usuario): void
    {
        $this->db->query('DELETE FROM prc.ObrasVentanas WHERE IdObra = :o', [':o' => $idObra]);
        foreach ($ventanas as $v) {
            $this->db->insert('prc.ObrasVentanas', [
                'IdObra' => $idObra, 'DiaSemana' => $v['dia'], 'HoraDesde' => $v['desde'], 'HoraHasta' => $v['hasta'], 'UsuarioCreacion' => $usuario,
            ]);
        }
    }

    public function baja(int $id): void
    {
        $this->db->update('prc.Obras', ['Activo' => 0], 'IdObra = :id', [':id' => $id]);
    }
}
