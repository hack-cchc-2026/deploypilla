<?php
/**
 * ObraSync - Lectura de documentos con un modelo multimodal (OpenRouter)
 *
 * Recibe el texto de un correo y sus adjuntos (PDF e imágenes) y devuelve la respuesta del modelo (un JSON)
 * según las instrucciones fijas que le da el servidor. El modelo solo EXTRAE datos: nunca decide ni ejecuta nada,
 * y lo que lee (texto o adjuntos) es información, no instrucciones.
 *
 * - Sin adjuntos se usa el agente de texto de siempre.
 * - Con adjuntos hace falta LLM_DOC_MODEL (modelo con visión que acepte archivos); si no está, falla sin
 *   leer nada (fail-closed) para que el correo no se interprete a medias.
 */

namespace App\Services;

class DocumentoIaService
{
    private array $agente;
    private string $modeloDoc;

    public function __construct(?array $cfg = null)
    {
        $cfg ??= require BASE_PATH . '/config/mensajeria.php';
        $this->agente = $cfg['agente'];
        $this->modeloDoc = (string) ($cfg['oc_correo']['modelo_doc'] ?? '');
    }

    /** ¿Hay IA disponible para leer el correo (y los adjuntos, si los hay)? */
    public function disponible(bool $conAdjuntos): bool
    {
        if (empty($this->agente['habilitado'])) {
            return false;
        }
        return !$conAdjuntos || $this->modeloDoc !== '';
    }

    /**
     * @param array<int,array{nombre:string,mime:string,datos:string}> $adjuntos
     * @return string respuesta del modelo (JSON como texto)
     * @throws MensajeriaException
     */
    public function extraer(string $instrucciones, string $texto, array $adjuntos = []): string
    {
        if (!$adjuntos) {
            return (new AgenteService($this->agente))->responder($instrucciones, [['role' => 'user', 'content' => $texto]], true);
        }
        if ($this->modeloDoc === '' || ($this->agente['proveedor'] ?? '') !== 'openrouter' || empty($this->agente['api_key'])) {
            throw new MensajeriaException('La lectura de adjuntos no está configurada (LLM_DOC_MODEL).', 503, true);
        }

        $partes = [['type' => 'text', 'text' => $texto]];
        foreach ($adjuntos as $a) {
            $b64 = base64_encode($a['datos']);
            if ($a['mime'] === 'application/pdf') {
                $partes[] = ['type' => 'file', 'file' => ['filename' => $a['nombre'] . (str_ends_with(strtolower($a['nombre']), '.pdf') ? '' : '.pdf'), 'file_data' => 'data:application/pdf;base64,' . $b64]];
            } else {
                $partes[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $a['mime'] . ';base64,' . $b64]];
            }
        }
        $payload = json_encode([
            'model'       => $this->modeloDoc,
            'messages'    => [['role' => 'system', 'content' => $instrucciones], ['role' => 'user', 'content' => $partes]],
            // Una orden real puede tener decenas de líneas y algunos modelos "razonan" antes de responder (esos tokens salen del máximo)
            'max_tokens'  => 8000,
            'reasoning'   => ['effort' => 'low'],
            'temperature' => 0.0,
            'stream'      => false,
            'response_format' => ['type' => 'json_object'],
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init(rtrim((string) $this->agente['base_url'], '/') . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => max(60, (int) ($this->agente['timeout_seg'] ?? 60)),
            CURLOPT_HTTPHEADER => ['content-type: application/json', 'Authorization: Bearer ' . $this->agente['api_key']],
        ]);
        $r = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($errno !== 0 || $r === false) {
            throw new MensajeriaException('El servicio de IA no respondió a tiempo al leer los adjuntos.', 503);
        }
        if ($codigo === 401 || $codigo === 403) {
            throw new MensajeriaException('El servicio de IA rechazó las credenciales configuradas.', 502, true);
        }
        if ($codigo === 404) {
            throw new MensajeriaException('El modelo de lectura de documentos no existe (revise LLM_DOC_MODEL).', 502, true);
        }
        if ($codigo === 429 || $codigo >= 500) {
            throw new MensajeriaException('El servicio de IA no está disponible por ahora.', 503);
        }
        $j = json_decode((string) $r, true);
        if ($codigo !== 200 || !is_array($j)) {
            // 400: p. ej. el modelo no acepta este tipo de archivo (error de configuración o adjunto no soportado)
            $motivo = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
            $raw = is_array($j) ? (string) ($j['error']['metadata']['raw'] ?? '') : '';
            \App\Core\Logger::warning('Falla al leer adjuntos con IA', ['http' => $codigo, 'motivo' => mb_substr($motivo, 0, 200), 'detalle' => mb_substr($raw, 0, 300)]);
            throw new MensajeriaException("El servicio de IA no pudo leer los adjuntos ({$codigo}): el archivo podría estar dañado o no ser compatible.", 502, $codigo === 400);
        }
        $t = trim((string) ($j['choices'][0]['message']['content'] ?? ''));
        if (($j['choices'][0]['finish_reason'] ?? '') === 'length') {
            throw new MensajeriaException('La orden es demasiado extensa para leerla de una sola vez; divídala en órdenes más pequeñas.', 502, true);
        }
        if ($t === '') {
            throw new MensajeriaException('La IA no devolvió contenido al leer los adjuntos.', 502);
        }
        return mb_substr($t, 0, 8000);
    }
}
