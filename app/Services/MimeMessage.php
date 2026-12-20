<?php
/**
 * ObraSync - Lector mínimo de mensajes MIME (RFC 5322)
 *
 * Extrae de un correo crudo: remitente, destinatarios, Message-ID, In-Reply-To, References,
 * asunto y el cuerpo en TEXTO PLANO (si solo hay HTML, se reduce a texto).
 * Los adjuntos solo se leen si son PDF o imagen (PNG, JPG, WEBP), con tope de cantidad y tamaño
 * y verificando su contenido real. No ejecuta ni conserva HTML.
 */

namespace App\Services;

class MimeMessage
{
    public string $de = '';
    public string $messageId = '';
    public string $enRespuestaA = '';
    public string $referencias = '';
    public string $asunto = '';
    public string $cuerpo = '';
    /** @var string[] correos de Para / Cc (minúsculas) */
    public array $para = [];
    public array $cc = [];
    /** Cabecera Authentication-Results del servidor receptor (la primera, la que agregó el propio servidor), en minúsculas */
    public string $autenticacion = '';
    /** Respuesta automática o correo masivo (no se contesta ni se procesa como orden) */
    public bool $automatico = false;
    /** @var array<int,array{nombre:string,mime:string,datos:string}> PDF e imágenes (bytes) */
    public array $adjuntos = [];
    /** @var string[] adjuntos que no se leerán, con el motivo (para avisarle al remitente) */
    public array $omitidos = [];

    public const MAX_ADJUNTOS = 3;
    public const MAX_BYTES_ADJUNTO = 4_000_000;

    public static function parsear(string $crudo): self
    {
        $m = new self();
        [$cabRaw, $cuerpoRaw] = self::separar($crudo);
        $cab = self::cabeceras($cabRaw);

        $m->de           = self::extraerEmail($cab['from'] ?? '');
        $m->messageId    = self::primerId($cab['message-id'] ?? '');
        $m->enRespuestaA = self::primerId($cab['in-reply-to'] ?? '');
        $m->referencias  = trim($cab['references'] ?? '');
        $m->asunto       = self::decodificarCabecera($cab['subject'] ?? '');

        $texto = self::textoDeParte($cab, $cuerpoRaw);
        $m->cuerpo = preg_replace('~(/o/(?:(?:proveedor|recepcion)/gestion|despacho/iniciar))#[a-f0-9]{64}~i', '$1', self::sinCita($texto));

        $m->para = self::direcciones($cab['to'] ?? '');
        $m->cc = self::direcciones($cab['cc'] ?? '');
        $m->autenticacion = strtolower($cab['authentication-results'] ?? '');
        $auto = strtolower(trim($cab['auto-submitted'] ?? ''));
        $m->automatico = ($auto !== '' && $auto !== 'no')
            || in_array(strtolower(trim($cab['precedence'] ?? '')), ['bulk', 'junk', 'list', 'auto_reply'], true)
            || isset($cab['x-autoreply']) || isset($cab['x-autorespond']);
        self::adjuntos($cab, $cuerpoRaw, $m->adjuntos, $m->omitidos);
        return $m;
    }

