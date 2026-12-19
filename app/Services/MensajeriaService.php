<?php
/**
 * ObraSync - Servicio de Mensajería (correo y Telegram)
 *
 * Punto único de entrada para enviar y leer mensajes. Lo usan:
 *  - la interfaz web (MensajeriaController),
 *  - el proceso en segundo plano (scripts/mensajeria_worker.php),
 *  - y, más adelante, un agente: enviar() y leerHilo() son su interfaz.
 */

namespace App\Services;

use App\Core\Audit;
use App\Core\Logger;
use App\Models\MensajeriaModel;

class MensajeriaService
{
    private MensajeriaModel $model;
    private array $cfg;

    public function __construct(?MensajeriaModel $model = null, ?array $cfg = null)
    {
        $this->model = $model ?? new MensajeriaModel();
        $this->cfg   = $cfg ?? require BASE_PATH . '/config/mensajeria.php';
    }

    // ========================================================
    // CONFIGURACIÓN / ESTADO
    // ========================================================

    /** Solo banderas: nunca devuelve credenciales. */
    public function canalesHabilitados(): array
    {
        return [
            'EMAIL'    => (bool) $this->cfg['email']['habilitado'],
            'TELEGRAM' => (bool) $this->cfg['telegram']['habilitado'],
        ];
    }

    public function config(): array
    {
        return $this->cfg;
    }

    public function telegram(): TelegramClient
    {
        return new TelegramClient($this->cfg['telegram']['token']);
    }

    // ========================================================
    // API PARA LA UI Y PARA EL AGENTE
    // ========================================================

    /**
     * Encolar un mensaje saliente. Devuelve ids de mensaje y conversación.
     *
     * @return array{idMensaje:int, idConversacion:int}
     * @throws MensajeriaException
     */
    public function enviar(
        int $idContacto,
        string $canal,
        string $cuerpo,
        ?string $asunto = null,
        ?int $idConversacion = null,
        string $remitenteTipo = 'USUARIO',
        ?string $idUsuario = null,
        string $etiquetaUsuario = 'SYSTEM'
    ): array {
        $canal = strtoupper(trim($canal));
        if (!in_array($canal, ['EMAIL', 'TELEGRAM'], true)) {
            throw new MensajeriaException('Canal inválido. Use EMAIL o TELEGRAM.');
        }
        if (empty($this->canalesHabilitados()[$canal])) {
            throw new MensajeriaException('El canal ' . $canal . ' no está configurado en el servidor.', 409);
        }

        $cuerpo = trim($cuerpo);
        if ($cuerpo === '') {
            throw new MensajeriaException('El mensaje no puede estar vacío.');
        }
        $max = $canal === 'TELEGRAM' ? min(4000, $this->cfg['limites']['cuerpo_max']) : $this->cfg['limites']['cuerpo_max'];
        if (mb_strlen($cuerpo) > $max) {
            throw new MensajeriaException("El mensaje supera el máximo de {$max} caracteres.");
        }

        $contacto = $this->model->contacto($idContacto);
        if (!$contacto) {
            throw new MensajeriaException('El contacto no existe o está dado de baja.', 404);
        }
        if ($canal === 'EMAIL' && empty($contacto['Email'])) {
            throw new MensajeriaException('El contacto no tiene correo registrado.');
        }
        if ($canal === 'TELEGRAM' && empty($contacto['TelegramChatId'])) {
            throw new MensajeriaException('El contacto aún no vinculó su Telegram. Genere un código de vínculo.');
        }

        if ($idUsuario !== null
            && $this->model->enviosRecientesDeUsuario($idUsuario) >= $this->cfg['limites']['envios_por_minuto_usuario']) {
            throw new MensajeriaException('Demasiados envíos en el último minuto. Intente de nuevo en unos segundos.', 429);
        }

        $asunto = $asunto !== null ? $this->limpiarAsunto($asunto) : null;

        if ($idConversacion !== null) {
            $conv = $this->model->conversacion($idConversacion);
            if (!$conv || (int) $conv['IdContacto'] !== $idContacto || $conv['Canal'] !== $canal) {
                throw new MensajeriaException('La conversación no corresponde al contacto y canal indicados.');
            }
        } elseif ($canal === 'TELEGRAM') {
            $conv = $this->model->conversacionAbierta($idContacto, 'TELEGRAM');
            $idConversacion = $conv ? (int) $conv['IdConversacion']
                : $this->model->crearConversacion($idContacto, 'TELEGRAM', null, $etiquetaUsuario);
        } else {
            if ($asunto === null || $asunto === '') {
                throw new MensajeriaException('El asunto es obligatorio para un correo nuevo.');
            }
            $norm = $this->normalizarAsunto($asunto);
            $conv = $this->model->conversacionAbierta($idContacto, 'EMAIL', $norm);
            $idConversacion = $conv ? (int) $conv['IdConversacion']
                : $this->model->crearConversacion($idContacto, 'EMAIL', $norm, $etiquetaUsuario);
        }

        $idMensaje = $this->model->encolarSaliente($idConversacion, $cuerpo, $remitenteTipo, $idUsuario, $etiquetaUsuario);
        $this->model->tocarConversacion($idConversacion);

        Audit::log('MENSAJE_ENCOLADO', 'Mensaje', (string) $idMensaje, [
            'canal'    => $canal,
            'contacto' => $idContacto,
            'remitente' => $remitenteTipo,
        ], null, $idUsuario);

        return ['idMensaje' => $idMensaje, 'idConversacion' => $idConversacion];
    }

