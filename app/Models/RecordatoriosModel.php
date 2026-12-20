<?php
namespace App\Models;

use App\Core\Database;

class RecordatoriosModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function historial(int $evento): array
    {
        return $this->db->fetchAll(
            'SELECT IdMensaje, NumeroRecordatorio, Estado, EnviadoRecibidoEn, RespondidoEn,
                    IdExterno, DestinatarioAgente, CorreoAgente
             FROM prc.Mensajes WHERE IdEventoAgente=:ev AND Activo=1 ORDER BY IdMensaje',
            [':ev'=>$evento]
        );
    }

    public function encolar(int $evento, int $numero, array $destino, string $texto): int
    {
        return (int) $this->db->insert('prc.Mensajes', [
            'IdEventoAgente'=>$evento, 'NumeroRecordatorio'=>$numero,
            'DestinatarioAgente'=>$destino['clave'], 'CorreoAgente'=>$destino['correo'],
            'Direccion'=>'SALIENTE', 'RemitenteTipo'=>'AGENTE', 'Cuerpo'=>$texto,
            'Estado'=>'EN_COLA', 'UsuarioCreacion'=>'SISTEMA',
        ]);
    }

    public function omisionRegistrada(int $evento): bool
    {
        return $this->db->exists('sis.Auditoria',
            "Accion='AGENTE_SIN_DESTINO' AND Entidad='PedidoEvento' AND IdEntidad=:ev",
            [':ev'=>(string) $evento]);
    }

    public function cancelar(int $id): void
    {
        // Una cancelación antes de SMTP no consume el cupo de la etapa.
        $this->db->query("UPDATE prc.Mensajes SET Activo=0, Estado='FALLIDO', UltimoError=N'Recordatorio sin vigencia'
            WHERE IdMensaje=:id AND NumeroRecordatorio IS NOT NULL AND Estado='ENVIANDO'", [':id'=>$id]);
    }
}
