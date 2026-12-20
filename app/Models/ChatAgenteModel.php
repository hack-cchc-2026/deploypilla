<?php
namespace App\Models;

use App\Core\Audit;
use App\Core\Database;
use App\Services\PedidosException;

final class ChatAgenteModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function chats(string $usuario): array
    {
        return $this->db->fetchAll(
            'SELECT IdChatAgente AS id,Titulo AS titulo,FechaActualizacion AS fecha
             FROM prc.ChatsAgente WHERE IdUsuario=:u AND Activo=1 ORDER BY FechaActualizacion DESC,IdChatAgente DESC',
            [':u'=>$usuario]
        );
    }

    public function turnos(string $usuario, int $id, bool $recientes = false): array
    {
        $limite = $recientes ? 'TOP 4' : '';
        $orden = $recientes ? 'DESC' : 'ASC';
        $filas = $this->db->fetchAll(
            "SELECT {$limite} t.Pregunta AS pregunta,t.Respuesta AS respuesta,t.FechaCreacion AS fecha,
                    JSON_VALUE(t.Contexto,'$.modelo') AS modelo, JSON_QUERY(t.Contexto,'$.consultas') AS consultas
             FROM prc.TurnosAgente t JOIN prc.ChatsAgente c ON c.IdChatAgente=t.IdChatAgente
             WHERE c.IdUsuario=:u AND c.IdChatAgente=:id AND c.Activo=1 AND t.Activo=1 ORDER BY t.IdTurnoAgente {$orden}",
            [':u'=>$usuario, ':id'=>$id]
        );
        if (!$filas) {
            throw new PedidosException('Conversación no disponible.', 404);
        }
        foreach ($filas as &$fila) {
            $fila['consultas'] = json_decode($fila['consultas'] ?? '[]', true);
        }
        return $recientes ? array_reverse($filas) : $filas;
    }

    public function guardar(string $usuario, ?int $id, string $pregunta, string $respuesta, array $contexto): int
    {
        return $this->db->transaction(function () use ($usuario, $id, $pregunta, $respuesta, $contexto) {
            if ($id === null) {
                $id = (int) $this->db->insert('prc.ChatsAgente', [
                    'IdUsuario'=>$usuario, 'Titulo'=>mb_substr($pregunta, 0, 80), 'UsuarioCreacion'=>$usuario,
                ]);
            } else {
                $actualizado = $this->db->query(
                    'UPDATE prc.ChatsAgente SET FechaActualizacion=SYSDATETIMEOFFSET()
                     OUTPUT INSERTED.IdChatAgente WHERE IdChatAgente=:id AND IdUsuario=:u AND Activo=1',
                    [':id'=>$id, ':u'=>$usuario]
                )->fetchColumn();
                if (!$actualizado) {
                    throw new PedidosException('Conversación no disponible.', 404);
                }
            }
            $turno = $this->db->insert('prc.TurnosAgente', [
                'IdChatAgente'=>$id, 'Pregunta'=>$pregunta, 'Respuesta'=>$respuesta,
                'Contexto'=>json_encode($contexto, JSON_THROW_ON_ERROR), 'UsuarioCreacion'=>$usuario,
            ]);
            Audit::log('CHAT_AGENTE_CONSULTA', 'ChatAgente', (string) $id, ['turno'=>$turno], null, $usuario);
            return $id;
        });
    }
}
