<?php
/**
 * ObraSync - Cliente SMTP mínimo (sin dependencias)
 *
 * Envía correo de texto plano UTF-8 por SMTP con STARTTLS (587) o TLS directo
 * (465). Autenticación AUTH LOGIN (contraseña de aplicación de Gmail).
 * Valida el certificado del servidor.
 */

namespace App\Services;

class SmtpClient
{
    /** @var resource|null */
    private $socket = null;

    public function __construct(
        private string $host,
        private int $port,
        private string $usuario,
        private string $password,
        private string $nombreRemitente = 'ObraSync',
        private int $timeout = 20
    ) {
    }

    /**
     * Enviar un correo de texto plano.
     *
     * @return string Message-ID asignado (con corchetes angulares)
     * @throws \RuntimeException con mensaje sin datos sensibles
     */
    public function enviar(
        string $para,
        string $asunto,
        string $cuerpo,
        ?string $enRespuestaA = null,
        ?string $referencias = null,
        ?string $html = null,
        ?array $cabecerasExtra = null
    ): string {
        $para = self::limpiarCabecera($para);
        if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Dirección de destino inválida.');
        }
        $asunto = self::limpiarCabecera($asunto);

        $dominio   = substr(strrchr($this->usuario, '@') ?: '@localhost', 1);
        $messageId = '<' . bin2hex(random_bytes(12)) . '@' . $dominio . '>';

        $cab   = [];
        $cab[] = 'From: ' . self::codificarCabecera($this->nombreRemitente) . ' <' . self::limpiarCabecera($this->usuario) . '>';
        $cab[] = 'To: <' . $para . '>';
        $cab[] = 'Subject: ' . self::codificarCabecera($asunto);
        $cab[] = 'Date: ' . date('r');
        $cab[] = 'Message-ID: ' . $messageId;
        if ($enRespuestaA !== null && $enRespuestaA !== '') {
            $cab[] = 'In-Reply-To: ' . self::limpiarCabecera($enRespuestaA);
        }
        if ($referencias !== null && $referencias !== '') {
            $cab[] = 'References: ' . self::limpiarCabecera($referencias);
        }
        foreach ($cabecerasExtra ?? [] as $nombre => $valor) {
            $cab[] = self::limpiarCabecera((string) $nombre) . ': ' . self::limpiarCabecera((string) $valor);
        }
        $cab[] = 'MIME-Version: 1.0';
        $b64 = static fn(string $t): string => rtrim(chunk_split(base64_encode(str_replace(["\r\n", "\r"], "\n", $t)), 76, "\r\n"));
        if ($html !== null && $html !== '') {
            // multipart/alternative: texto plano primero, HTML al final (el cliente prefiere el último)
            $lim = '=_obrasync_' . bin2hex(random_bytes(8));
            $cab[] = 'Content-Type: multipart/alternative; boundary="' . $lim . '"';
            $cuerpoMime = '--' . $lim . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($cuerpo) . "\r\n"
                . '--' . $lim . "\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($html) . "\r\n"
                . '--' . $lim . '--';
        } else {
            $cab[] = 'Content-Type: text/plain; charset=UTF-8';
            $cab[] = 'Content-Transfer-Encoding: base64';
            $cuerpoMime = $b64($cuerpo);
        }
        $mensaje = implode("\r\n", $cab) . "\r\n\r\n" . $cuerpoMime . "\r\n";

        $this->conectar();
        try {
            $this->comando('MAIL FROM:<' . self::limpiarCabecera($this->usuario) . '>', [250]);
            $this->comando('RCPT TO:<' . $para . '>', [250, 251]);
            $this->comando('DATA', [354]);
            $this->escribir($mensaje . "\r\n.");
            $this->esperar([250]);
            $this->comando('QUIT', [221]);
        } finally {
            $this->cerrar();
        }

        return $messageId;
    }

    private function conectar(): void
    {
        $directo = $this->port === 465;
        $ctx = stream_context_create(['ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
            'peer_name'        => $this->host,
        ]]);

        $destino = ($directo ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $this->socket = @stream_socket_client($destino, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->socket) {
            throw new \RuntimeException('No se pudo conectar al servidor SMTP.');
        }
        stream_set_timeout($this->socket, $this->timeout);

        $this->esperar([220]);
        $this->comando('EHLO obrasync.local', [250]);

        if (!$directo) {
            $this->comando('STARTTLS', [220]);
            $ok = @stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
            if ($ok !== true) {
                $this->cerrar();
                throw new \RuntimeException('No se pudo establecer la conexión segura (TLS) con SMTP.');
            }
            $this->comando('EHLO obrasync.local', [250]);
        }

        $this->comando('AUTH LOGIN', [334]);
        $this->comando(base64_encode($this->usuario), [334], true);
        $this->comando(base64_encode($this->password), [235], true);
    }

    /** Enviar una línea y validar el código de respuesta. $oculto evita registrar el contenido. */
    private function comando(string $linea, array $esperados, bool $oculto = false): string
    {
        $this->escribir($linea);
        return $this->esperar($esperados);
    }

    private function escribir(string $datos): void
    {
        if (!$this->socket || @fwrite($this->socket, $datos . "\r\n") === false) {
            throw new \RuntimeException('Se perdió la conexión con el servidor SMTP.');
        }
    }

    /** Leer una respuesta (posiblemente multilínea) y validar su código. */
    private function esperar(array $esperados): string
    {
        $respuesta = '';
        while (true) {
            $linea = @fgets($this->socket, 1024);
            if ($linea === false) {
                throw new \RuntimeException('Tiempo de espera agotado en SMTP.');
            }
            $respuesta .= $linea;
            if (strlen($linea) < 4 || $linea[3] !== '-') {
                break;
            }
        }

        $codigo = (int) substr($respuesta, 0, 3);
        if (!in_array($codigo, $esperados, true)) {
            // Mensaje genérico: la respuesta cruda puede incluir datos de la cuenta.
            throw new \RuntimeException('El servidor SMTP rechazó la operación (código ' . $codigo . ').');
        }
        return $respuesta;
    }

    private function cerrar(): void
    {
        if ($this->socket) {
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    /** Elimina saltos de línea y caracteres de control (anti inyección de cabeceras). */
    public static function limpiarCabecera(string $valor): string
    {
        return trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $valor) ?? '');
    }

    /** Codifica una cabecera con caracteres no ASCII según RFC 2047. */
    public static function codificarCabecera(string $valor): string
    {
        $valor = self::limpiarCabecera($valor);
        if (preg_match('/^[\x20-\x7E]*$/', $valor)) {
            return $valor;
        }
        // mb_encode_mimeheader parte la cabecera en palabras codificadas de <= 75 caracteres
        return mb_encode_mimeheader($valor, 'UTF-8', 'B', "\r\n");
    }
}
