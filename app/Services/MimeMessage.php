<?php
/**
 * ObraSync - Lector mínimo de mensajes MIME (RFC 5322)
 *
 * Extrae de un correo crudo: remitente, Message-ID, In-Reply-To, References,
 * asunto y el cuerpo en TEXTO PLANO (si solo hay HTML, se reduce a texto).
 * Ignora adjuntos. No ejecuta ni conserva HTML.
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
        $m->cuerpo = self::sinCita($texto);
        return $m;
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
