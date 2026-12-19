<?php
/**
 * ObraSync - Cliente de la API de bots de Telegram (curl, sin dependencias)
 *
 * El token nunca se incluye en mensajes de error ni en logs.
 */

namespace App\Services;

class TelegramClient
{
    public function __construct(private string $token)
    {
    }

    /**
     * Enviar un mensaje de texto.
     * @return int message_id asignado por Telegram
     */
    public function enviarMensaje(int $chatId, string $texto): int
    {
        $r = $this->llamar('sendMessage', [
            'chat_id' => $chatId,
            'text'    => $texto,
        ], 20);
        return (int) ($r['message_id'] ?? 0);
    }

    /**
     * Consultar mensajes nuevos (long polling).
     * @return array<int,array> updates
     */
    public function obtenerActualizaciones(int $offset, int $esperaSeg): array
    {
        $r = $this->llamar('getUpdates', [
            'offset'          => $offset,
            'timeout'         => $esperaSeg,
            'allowed_updates' => ['message'],
        ], $esperaSeg + 10);
        return is_array($r) ? $r : [];
    }

    /** Datos del bot (para mostrar su @usuario en la pantalla). */
    public function obtenerBot(): array
    {
        $r = $this->llamar('getMe', [], 10);
        return is_array($r) ? $r : [];
    }

    /**
     * @return mixed campo `result` de la respuesta
     * @throws \RuntimeException con mensaje sin el token
     */
    private function llamar(string $metodo, array $params, int $timeout): mixed
    {
        $ch = curl_init('https://api.telegram.org/bot' . $this->token . '/' . $metodo);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $cuerpo = curl_exec($ch);
        // Reintentar solo si no hubo conexión. Un timeout podría duplicar un envío.
        if (in_array(curl_errno($ch), [CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST], true)) {
            usleep(500000);
            $cuerpo = curl_exec($ch);
        }
        $errno  = curl_errno($ch);
        $http   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($cuerpo === false || $errno !== 0) {
            throw new \RuntimeException('No se pudo conectar con Telegram.');
        }

        $json = json_decode((string) $cuerpo, true);
        if (!is_array($json) || empty($json['ok'])) {
            $desc = is_array($json) ? (string) ($json['description'] ?? '') : '';
            $desc = str_replace($this->token, '***', $desc);
            throw new \RuntimeException('Telegram rechazó la solicitud (HTTP ' . $http . ')' . ($desc !== '' ? ': ' . mb_substr($desc, 0, 120) : '') . '.');
        }
        return $json['result'] ?? null;
    }
}