    /** Conversación con sus mensajes en orden cronológico. */
    public function leerHilo(int $idConversacion): ?array
    {
        $conv = $this->model->conversacion($idConversacion);
        if (!$conv) {
            return null;
        }
        return [
            'conversacion' => $conv,
            'mensajes'     => $this->model->mensajesDeConversacion($idConversacion),
        ];
    }

    /** Genera (o renueva) el código de vínculo de Telegram de un contacto. */
    public function generarCodigoVinculo(int $idContacto): string
    {
        $codigo = strtoupper(bin2hex(random_bytes(5)));
        $this->model->guardarCodigoVinculo($idContacto, $codigo, (int) $this->cfg['limites']['codigo_vinculo_horas']);
        return $codigo;
    }

    // ========================================================
    // COLA DE ENVÍO (la ejecuta el proceso en segundo plano)
    // ========================================================

    /** @return array{enviados:int, fallidos:int} */
    public function procesarCola(): array
    {
        $this->model->recuperarAtascados();
        $ids = $this->model->reclamarPendientes((int) $this->cfg['cola']['lote_envio']);

        $enviados = 0;
        $fallidos = 0;
        foreach ($ids as $id) {
            $msg = $this->model->mensaje($id);
            if (!$msg) {
                continue;
            }
            $idUsuario = $msg['IdUsuarioRemitente'] ?? null;
            try {
                $idExterno = $msg['Canal'] === 'EMAIL' ? $this->enviarCorreo($msg) : $this->enviarTelegram($msg);
                $this->model->marcarEnviado($id, $idExterno);
                Audit::log('MENSAJE_ENVIADO', 'Mensaje', (string) $id, ['canal' => $msg['Canal']], 'sistema', $idUsuario);
                $enviados++;
            } catch (\Throwable $e) {
                $permanente = $e instanceof MensajeriaException && $e->esPermanente();
                $definitivo = $permanente || (int) $msg['Intentos'] >= (int) $this->cfg['cola']['max_intentos'];
                $texto = $e instanceof \RuntimeException ? $e->getMessage() : 'Error interno al enviar.';
                $this->model->marcarFallo($id, $texto, $definitivo, (int) $this->cfg['cola']['espera_reintento_seg']);
                Logger::warning('Falla de envío de mensaje', ['id' => $id, 'canal' => $msg['Canal'], 'error' => $texto, 'definitivo' => $definitivo]);
                if ($definitivo) {
                    Audit::log('MENSAJE_FALLIDO', 'Mensaje', (string) $id, ['canal' => $msg['Canal'], 'motivo' => $texto], 'sistema', $idUsuario);
                    $fallidos++;
                }
            }
        }
        return ['enviados' => $enviados, 'fallidos' => $fallidos];
    }

    private function enviarCorreo(array $msg): string
    {
        $contacto = $this->model->contacto((int) $msg['IdContacto']);
        if (!$contacto || empty($contacto['Email'])) {
            throw new MensajeriaException('El contacto ya no tiene correo disponible.', 422, true);
        }

        $previos   = $this->model->idsExternosDeHilo((int) $msg['IdConversacion']);
        $asunto    = (string) ($msg['Asunto'] ?: '(sin asunto)');
        if ($previos && !preg_match('/^(re|rv):/i', $asunto)) {
            $asunto = 'Re: ' . $asunto;
        }
        $enRespuestaA = $previos ? end($previos) : null;
        $referencias  = $previos ? implode(' ', $previos) : null;

        $c = $this->cfg['email'];
        $smtp = new SmtpClient($c['smtp_host'], $c['smtp_port'], $c['usuario'], $c['password'], $c['remitente_nombre']);
        return $smtp->enviar($contacto['Email'], $asunto, (string) $msg['Cuerpo'], $enRespuestaA, $referencias);
    }

