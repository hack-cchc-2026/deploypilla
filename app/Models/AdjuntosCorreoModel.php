<?php
/**
 * ObraSync - Modelo de adjuntos de correo recibidos (schema prc)
 *
 * Guarda y recupera el binario de los adjuntos de los correos recibidos por
 * ambos pipelines (agente Gmail → CorreosAI; IMAP → IngresosCorreo o Mensajes).
 * El contenido se inserta como hex y se sirve por streaming en el controlador.
 */

namespace App\Models;

use App\Core\Database;

class AdjuntosCorreoModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Guardar un adjunto. $a lleva exactamente un padre
     * (IdCorreoAI | IdIngresoCorreo | IdMensaje) más:
     * IdOrdenCompra?, NombreArchivo, ContentType, Hash, bin (contenido binario).
     */
    public function guardar(array $a): int
    {
        $bin = (string) ($a['bin'] ?? '');
        $id = $this->db->query(
            'INSERT INTO prc.AdjuntosCorreo
                (IdCorreoAI, IdIngresoCorreo, IdMensaje, IdOrdenCompra,
                 NombreArchivo, ContentType, TamanoBytes, Hash, Contenido, UsuarioCreacion)
             OUTPUT INSERTED.IdAdjuntoCorreo
             VALUES (:cai, :ing, :men, :oc, :nom, :tipo, :tam, :hash,
                     CONVERT(VARBINARY(MAX), :bin, 2), :usr)',
            [
                ':cai'  => $a['IdCorreoAI'] ?? null,
                ':ing'  => $a['IdIngresoCorreo'] ?? null,
                ':men'  => $a['IdMensaje'] ?? null,
                ':oc'   => $a['IdOrdenCompra'] ?? null,
                ':nom'  => mb_substr((string) ($a['NombreArchivo'] ?? 'adjunto'), 0, 200),
                ':tipo' => mb_substr((string) ($a['ContentType'] ?? 'application/octet-stream'), 0, 80),
                ':tam'  => strlen($bin),
                ':hash' => $a['Hash'] ?? hash('sha256', $bin),
                ':bin'  => bin2hex($bin),
                ':usr'  => $a['UsuarioCreacion'] ?? 'sistema',
            ]
        )->fetchColumn();
        return (int) $id;
    }

    /** Metadatos del adjunto (sin el binario). */
    public function adjunto(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdAdjuntoCorreo, IdCorreoAI, IdIngresoCorreo, IdMensaje, IdOrdenCompra,
                    NombreArchivo, ContentType, TamanoBytes, Hash, FechaCreacion
             FROM prc.AdjuntosCorreo WHERE IdAdjuntoCorreo = :id AND Activo = 1',
            [':id' => $id]
        );
    }

    /** Contenido binario del adjunto. */
    public function contenido(int $id): ?string
    {
        $bin = $this->db->fetchColumn(
            'SELECT Contenido FROM prc.AdjuntosCorreo WHERE IdAdjuntoCorreo = :id AND Activo = 1',
            [':id' => $id]
        );
        return is_string($bin) ? $bin : null;
    }

    /** Adjuntos del correo del agente (id + nombre para listar enlaces). */
    public function porCorreo(int $idCorreoAI): array
    {
        return $this->db->fetchAll(
            'SELECT IdAdjuntoCorreo, NombreArchivo, ContentType, TamanoBytes, Hash
             FROM prc.AdjuntosCorreo WHERE IdCorreoAI = :id AND Activo = 1 ORDER BY IdAdjuntoCorreo',
            [':id' => $idCorreoAI]
        );
    }

    /** Adjuntos de los mensajes de una conversación: [IdMensaje => [adjuntos]]. */
    public function porMensajes(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), fn($i) => $i > 0));
        if ($ids === []) {
            return [];
        }
        $in = implode(',', $ids);
        $salida = [];
        foreach ($this->db->fetchAll(
            "SELECT IdAdjuntoCorreo, IdMensaje, NombreArchivo, ContentType, TamanoBytes
             FROM prc.AdjuntosCorreo WHERE IdMensaje IN ({$in}) AND Activo = 1 ORDER BY IdAdjuntoCorreo"
        ) as $a) {
            $salida[(int) $a['IdMensaje']][] = $a;
        }
        return $salida;
    }

    /** Adjunto por huella (enlace con DocumentosCorreo.Huella, p. ej. la guía). */
    public function porHuella(string $hash): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdAdjuntoCorreo, NombreArchivo, ContentType, TamanoBytes, IdOrdenCompra
             FROM prc.AdjuntosCorreo WHERE Hash = :h AND Activo = 1 ORDER BY IdAdjuntoCorreo DESC',
            [':h' => $hash]
        );
    }

    /** Copia la OC creada a los adjuntos del ingreso (pipeline IMAP de órdenes). */
    public function asignarOrdenPorIngreso(int $idIngreso, int $idOrdenCompra): void
    {
        $this->db->query(
            'UPDATE prc.AdjuntosCorreo SET IdOrdenCompra = :oc, FechaActualizacion = SYSDATETIMEOFFSET()
             WHERE IdIngresoCorreo = :i AND Activo = 1',
            [':oc' => $idOrdenCompra, ':i' => $idIngreso]
        );
    }
}
