<?php
/**
 * ObraSync - Cliente IMAP mínimo (sin extensión imap ni dependencias)
 *
 * Solo lo necesario para leer correos nuevos de INBOX: LOGIN, SELECT,
 * UID SEARCH y UID FETCH (con PEEK, no marca como leído). TLS directo (993)
 * con validación del certificado.
 */

namespace App\Services;

class ImapClient
{
    /** @var resource|null */
    private $socket = null;
    private int $tag = 0;

    public function __construct(
        private string $host,
        private int $port,
        private string $usuario,
        private string $password,
        private int $timeout = 20
    ) {
    }

    public function conectar(): void
    {
        $ctx = stream_context_create(['ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
            'peer_name'        => $this->host,
        ]]);
        $this->socket = @stream_socket_client(
            'ssl://' . $this->host . ':' . $this->port,
            $errno,
            $errstr,
            $this->timeout,
            STREAM_CLIENT_CONNECT,
            $ctx
        );
        if (!$this->socket) {
            throw new \RuntimeException('No se pudo conectar al servidor IMAP.');
        }
        stream_set_timeout($this->socket, $this->timeout);

        $saludo = fgets($this->socket, 2048);
        if ($saludo === false || !str_starts_with($saludo, '* OK')) {
            $this->cerrar();
            throw new \RuntimeException('El servidor IMAP no respondió correctamente.');
        }

        $resp = $this->comando('LOGIN ' . $this->entrecomillar($this->usuario) . ' ' . $this->entrecomillar($this->password));
        if (!$resp['ok']) {
            $this->cerrar();
            throw new \RuntimeException('Autenticación IMAP rechazada (revise MAIL_USER y MAIL_APP_PASSWORD).');
        }
    }

    /**
     * Seleccionar INBOX.
     * @return array{uidvalidity:int, uidnext:int}
     */
    public function seleccionarBandeja(): array
    {
        $resp = $this->comando('SELECT INBOX');
        if (!$resp['ok']) {
            throw new \RuntimeException('No se pudo abrir la bandeja de entrada.');
        }
        preg_match('/UIDVALIDITY (\d+)/', $resp['datos'], $v);
        preg_match('/UIDNEXT (\d+)/', $resp['datos'], $n);
        return [
            'uidvalidity' => (int) ($v[1] ?? 0),
            'uidnext'     => (int) ($n[1] ?? 1),
        ];
    }

    /**
     * UIDs mayores a $ultimoUid, en orden ascendente.
     * @return int[]
     */
    public function uidsNuevos(int $ultimoUid): array
    {
        $resp = $this->comando('UID SEARCH UID ' . ($ultimoUid + 1) . ':*');
        if (!$resp['ok']) {
            throw new \RuntimeException('Falló la búsqueda de correos nuevos.');
        }
        if (!preg_match('/^\* SEARCH([\d ]*)\r?$/m', $resp['datos'], $m)) {
            return [];
        }
        $uids = array_map('intval', preg_split('/\s+/', trim($m[1])) ?: []);
        // "UID n:*" siempre devuelve al menos el último mensaje aunque sea anterior a n
        $uids = array_values(array_filter($uids, fn(int $u) => $u > $ultimoUid));
        sort($uids);
        return $uids;
    }

    /**
     * Descarga el mensaje crudo (máx. 12 MB) sin marcarlo como leído. Alcanza para 3 adjuntos de hasta 4 MB; si el
     * correo es más grande llega cortado y los adjuntos incompletos se descartan al leerlos (MimeMessage).
     */
    public function obtenerMensaje(int $uid): string
    {
        $resp = $this->comando("UID FETCH {$uid} (UID BODY.PEEK[]<0.12582912>)");
        if (!$resp['ok'] || !preg_match('/\{(\d+)\}\r\n/', $resp['datos'], $m, PREG_OFFSET_CAPTURE)) {
            throw new \RuntimeException('No se pudo leer el correo.');
        }
        $inicio = $m[0][1] + strlen($m[0][0]);
        return substr($resp['datos'], $inicio, (int) $m[1][0]);
    }

    public function cerrar(): void
    {
        if ($this->socket) {
            @fwrite($this->socket, 'A' . (++$this->tag) . " LOGOUT\r\n");
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    /**
     * Ejecutar un comando y reunir la respuesta hasta la línea etiquetada.
     * Respeta los literales {N} que usa IMAP para cuerpos de mensaje.
     *
     * @return array{ok:bool, datos:string}
     */
    private function comando(string $cmd): array
    {
        $tag = 'A' . (++$this->tag);
        if (!$this->socket || @fwrite($this->socket, $tag . ' ' . $cmd . "\r\n") === false) {
            throw new \RuntimeException('Se perdió la conexión con el servidor IMAP.');
        }

        $datos = '';
        while (true) {
            $linea = fgets($this->socket, 8192);
            if ($linea === false) {
                throw new \RuntimeException('Tiempo de espera agotado en IMAP.');
            }

            if (str_starts_with($linea, $tag . ' ')) {
                return ['ok' => str_starts_with($linea, $tag . ' OK'), 'datos' => $datos];
            }

            $datos .= $linea;

            if (preg_match('/\{(\d+)\}\r?\n$/', $linea, $m)) {
                $falta = (int) $m[1];
                while ($falta > 0) {
                    $trozo = fread($this->socket, min($falta, 8192));
                    if ($trozo === false || $trozo === '') {
                        throw new \RuntimeException('Respuesta IMAP incompleta.');
                    }
                    $datos .= $trozo;
                    $falta -= strlen($trozo);
                }
            }
        }
    }

    private function entrecomillar(string $valor): string
    {
        if (preg_match('/[\r\n\x00]/', $valor)) {
            throw new \RuntimeException('Credencial IMAP inválida.');
        }
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $valor) . '"';
    }
}