    private function enviarTelegram(array $msg): string
    {
        $contacto = $this->model->contacto((int) $msg['IdContacto']);
        if (!$contacto || empty($contacto['TelegramChatId'])) {
            throw new MensajeriaException('El contacto ya no tiene Telegram vinculado.', 422, true);
        }
        $id = $this->telegram()->enviarMensaje((int) $contacto['TelegramChatId'], (string) $msg['Cuerpo']);
        return 'tg:' . $id;
    }

    // ========================================================
    // RECEPCIÓN (la ejecuta el proceso en segundo plano)
    // ========================================================

    /**
     * Lee correos nuevos de INBOX. La primera vez solo fija la línea base
     * (no importa el historial del buzón).
     * @return int mensajes guardados
     */
    public function sincronizarCorreo(): int
    {
        if (empty($this->cfg['email']['habilitado'])) {
            return 0;
        }
        $c = $this->cfg['email'];
        $imap = new ImapClient($c['imap_host'], $c['imap_port'], $c['usuario'], $c['password']);

        try {
            $imap->conectar();
            $info   = $imap->seleccionarBandeja();
            $estado = $this->model->estadoSync('EMAIL');

            $validity = $info['uidvalidity'];
            $ultimo   = null;
            if ($estado && !empty($estado['UltimoValor']) && preg_match('/^(\d+):(\d+)$/', $estado['UltimoValor'], $m)
                && (int) $m[1] === $validity) {
                $ultimo = (int) $m[2];
            }

            if ($ultimo === null) {
                $base = max(0, $info['uidnext'] - 1);
                $this->model->guardarEstadoSync('EMAIL', "{$validity}:{$base}", null);
                Logger::info('Mensajería: línea base de correo fijada', ['uid' => $base]);
                return 0;
            }

            $guardados = 0;
            foreach ($imap->uidsNuevos($ultimo) as $uid) {
                $crudo = $imap->obtenerMensaje($uid); // si falla la red, se aborta y se reintenta el ciclo
                try {
                    if ($this->procesarCorreoEntrante(MimeMessage::parsear($crudo))) {
                        $guardados++;
                    }
                } catch (\Throwable $e) {
                    Logger::exception($e, ['origen' => __METHOD__, 'uid' => $uid]);
                }
                $ultimo = $uid;
                $this->model->guardarEstadoSync('EMAIL', "{$validity}:{$ultimo}", null);
            }
            $this->model->guardarEstadoSync('EMAIL', "{$validity}:{$ultimo}", null);
            return $guardados;
        } catch (\Throwable $e) {
            $this->model->guardarEstadoSync('EMAIL', null, $e instanceof \RuntimeException ? $e->getMessage() : 'Error interno.');
            throw $e;
        } finally {
            $imap->cerrar();
        }
    }

    private function procesarCorreoEntrante(MimeMessage $msg): bool
    {
        $contacto = $this->model->contactoPorEmail($msg->de);
        if (!$contacto) {
            $dominio = substr(strrchr($msg->de, '@') ?: '@?', 1);
            Logger::info('Mensajería: correo de remitente no registrado descartado', ['dominio' => $dominio]);
            return false;
        }

        $idContacto = (int) $contacto['IdContacto'];
        $ids = array_merge(MimeMessage::ids($msg->enRespuestaA), MimeMessage::ids($msg->referencias));
        $idConv = $this->model->conversacionPorIdsExternos($ids, $idContacto);

        if ($idConv === null) {
            $asunto = $this->normalizarAsunto($msg->asunto !== '' ? $msg->asunto : '(sin asunto)');
            $conv = $this->model->conversacionAbierta($idContacto, 'EMAIL', $asunto);
            $idConv = $conv ? (int) $conv['IdConversacion']
                : $this->model->crearConversacion($idContacto, 'EMAIL', $asunto, 'CONTACTO');
        }

        $cuerpo = $msg->cuerpo !== '' ? mb_substr($msg->cuerpo, 0, 20000) : '(sin texto)';
        $id = $this->model->guardarEntrante($idConv, $cuerpo, $msg->messageId !== '' ? $msg->messageId : null);
        if ($id === null) {
            return false;
        }
        Audit::log('MENSAJE_RECIBIDO', 'Mensaje', (string) $id, ['canal' => 'EMAIL', 'contacto' => $idContacto], 'sistema');
        return true;
    }

