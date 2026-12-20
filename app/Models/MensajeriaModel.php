<?php
/**
 * ObraSync - Modelo del módulo Mensajería (schema prc)
 *
 * Contactos, conversaciones, mensajes y estado de sincronización de los
 * canales de correo y Telegram. Todo con prepared statements.
 */

namespace App\Models;

use App\Core\Database;

class MensajeriaModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ========================================================
    // CONTACTOS
    // ========================================================

    public function listarContactos(): array
    {
        return $this->db->fetchAll(
            "SELECT c.IdContacto, c.Nombre, c.Organizacion, c.Email, c.TelegramChatId,
                    CASE WHEN c.TelegramCodigoVinculo IS NOT NULL AND c.TelegramCodigoExpira > SYSDATETIMEOFFSET()
                         THEN 1 ELSE 0 END AS CodigoVigente,
                    c.IdUsuario, u.Email AS UsuarioEmail,
                    c.FechaCreacion
             FROM prc.Contactos c
             LEFT JOIN sis.Usuarios u ON u.IdUsuario = c.IdUsuario
             WHERE c.Activo = 1
             ORDER BY c.Nombre"
        );
    }

    public function contacto(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdContacto, Nombre, Organizacion, Email, TelegramChatId, TelegramCodigoVinculo, TelegramCodigoExpira, IdUsuario
             FROM prc.Contactos WHERE IdContacto = :id AND Activo = 1',
            [':id' => $id]
        );
    }

    public function contactoPorEmail(string $email): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdContacto, Nombre, Email, TelegramChatId FROM prc.Contactos WHERE Email = :e AND Activo = 1',
            [':e' => $email]
        );
    }

    public function contactoPorChatId(int $chatId): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdContacto, Nombre, Email, TelegramChatId FROM prc.Contactos WHERE TelegramChatId = :c AND Activo = 1',
            [':c' => $chatId]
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

    public function crearContacto(array $d, string $usuario): int
    {
        return (int) $this->db->insert('prc.Contactos', [
            'Nombre'          => $d['nombre'],
            'Organizacion'    => $d['organizacion'],
            'Email'           => $d['email'],
            'IdUsuario'       => $d['idUsuario'] ?? null,
            'UsuarioCreacion' => $usuario,
        ]);
    }

    public function actualizarContacto(int $id, array $d): void
    {
        $campos = ['Nombre' => $d['nombre'], 'Organizacion' => $d['organizacion'], 'Email' => $d['email']];
        if (array_key_exists('idUsuario', $d)) {
            $campos['IdUsuario'] = $d['idUsuario'];
        }
        $this->db->update(
            'prc.Contactos',
            $campos,
            'IdContacto = :id AND Activo = 1',
            [':id' => $id]
        );
    }

    public function bajaContacto(int $id): void
    {
        $this->db->update(
            'prc.Contactos',
            ['Activo' => 0, 'TelegramCodigoVinculo' => null, 'TelegramCodigoExpira' => null],
            'IdContacto = :id',
            [':id' => $id]
        );
    }

    public function guardarCodigoVinculo(int $id, string $codigo, int $horas): void
    {
        $this->db->query(
            'UPDATE prc.Contactos
             SET TelegramCodigoVinculo = :c, TelegramCodigoExpira = DATEADD(HOUR, CAST(:h AS INT), SYSDATETIMEOFFSET())
             WHERE IdContacto = :id AND Activo = 1',
            [':c' => $codigo, ':h' => $horas, ':id' => $id]
        );
    }

    /**
     * Vincular un chat de Telegram usando un código vigente.
     * @return array|null contacto vinculado, o null si el código no sirve
     */
    public function vincularTelegram(string $codigo, int $chatId): ?array
    {
        $c = $this->db->fetchOne(
            'SELECT IdContacto, Nombre FROM prc.Contactos
             WHERE TelegramCodigoVinculo = :c AND TelegramCodigoExpira > SYSDATETIMEOFFSET() AND Activo = 1',
            [':c' => $codigo]
        );
        if (!$c) {
            return null;
        }
        // Si ese chat ya estaba vinculado a otro contacto activo, se libera primero
        $this->db->query(
            'UPDATE prc.Contactos SET TelegramChatId = NULL WHERE TelegramChatId = :chat AND IdContacto <> :id',
            [':chat' => $chatId, ':id' => $c['IdContacto']]
        );
        $this->db->query(
            'UPDATE prc.Contactos
             SET TelegramChatId = :chat, TelegramCodigoVinculo = NULL, TelegramCodigoExpira = NULL
             WHERE IdContacto = :id',
            [':chat' => $chatId, ':id' => $c['IdContacto']]
        );
        return $c;
    }

    /** Genera/guarda el código de vínculo de Telegram del propio usuario (10 min de vigencia). */
    public function generarCodigoTelegramUsuario(string $idUsuario, string $codigo, string $expira): void
    {
        $this->db->query(
            'UPDATE sis.Usuarios SET TelegramCodigo = :c, TelegramCodigoExpira = :e WHERE IdUsuario = :u AND Activo = 1',
            [':c' => $codigo, ':e' => $expira, ':u' => $idUsuario]
        );
    }

    /** /start <codigo>: enlaza el chat con el usuario dueño del código (se consume al usarlo). */
    public function vincularTelegramUsuario(string $codigo, int $chatId): ?array
    {
        $u = $this->db->fetchOne(
            "SELECT u.IdUsuario, p.Nombres, p.Apellidos, u.Email FROM sis.Usuarios u
             LEFT JOIN sis.UsuariosPerfiles p ON p.IdUsuario = u.IdUsuario
             WHERE u.TelegramCodigo = :c AND u.TelegramCodigoExpira > SYSDATETIMEOFFSET() AND u.Activo = 1",
            [':c' => $codigo]
        );
        if (!$u) {
            return null;
        }
        // Un chat no puede quedar enlazado a dos usuarios a la vez
        $this->db->query(
            'UPDATE sis.Usuarios SET TelegramChatId = NULL WHERE TelegramChatId = :chat AND IdUsuario <> :id',
            [':chat' => $chatId, ':id' => $u['IdUsuario']]
        );
        $this->db->query(
            'UPDATE sis.Usuarios
             SET TelegramChatId = :chat, TelegramCodigo = NULL, TelegramCodigoExpira = NULL
             WHERE IdUsuario = :id',
            [':chat' => $chatId, ':id' => $u['IdUsuario']]
        );
        return $u;
    }

    /** TelegramChatId de un usuario interno (null si no lo vinculó). */
    public function chatIdDeUsuario(string $idUsuario): ?int
    {
        $chat = $this->db->fetchColumn(
            'SELECT TelegramChatId FROM sis.Usuarios WHERE IdUsuario = :u AND Activo = 1',
            [':u' => $idUsuario]
        );
        return $chat !== null && $chat !== false ? (int) $chat : null;
    }

    // ========================================================
    // CONVERSACIONES
    // ========================================================

    public function listarConversaciones(?string $canal, ?string $estado, int $limite = 100): array
    {
        $limite = max(1, min(200, $limite));
        return $this->db->fetchAll(
            "SELECT TOP ({$limite})
                    c.IdConversacion, c.IdContacto, c.Canal, c.Asunto, c.Estado, c.Atencion, c.UltimoMensajeEn,
                    ct.Nombre AS ContactoNombre, ct.Organizacion AS ContactoOrganizacion,
                    (SELECT TOP 1 LEFT(m.Cuerpo, 120) FROM prc.Mensajes m
                      WHERE m.IdConversacion = c.IdConversacion AND m.Activo = 1
                      ORDER BY m.IdMensaje DESC) AS Vista,
                    (SELECT COUNT(*) FROM prc.Mensajes m
                      WHERE m.IdConversacion = c.IdConversacion AND m.Activo = 1) AS TotalMensajes
             FROM prc.Conversaciones c
             JOIN prc.Contactos ct ON ct.IdContacto = c.IdContacto
             WHERE c.Activo = 1
               AND (:canal IS NULL OR c.Canal = :canal2)
               AND (:estado IS NULL OR c.Estado = :estado2)
             ORDER BY c.UltimoMensajeEn DESC",
            [':canal' => $canal, ':canal2' => $canal, ':estado' => $estado, ':estado2' => $estado]
        );
    }

    public function conversacion(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT c.IdConversacion, c.IdContacto, c.Canal, c.Asunto, c.Estado, c.Atencion, c.UltimoMensajeEn,
                    ct.Nombre AS ContactoNombre, ct.Email, ct.TelegramChatId, ct.IdUsuario
             FROM prc.Conversaciones c JOIN prc.Contactos ct ON ct.IdContacto = c.IdContacto
             WHERE c.IdConversacion = :id AND c.Activo = 1',
            [':id' => $id]
        );
    }

    /** Conversación abierta más reciente de un contacto en un canal (opcionalmente con el mismo asunto). */
    public function conversacionAbierta(int $idContacto, string $canal, ?string $asuntoNormalizado = null): ?array
    {
        $filtroAsunto = $asuntoNormalizado !== null ? 'AND Asunto = :asunto' : '';
        $params = [':c' => $idContacto, ':canal' => $canal];
        if ($asuntoNormalizado !== null) {
            $params[':asunto'] = $asuntoNormalizado;
        }
        return $this->db->fetchOne(
            "SELECT TOP 1 IdConversacion, Asunto FROM prc.Conversaciones
             WHERE IdContacto = :c AND Canal = :canal AND Estado = 'ABIERTA' AND Activo = 1 {$filtroAsunto}
             ORDER BY UltimoMensajeEn DESC",
            $params
        );
    }

    public function crearConversacion(int $idContacto, string $canal, ?string $asunto, string $usuario): int
    {
        return (int) $this->db->insert('prc.Conversaciones', [
            'IdContacto'      => $idContacto,
            'Canal'           => $canal,
            'Asunto'          => $asunto,
            'UsuarioCreacion' => $usuario,
        ]);
    }

    public function tocarConversacion(int $id): void
    {
        $this->db->query(
            "UPDATE prc.Conversaciones SET UltimoMensajeEn = SYSDATETIMEOFFSET(), Estado = 'ABIERTA' WHERE IdConversacion = :id",
            [':id' => $id]
        );
    }

    /** Conversación que contiene alguno de los Message-ID dados (para enlazar respuestas de correo). */
    public function conversacionPorIdsExternos(array $ids, int $idContacto): ?int
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return null;
        }
        $params = [':contacto' => $idContacto];
        $marcas = [];
        foreach ($ids as $i => $id) {
            $marcas[] = ":i{$i}";
            $params[":i{$i}"] = $id;
        }
        $fila = $this->db->fetchOne(
            'SELECT TOP 1 m.IdConversacion
             FROM prc.Mensajes m JOIN prc.Conversaciones c ON c.IdConversacion = m.IdConversacion
             WHERE c.IdContacto = :contacto AND c.Canal = \'EMAIL\' AND m.IdExterno IN (' . implode(',', $marcas) . ')
             ORDER BY m.IdMensaje DESC',
            $params
        );
        return $fila ? (int) $fila['IdConversacion'] : null;
    }

    // ========================================================
    // MENSAJES
    // ========================================================

    public function mensajesDeConversacion(int $idConversacion): array
    {
        return $this->db->fetchAll(
            "SELECT m.IdMensaje, m.Direccion, m.RemitenteTipo, m.Cuerpo, m.Estado, m.UltimoError,
                    m.Intentos, m.EnviadoRecibidoEn, m.FechaCreacion,
                    CASE WHEN m.RemitenteTipo = 'USUARIO'
                         THEN COALESCE(LTRIM(RTRIM(CONCAT(up.Nombres, ' ', up.Apellidos))), u.Email) END AS UsuarioNombre
             FROM prc.Mensajes m
             LEFT JOIN sis.Usuarios u ON u.IdUsuario = m.IdUsuarioRemitente
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = m.IdUsuarioRemitente
             WHERE m.IdConversacion = :id AND m.Activo = 1
             ORDER BY m.IdMensaje",
            [':id' => $idConversacion]
        );
    }

    public function mensaje(int $id): ?array
    {
        return $this->db->fetchOne(
            "SELECT m.*, c.IdContacto, CASE WHEN m.IdEnlaceRecepcion IS NOT NULL OR m.NumeroRecordatorio IS NOT NULL THEN 'EMAIL' ELSE c.Canal END AS Canal,
                    c.Asunto, e.IdEventoSalida, CONVERT(varchar(36), e.IdUsuario) AS UsuarioRecepcion,
                    ev.FechaEvento AS Salida, ev.FechaEstimadaEntrega AS EtaSalida
             FROM prc.Mensajes m
             LEFT JOIN prc.Conversaciones c ON c.IdConversacion = m.IdConversacion
             LEFT JOIN prc.PedidosEnlaces e ON e.IdPedidoEnlace = m.IdEnlaceRecepcion
             LEFT JOIN prc.PedidosEventos ev ON ev.IdPedidoEvento = e.IdEventoSalida AND ev.IdOrdenCompra = e.IdOrdenCompra
                AND ev.EstadoAnterior = 'ENTREGADO_A_TRANSPORTISTA' AND ev.EstadoNuevo = 'EN_RUTA'
             WHERE m.IdMensaje = :id",
            [':id' => $id]
        );
    }

    public function vincularAvisoProveedor(int $mensaje, string $hash): void
    {
        $this->db->query(
            "UPDATE m SET IdEventoAgente=ev.IdPedidoEvento, CorreoAgente=e.CorreoDestino,
                    DestinatarioAgente=CONCAT('proveedor:',e.IdContacto)
             FROM prc.Mensajes m JOIN prc.PedidosEnlaces e ON e.TokenHash=:hash AND e.Proposito='PROVEEDOR'
             CROSS APPLY (SELECT TOP 1 IdPedidoEvento FROM prc.PedidosEventos
                 WHERE IdOrdenCompra=e.IdOrdenCompra AND Activo=1 AND (EstadoAnterior IS NULL OR EstadoAnterior<>EstadoNuevo)
                 ORDER BY IdPedidoEvento DESC) ev
             WHERE m.IdMensaje=:id", [':hash'=>$hash, ':id'=>$mensaje]
        );
    }

    public function registrarRespuestaEtapa(string $correo, array $referencias): ?int
    {
        foreach (array_slice(array_unique($referencias), 0, 20) as $ref) {
            $aviso = $this->db->fetchOne(
                "SELECT IdMensaje,IdEventoAgente FROM prc.Mensajes WHERE IdExterno=:ref AND CorreoAgente=:correo
                 AND IdEventoAgente IS NOT NULL AND Activo=1 AND Estado='ENVIADO'",
                [':ref'=>$ref, ':correo'=>$correo]
            );
            if ($aviso) {
                $this->db->query('UPDATE prc.Mensajes SET RespondidoEn=SYSDATETIMEOFFSET()
                    WHERE IdMensaje=:id AND RespondidoEn IS NULL', [':id'=>$aviso['IdMensaje']]);
                return (int) $aviso['IdEventoAgente'];
            }
        }
        return null;
    }

    public function encolarRecepcion(int $enlace, string $cuerpo): int
    {
        $e = $this->db->fetchOne('SELECT IdEventoSalida,CorreoDestino,IdUsuario FROM prc.PedidosEnlaces
            WHERE IdPedidoEnlace=:id', [':id'=>$enlace]);
        return (int) $this->db->insert('prc.Mensajes', [
            'IdEventoAgente' => $e['IdEventoSalida'], 'CorreoAgente' => $e['CorreoDestino'],
            'DestinatarioAgente' => 'recepcion:' . $e['IdUsuario'],
            'IdEnlaceRecepcion' => $enlace, 'Direccion' => 'SALIENTE', 'RemitenteTipo' => 'AGENTE',
            'Cuerpo' => $cuerpo, 'Estado' => 'EN_COLA', 'UsuarioCreacion' => 'SISTEMA',
        ]);
    }

    public function encolarSaliente(int $idConversacion, string $cuerpo, string $remitenteTipo, ?string $idUsuario, string $usuario, ?string $html = null): int
    {
        $fila = [
            'IdConversacion'     => $idConversacion,
            'Direccion'          => 'SALIENTE',
            'RemitenteTipo'      => $remitenteTipo,
            'IdUsuarioRemitente' => $idUsuario,
            'Cuerpo'             => $cuerpo,
            'Estado'             => 'EN_COLA',
            'UsuarioCreacion'    => $usuario,
        ];
        if ($html !== null) {
            $fila['CuerpoHtml'] = $html;
        }
        return (int) $this->db->insert('prc.Mensajes', $fila);
    }

    // ========================================================
    // CONSULTAS DE SEGUIMIENTO
    // ========================================================

    public function crearConsulta(array $fila): int
    {
        return (int) $this->db->insert('prc.ConsultasSeguimiento', $fila);
    }

    /** Consulta por hash de token, con indicador de vencimiento calculado en el servidor de BD. */
    public function consultaPorHash(string $hash): ?array
    {
        return $this->db->fetchOne(
            "SELECT c.*, CASE WHEN c.VenceEn < SYSDATETIMEOFFSET() THEN 1 ELSE 0 END AS Vencida,
                    ct.Nombre AS ContactoNombre
             FROM prc.ConsultasSeguimiento c JOIN prc.Contactos ct ON ct.IdContacto = c.IdContacto
             WHERE c.TokenHash = :h AND c.Activo = 1",
            [':h' => $hash]
        );
    }

    /** Marca la consulta como respondida solo si sigue PENDIENTE (atómico: un solo uso). */
    public function responderConsulta(int $id, string $respuestasJson, ?string $comentario): bool
    {
        return $this->db->update('prc.ConsultasSeguimiento', [
            'Estado'             => 'RESPONDIDA',
            'Respuestas'         => $respuestasJson,
            'Comentario'         => $comentario,
            'RespondidaEn'       => date('c'),
            'FechaActualizacion' => date('c'),
        ], "IdConsulta = :id AND Estado = 'PENDIENTE' AND VenceEn >= SYSDATETIMEOFFSET()", [':id' => $id]) === 1;
    }

    public function consultasDeContacto(int $idContacto): array
    {
        return $this->db->fetchAll(
            "SELECT TOP 20 IdConsulta, Referencia, Preguntas, Estado, Respuestas, Comentario,
                    FechaCreacion, RespondidaEn,
                    CASE WHEN Estado = 'PENDIENTE' AND VenceEn < SYSDATETIMEOFFSET() THEN 1 ELSE 0 END AS Vencida
             FROM prc.ConsultasSeguimiento
             WHERE IdContacto = :c AND Activo = 1 ORDER BY IdConsulta DESC",
            [':c' => $idContacto]
        );
    }

    /** @return int|null id del mensaje, o null si ya existía (duplicado) */
    public function guardarEntrante(int $idConversacion, string $cuerpo, ?string $idExterno, bool $pendienteAgente = false): ?int
    {
        if ($idExterno !== null && $this->db->exists(
            'prc.Mensajes',
            'IdConversacion = :c AND IdExterno = :e',
            [':c' => $idConversacion, ':e' => $idExterno]
        )) {
            return null;
        }
        $id = (int) $this->db->insert('prc.Mensajes', [
            'IdConversacion'    => $idConversacion,
            'Direccion'         => 'ENTRANTE',
            'RemitenteTipo'     => 'CONTACTO',
            'Cuerpo'            => $cuerpo,
            'Estado'            => 'RECIBIDO',
            'AgentePendiente'   => $pendienteAgente ? 1 : 0,
            'IdExterno'         => $idExterno,
            'EnviadoRecibidoEn' => date('c'),
            'UsuarioCreacion'   => 'CONTACTO',
        ]);
        $this->tocarConversacion($idConversacion);
        return $id;
    }

    // ========================================================
    // CANAL WEB (portal del proveedor) Y AGENTE
    // ========================================================

    public function contactoPorUsuario(string $idUsuario): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdContacto, Nombre, Organizacion FROM prc.Contactos WHERE IdUsuario = :u AND Activo = 1',
            [':u' => $idUsuario]
        );
    }

    public function usuarioEsProveedor(string $idUsuario): bool
    {
        return (bool) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM sis.UsuariosRoles ur
             JOIN sis.Roles r ON r.IdRol = ur.IdRol
             JOIN sis.Usuarios u ON u.IdUsuario = ur.IdUsuario
             WHERE ur.IdUsuario = :u AND r.Nombre = N'Proveedor' AND ur.Activo = 1 AND r.Activo = 1 AND u.Activo = 1",
            [':u' => $idUsuario]
        );
    }

    /** Usuarios con rol Proveedor sin contacto (más el vinculado a $incluirContacto). */
    public function usuariosPortalDisponibles(?int $incluirContacto = null): array
    {
        return $this->db->fetchAll(
            "SELECT u.IdUsuario, u.Email,
                    LTRIM(RTRIM(CONCAT(up.Nombres, N' ', up.Apellidos))) AS Nombre
             FROM sis.Usuarios u
             JOIN sis.UsuariosRoles ur ON ur.IdUsuario = u.IdUsuario AND ur.Activo = 1
             JOIN sis.Roles r ON r.IdRol = ur.IdRol AND r.Nombre = N'Proveedor' AND r.Activo = 1
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = u.IdUsuario
             WHERE u.Activo = 1
               AND (NOT EXISTS (SELECT 1 FROM prc.Contactos c WHERE c.IdUsuario = u.IdUsuario AND c.Activo = 1)
                    OR EXISTS (SELECT 1 FROM prc.Contactos c WHERE c.IdUsuario = u.IdUsuario AND c.IdContacto = :inc))
             ORDER BY u.Email",
            [':inc' => $incluirContacto ?? 0]
        );
    }

    public function usuarioYaVinculado(string $idUsuario, ?int $exceptoContacto = null): bool
    {
        return $this->db->exists(
            'prc.Contactos',
            'IdUsuario = :u AND Activo = 1 AND IdContacto <> :c',
            [':u' => $idUsuario, ':c' => $exceptoContacto ?? 0]
        );
    }

    /** Mensaje web entrante del proveedor; `$pendienteAgente` lo deja en la cola del agente. */
    public function guardarEntranteWeb(int $idConversacion, string $cuerpo, string $idUsuario, bool $pendienteAgente): int
    {
        $id = (int) $this->db->insert('prc.Mensajes', [
            'IdConversacion'     => $idConversacion,
            'Direccion'          => 'ENTRANTE',
            'RemitenteTipo'      => 'CONTACTO',
            'IdUsuarioRemitente' => $idUsuario,
            'Cuerpo'             => $cuerpo,
            'Estado'             => 'RECIBIDO',
            'AgentePendiente'    => $pendienteAgente ? 1 : 0,
            'EnviadoRecibidoEn'  => date('c'),
            'UsuarioCreacion'    => 'CONTACTO',
        ]);
        $this->tocarConversacion($idConversacion);
        return $id;
    }

    /** Mensaje web saliente (de una persona o del agente): se entrega al instante, sin cola. */
    public function guardarSalienteWeb(int $idConversacion, string $cuerpo, string $remitenteTipo, ?string $idUsuario, string $usuario): int
    {
        $id = (int) $this->db->insert('prc.Mensajes', [
            'IdConversacion'     => $idConversacion,
            'Direccion'          => 'SALIENTE',
            'RemitenteTipo'      => $remitenteTipo,
            'IdUsuarioRemitente' => $idUsuario,
            'Cuerpo'             => $cuerpo,
            'Estado'             => 'ENVIADO',
            'EnviadoRecibidoEn'  => date('c'),
            'UsuarioCreacion'    => $usuario,
        ]);
        $this->tocarConversacion($idConversacion);
        return $id;
    }

    /** Mensajes visibles para el proveedor (sin nombres de personal), incrementales por id. */
    public function mensajesWeb(int $idConversacion, int $desde = 0): array
    {
        return $this->db->fetchAll(
            "SELECT IdMensaje, Direccion, RemitenteTipo, Cuerpo, FechaCreacion
             FROM prc.Mensajes
             WHERE IdConversacion = :c AND Activo = 1 AND IdMensaje > :d
             ORDER BY IdMensaje",
            [':c' => $idConversacion, ':d' => $desde]
        );
    }

    public function establecerAtencion(int $idConversacion, string $atencion, ?string $idUsuario): void
    {
        $this->db->update(
            'prc.Conversaciones',
            ['Atencion' => $atencion, 'IdUsuarioAtiende' => $atencion === 'PERSONA' ? $idUsuario : null],
            'IdConversacion = :id',
            [':id' => $idConversacion]
        );
        if ($atencion === 'PERSONA') {
            $this->limpiarPendientesAgente($idConversacion);
        }
    }

    public function limpiarPendientesAgente(int $idConversacion): void
    {
        $this->db->query(
            'UPDATE prc.Mensajes SET AgentePendiente = 0 WHERE IdConversacion = :c AND AgentePendiente = 1',
            [':c' => $idConversacion]
        );
    }

    /** ¿El agente tiene mensajes por responder en esta conversación? (indicador "escribiendo") */
    public function agenteEscribiendo(int $idConversacion): bool
    {
        $fila = $this->db->fetchOne(
            "SELECT TOP 1 1 AS ok FROM prc.Mensajes m
             JOIN prc.Conversaciones c ON c.IdConversacion = m.IdConversacion
             WHERE m.IdConversacion = :c AND m.AgentePendiente = 1 AND m.Activo = 1 AND c.Atencion = 'AGENTE'",
            [':c' => $idConversacion]
        );
        return (bool) $fila;
    }

    /** Conversaciones (web y Telegram) con mensajes que el agente aún debe responder (la más antigua primero). */
    public function conversacionesConPendienteAgente(int $limite = 5): array
    {
        $limite = max(1, min(20, $limite));
        return $this->db->fetchAll(
            "SELECT TOP ({$limite}) m.IdConversacion, MAX(m.IntentosAgente) AS Intentos
             FROM prc.Mensajes m
             JOIN prc.Conversaciones c ON c.IdConversacion = m.IdConversacion
             WHERE m.AgentePendiente = 1 AND m.Activo = 1 AND c.Canal IN ('WEB', 'TELEGRAM') AND c.Atencion = 'AGENTE'
             GROUP BY m.IdConversacion
             ORDER BY MIN(m.IdMensaje)"
        );
    }

    /** Últimos mensajes (orden cronológico) para dar contexto al agente. */
    public function ultimosMensajes(int $idConversacion, int $n): array
    {
        $n = max(1, min(50, $n));
        $filas = $this->db->fetchAll(
            "SELECT TOP ({$n}) IdMensaje, Direccion, RemitenteTipo, Cuerpo
             FROM prc.Mensajes WHERE IdConversacion = :c AND Activo = 1 ORDER BY IdMensaje DESC",
            [':c' => $idConversacion]
        );
        return array_reverse($filas);
    }

    public function sumarIntentoAgente(int $idConversacion): void
    {
        $this->db->query(
            'UPDATE prc.Mensajes SET IntentosAgente = IntentosAgente + 1 WHERE IdConversacion = :c AND AgentePendiente = 1',
            [':c' => $idConversacion]
        );
    }

    /** Mensajes web del proveedor en el último minuto (límite de tasa). */
    public function entrantesWebRecientes(string $idUsuario): int
    {
        return (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM prc.Mensajes
             WHERE IdUsuarioRemitente = :u AND Direccion = 'ENTRANTE' AND FechaCreacion > DATEADD(MINUTE, -1, SYSDATETIMEOFFSET())",
            [':u' => $idUsuario]
        );
    }

    /** Envíos de un usuario en el último minuto (límite de tasa). */
    public function enviosRecientesDeUsuario(string $idUsuario): int
    {
        return (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM prc.Mensajes
             WHERE IdUsuarioRemitente = :u AND Direccion = 'SALIENTE' AND FechaCreacion > DATEADD(MINUTE, -1, SYSDATETIMEOFFSET())",
            [':u' => $idUsuario]
        );
    }

    // ========================================================
    // COLA DE ENVÍO (proceso en segundo plano)
    // ========================================================

    /** Devuelve a la cola los mensajes que quedaron "ENVIANDO" por una caída del proceso. */
    public function recuperarAtascados(): void
    {
        $this->db->query(
            "UPDATE prc.Mensajes SET Estado = 'EN_COLA'
             WHERE Estado = 'ENVIANDO' AND FechaActualizacion < DATEADD(MINUTE, -5, SYSDATETIMEOFFSET())"
        );
    }

    /**
     * Reclama un lote de mensajes pendientes marcándolos ENVIANDO.
     * @return int[] ids reclamados
     */
    public function reclamarPendientes(int $limite, bool $soloRecordatorios = false): array
    {
        $limite = max(1, min(50, $limite));
        $filtro = $soloRecordatorios ? 'NumeroRecordatorio IS NOT NULL' : 'NumeroRecordatorio IS NULL';
        $stmt = $this->db->query(
            "SET NOCOUNT ON;
             DECLARE @t TABLE (IdMensaje INT);
             UPDATE TOP ({$limite}) prc.Mensajes
                SET Estado = 'ENVIANDO', Intentos = Intentos + 1
             OUTPUT INSERTED.IdMensaje INTO @t
             WHERE Estado = 'EN_COLA' AND Activo = 1
               AND {$filtro}
               AND (ProximoIntento IS NULL OR ProximoIntento <= SYSDATETIMEOFFSET());
             SELECT IdMensaje FROM @t ORDER BY IdMensaje;"
        );
        return array_map('intval', array_column($stmt->fetchAll(), 'IdMensaje'));
    }

    public function marcarEnviado(int $id, ?string $idExterno): void
    {
        $this->db->query(
            "UPDATE prc.Mensajes
             SET Estado = 'ENVIADO', IdExterno = :e, UltimoError = NULL, EnviadoRecibidoEn = SYSDATETIMEOFFSET()
             WHERE IdMensaje = :id",
            [':e' => $idExterno, ':id' => $id]
        );
    }

    public function marcarFallo(int $id, string $error, bool $definitivo, int $esperaSeg): void
    {
        $this->db->query(
            "UPDATE prc.Mensajes
             SET Estado = :estado, UltimoError = :err,
                 ProximoIntento = DATEADD(SECOND, CAST(:espera AS INT), SYSDATETIMEOFFSET())
             WHERE IdMensaje = :id",
            [
                ':estado' => $definitivo ? 'FALLIDO' : 'EN_COLA',
                ':err'    => mb_substr($error, 0, 500),
                ':espera' => $esperaSeg,
                ':id'     => $id,
            ]
        );
    }

    /** Message-ID previos de un hilo de correo (más antiguos primero) para armar References. */
    public function idsExternosDeHilo(int $idConversacion, int $limite = 6): array
    {
        $limite = max(1, min(20, $limite));
        $filas = $this->db->fetchAll(
            "SELECT TOP ({$limite}) IdExterno FROM prc.Mensajes
             WHERE IdConversacion = :c AND IdExterno IS NOT NULL AND Estado IN ('ENVIADO', 'RECIBIDO')
             ORDER BY IdMensaje DESC",
            [':c' => $idConversacion]
        );
        return array_reverse(array_column($filas, 'IdExterno'));
    }

    // ========================================================
    // ESTADO DE SINCRONIZACIÓN
    // ========================================================

    public function estadoSync(string $canal): ?array
    {
        return $this->db->fetchOne(
            'SELECT Canal, UltimoValor, UltimoCicloEn, UltimoError FROM prc.EstadoSincronizacion WHERE Canal = :c',
            [':c' => $canal]
        );
    }

    public function guardarEstadoSync(string $canal, ?string $valor, ?string $error): void
    {
        $existe = $this->db->exists('prc.EstadoSincronizacion', 'Canal = :c', [':c' => $canal]);
        if ($existe) {
            $sql = 'UPDATE prc.EstadoSincronizacion
                    SET UltimoValor = COALESCE(:v, UltimoValor), UltimoCicloEn = SYSDATETIMEOFFSET(), UltimoError = :e
                    WHERE Canal = :c';
            $this->db->query($sql, [':v' => $valor, ':e' => $error !== null ? mb_substr($error, 0, 500) : null, ':c' => $canal]);
            return;
        }
        $this->db->query(
            'INSERT INTO prc.EstadoSincronizacion (Canal, UltimoValor, UltimoCicloEn, UltimoError)
             VALUES (:c, :v, SYSDATETIMEOFFSET(), :e)',
            [':c' => $canal, ':v' => $valor, ':e' => $error !== null ? mb_substr($error, 0, 500) : null]
        );
    }
}