    /** @return string[] correos válidos de una cabecera Para/Cc, en minúsculas y sin repetir */
    private static function direcciones(string $valor): array
    {
        preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $valor, $m);
        return array_values(array_unique(array_map('strtolower', $m[0] ?? [])));
    }

    /** Recorre las partes y junta los PDF e imágenes permitidos (con tope de cantidad y tamaño). */
    private static function adjuntos(array $cab, string $cuerpo, array &$salida, array &$omitidos, int $nivel = 0): void
    {
        if ($nivel > 6) {
            return;
        }
        $tipoCompleto = $cab['content-type'] ?? 'text/plain';
        $tipo = strtolower(trim(explode(';', $tipoCompleto)[0]));

        if (str_starts_with($tipo, 'multipart/')) {
            if (!preg_match('/boundary="?([^";\s]+)"?/i', $tipoCompleto, $mm)) {
                return;
            }
            $partes = explode('--' . $mm[1], $cuerpo);
            array_shift($partes);
            foreach ($partes as $parte) {
                $parte = ltrim($parte, "\n");
                if (str_starts_with($parte, '--')) {
                    break;
                }
                [$pCabRaw, $pCuerpo] = self::separar($parte);
                self::adjuntos(self::cabeceras($pCabRaw), $pCuerpo, $salida, $omitidos, $nivel + 1);
            }
            return;
        }

        $nombre = 'adjunto';
        if (preg_match('/(?:filename|name)\*?="?([^";]+)"?/i', ($cab['content-disposition'] ?? '') . ';' . $tipoCompleto, $nm)) {
            $nombre = self::decodificarCabecera($nm[1]);
        }
        $nombre = mb_substr(preg_replace('/[^\p{L}\p{N} ._\-]/u', '', $nombre) ?? 'adjunto', 0, 80) ?: 'adjunto';
        if (!in_array($tipo, ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'], true)) {
            if ($nombre !== 'adjunto' && stripos($cab['content-disposition'] ?? '', 'attachment') !== false) {
                $omitidos[] = "{$nombre} (formato no admitido: solo PDF, PNG, JPG o WEBP)";
            }
            return;
        }
        if (count($salida) >= self::MAX_ADJUNTOS) {
            $omitidos[] = "{$nombre} (se leen como máximo " . self::MAX_ADJUNTOS . ' adjuntos)';
            return;
        }
        $cte = strtolower(trim($cab['content-transfer-encoding'] ?? '7bit'));
        if ($cte === 'base64') {
            // Un base64 cortado (correo truncado) tiene un largo que no es múltiplo de 4: el adjunto está incompleto
            if (strlen(preg_replace('/[^A-Za-z0-9+\/=]/', '', $cuerpo) ?? '') % 4 !== 0) {
                $omitidos[] = "{$nombre} (llegó incompleto)";
                return;
            }
        }
        $datos = match ($cte) {
            'base64' => (string) base64_decode(preg_replace('/\s+/', '', $cuerpo) ?? '', false),
            'quoted-printable' => quoted_printable_decode($cuerpo),
            default => $cuerpo,
        };
        if ($datos === '' || strlen($datos) > self::MAX_BYTES_ADJUNTO) {
            $omitidos[] = $datos === '' ? "{$nombre} (vacío)" : "{$nombre} (pesa más de " . (self::MAX_BYTES_ADJUNTO / 1_000_000) . ' MB)';
            return;
        }
        // El tipo declarado no basta: se verifica el contenido real
        $real = match (true) {
            str_starts_with($datos, '%PDF-') => 'application/pdf',
            str_starts_with($datos, "\x89PNG\r\n\x1a\n") => 'image/png',
            str_starts_with($datos, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($datos, 'RIFF') && substr($datos, 8, 4) === 'WEBP' => 'image/webp',
            default => null,
        };
        if ($real === null || $real !== $tipo) {
            $omitidos[] = "{$nombre} (el contenido no corresponde a un archivo {$tipo} válido)";
            return;
        }
        if ($real === 'application/pdf' && !str_contains(substr($datos, -2048), '%%EOF')) {
            $omitidos[] = "{$nombre} (PDF cortado o dañado)";
            return;
        }
        $salida[] = ['nombre' => $nombre, 'mime' => $tipo, 'datos' => $datos];
    }

    /** @return array{0:string,1:string} cabeceras y cuerpo */
    private static function separar(string $crudo): array
    {
        $crudo = str_replace("\r\n", "\n", $crudo);
        $pos = strpos($crudo, "\n\n");
        if ($pos === false) {
            return [$crudo, ''];
        }
        return [substr($crudo, 0, $pos), substr($crudo, $pos + 2)];
    }

    /** @return array<string,string> nombre en minúsculas => valor (cabeceras plegadas unidas) */
    private static function cabeceras(string $raw): array
    {
        $raw = preg_replace("/\n[ \t]+/", ' ', $raw) ?? $raw;
        $res = [];
        foreach (explode("\n", $raw) as $linea) {
            $p = strpos($linea, ':');
            if ($p === false) {
                continue;
            }
            $nombre = strtolower(trim(substr($linea, 0, $p)));
            if (!isset($res[$nombre])) {
                $res[$nombre] = trim(substr($linea, $p + 1));
            }
        }
        return $res;
    }

    private static function textoDeParte(array $cab, string $cuerpo): string
    {
        $tipo = strtolower($cab['content-type'] ?? 'text/plain');

        if (str_starts_with($tipo, 'multipart/')) {
            if (!preg_match('/boundary="?([^";\s]+)"?/i', $cab['content-type'] ?? '', $mm)) {
                return '';
            }
            $partes = explode('--' . $mm[1], $cuerpo);
            array_shift($partes);
            $plano = null;
            $html  = null;
            foreach ($partes as $parte) {
                $parte = ltrim($parte, "\n");
                if (str_starts_with($parte, '--')) {
                    break;
                }
                [$pCabRaw, $pCuerpo] = self::separar($parte);
                $pCab = self::cabeceras($pCabRaw);
                $pTipo = strtolower($pCab['content-type'] ?? 'text/plain');
                $disp  = strtolower($pCab['content-disposition'] ?? '');
                if (str_contains($disp, 'attachment')) {
                    continue;
                }
                if (str_starts_with($pTipo, 'multipart/')) {
                    $t = self::textoDeParte($pCab, $pCuerpo);
                    if ($t !== '' && $plano === null) {
                        $plano = $t;
                    }
                } elseif (str_starts_with($pTipo, 'text/plain') && $plano === null) {
                    $plano = self::decodificarCuerpo($pCab, $pCuerpo);
                } elseif (str_starts_with($pTipo, 'text/html') && $html === null) {
                    $html = self::htmlATexto(self::decodificarCuerpo($pCab, $pCuerpo));
                }
            }
            return $plano ?? $html ?? '';
        }

        $texto = self::decodificarCuerpo($cab, $cuerpo);
        return str_starts_with($tipo, 'text/html') ? self::htmlATexto($texto) : $texto;
    }

    private static function decodificarCuerpo(array $cab, string $cuerpo): string
    {
        $cte = strtolower(trim($cab['content-transfer-encoding'] ?? '7bit'));
        if ($cte === 'base64') {
            $cuerpo = (string) base64_decode(preg_replace('/\s+/', '', $cuerpo) ?? '', false);
        } elseif ($cte === 'quoted-printable') {
            $cuerpo = quoted_printable_decode($cuerpo);
        }

        $charset = 'UTF-8';
        if (preg_match('/charset="?([\w\-]+)"?/i', $cab['content-type'] ?? '', $c)) {
            $charset = strtoupper($c[1]);
        }
        if ($charset !== 'UTF-8' && $charset !== 'US-ASCII') {
            $conv = @mb_convert_encoding($cuerpo, 'UTF-8', $charset);
            if ($conv !== false) {
                $cuerpo = $conv;
            }
        }
        return mb_check_encoding($cuerpo, 'UTF-8') ? $cuerpo : mb_convert_encoding($cuerpo, 'UTF-8', 'ISO-8859-1');
    }

    private static function htmlATexto(string $html): string
    {
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<br\s*/?>|</p>|</div>|</tr>|</li>#i', "\n", $html) ?? $html;
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Quita la cita del mensaje anterior ("El ... escribió:", líneas con ">") y espacios sobrantes. */
    private static function sinCita(string $texto): string
    {
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $lineas = explode("\n", $texto);
        $salida = [];
        foreach ($lineas as $i => $linea) {
            $l = trim($linea);
            if (preg_match('/^(El|On)\b.{0,200}\b(escribió|wrote):?\s*$/iu', $l)
                || preg_match('/^-{2,}\s*(Original Message|Mensaje original)/iu', $l)
                || preg_match('/^(De|From):\s.+/iu', $l) && isset($lineas[$i + 1]) && preg_match('/^(Enviado|Sent|Date|Fecha):/iu', trim($lineas[$i + 1]))) {
                break;
            }
            if (str_starts_with($l, '>')) {
                continue;
            }
            $salida[] = rtrim($linea);
        }
        $res = trim(implode("\n", $salida));
        return trim(preg_replace("/\n{3,}/", "\n\n", $res) ?? $res);
    }

    private static function extraerEmail(string $from): string
    {
        $from = self::decodificarCabecera($from);
        if (preg_match('/<([^>]+)>/', $from, $m)) {
            return strtolower(trim($m[1]));
        }
        return strtolower(trim($from));
    }

    private static function primerId(string $valor): string
    {
        return preg_match('/<[^>]+>/', $valor, $m) ? $m[0] : '';
    }

    public static function decodificarCabecera(string $valor): string
    {
        if ($valor === '') {
            return '';
        }
        $dec = @iconv_mime_decode($valor, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        return trim($dec !== false ? $dec : $valor);
    }

    /** Lista de Message-ID encontrados en una cabecera In-Reply-To / References. */
    public static function ids(string $valor): array
    {
        preg_match_all('/<[^>]+>/', $valor, $m);
        return $m[0] ?? [];
    }
}