    /**
     * Consulta Telegram (long polling) y guarda lo recibido.
     * @return int mensajes guardados
     */
    public function sincronizarTelegram(?int $esperaSeg = null): int
    {
        if (empty($this->cfg['telegram']['habilitado'])) {
            return 0;
        }
        $esperaSeg ??= (int) $this->cfg['cola']['telegram_long_poll_seg'];

        try {
            $estado = $this->model->estadoSync('TELEGRAM');
            $offset = (int) ($estado['UltimoValor'] ?? 0);
            $tg = $this->telegram();

            $guardados = 0;
            foreach ($tg->obtenerActualizaciones($offset, $esperaSeg) as $u) {
                $offset = max($offset, (int) ($u['update_id'] ?? 0) + 1);
                try {
                    if ($this->procesarActualizacionTelegram($tg, $u['message'] ?? null)) {
                        $guardados++;
                    }
                } catch (\Throwable $e) {
                    Logger::exception($e, ['origen' => __METHOD__]);
                }
            }
            $this->model->guardarEstadoSync('TELEGRAM', (string) $offset, null);
            return $guardados;
        } catch (\Throwable $e) {
            $this->model->guardarEstadoSync('TELEGRAM', null, $e instanceof \RuntimeException ? $e->getMessage() : 'Error interno.');
            throw $e;
        }
    }

    private function procesarActualizacionTelegram(TelegramClient $tg, ?array $m): bool
    {
        if (!$m || ($m['chat']['type'] ?? '') !== 'private') {
            return false; // grupos y canales fuera de alcance
        }
        $chatId = (int) ($m['chat']['id'] ?? 0);
        $texto  = trim((string) ($m['text'] ?? ''));
        if ($chatId === 0 || $texto === '') {
            return false;
        }

        // /start <codigo>: vincula el chat con un contacto
        if (preg_match('#^/start(?:@\w+)?(?:\s+(\S+))?$#u', $texto, $mm)) {
            $codigo = $mm[1] ?? '';
            if ($codigo !== '' && preg_match('/^[A-Za-z0-9]{8,32}$/', $codigo)) {
                $c = $this->model->vincularTelegram(strtoupper($codigo), $chatId);
                if ($c) {
                    Audit::log('TELEGRAM_VINCULADO', 'Contacto', (string) $c['IdContacto'], null, 'sistema');
                    $tg->enviarMensaje($chatId, 'Listo, ' . $c['Nombre'] . ': tu Telegram quedó vinculado a ObraSync.');
                } else {
                    $tg->enviarMensaje($chatId, 'El código no es válido o venció. Pide uno nuevo.');
                }
            } else {
                $tg->enviarMensaje($chatId, 'Hola. Para vincular tu cuenta envía /start seguido del código que te entregaron.');
            }
            return false;
        }

        $contacto = $this->model->contactoPorChatId($chatId);
        if (!$contacto) {
            Logger::info('Mensajería: mensaje de Telegram de chat no registrado descartado');
            return false;
        }

        $idContacto = (int) $contacto['IdContacto'];
        $conv = $this->model->conversacionAbierta($idContacto, 'TELEGRAM');
        $idConv = $conv ? (int) $conv['IdConversacion'] : $this->model->crearConversacion($idContacto, 'TELEGRAM', null, 'CONTACTO');

        $id = $this->model->guardarEntrante($idConv, mb_substr($texto, 0, 4096), 'tg:' . (int) ($m['message_id'] ?? 0));
        if ($id === null) {
            return false;
        }
        Audit::log('MENSAJE_RECIBIDO', 'Mensaje', (string) $id, ['canal' => 'TELEGRAM', 'contacto' => $idContacto], 'sistema');
        return true;
    }

    // ========================================================
    // UTILIDADES
    // ========================================================

    private function limpiarAsunto(string $asunto): string
    {
        $asunto = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $asunto) ?? '');
        return mb_substr($asunto, 0, (int) $this->cfg['limites']['asunto_max']);
    }

    /** Quita prefijos "Re:", "RV:", "Fwd:" repetidos y espacios para comparar asuntos. */
    public function normalizarAsunto(string $asunto): string
    {
        $a = trim($asunto);
        do {
            $antes = $a;
            $a = trim(preg_replace('/^(re|rv|fwd|fw)\s*:\s*/i', '', $a) ?? $a);
        } while ($a !== $antes);
        return mb_substr($a, 0, 300);
    }
}
