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
            'WEB'      => true,
            'AGENTE'   => (bool) $this->cfg['agente']['habilitado'],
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
        string $etiquetaUsuario = 'SYSTEM',
        ?string $html = null
    ): array {
        $canal = strtoupper(trim($canal));
        if (!in_array($canal, ['EMAIL', 'TELEGRAM', 'WEB'], true)) {
            throw new MensajeriaException('Canal inválido. Use EMAIL, TELEGRAM o WEB.');
        }
        $soloCola = $canal === 'EMAIL' && $html !== null && getenv('PROVEEDOR_COLA_EMAIL') === '1';
        if (!$soloCola && empty($this->canalesHabilitados()[$canal])) {
            throw new MensajeriaException('El canal ' . $canal . ' no está configurado en el servidor.', 409);
        }

        $cuerpo = trim($cuerpo);
        if ($cuerpo === '') {
            throw new MensajeriaException('El mensaje no puede estar vacío.');
        }
        $max = in_array($canal, ['TELEGRAM', 'WEB'], true) ? min(4000, $this->cfg['limites']['cuerpo_max']) : $this->cfg['limites']['cuerpo_max'];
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
        if ($canal === 'WEB' && empty($contacto['IdUsuario'])) {
            throw new MensajeriaException('El contacto no tiene una cuenta del portal vinculada.');
        }
        if ($canal === 'TELEGRAM' && empty($contacto['TelegramChatId'])) {
            throw new MensajeriaException('El contacto aún no vinculó su Telegram. Genere un código de vínculo.');
        }

        if ($idUsuario !== null
            && $this->model->enviosRecientesDeUsuario($idUsuario) >= $this->cfg['limites']['envios_por_minuto_usuario']) {
            throw new MensajeriaException('Demasiados envíos en el último minuto. Intente de nuevo en unos segundos.', 429);
        }

        $asunto = $asunto !== null ? $this->limpiarAsunto($asunto) : null;

        if ($canal === 'WEB') {
            return $this->enviarWeb($idContacto, $cuerpo, $idConversacion, $remitenteTipo, $idUsuario, $etiquetaUsuario);
        }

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

        $idMensaje = $this->model->encolarSaliente($idConversacion, $cuerpo, $remitenteTipo, $idUsuario, $etiquetaUsuario, $html);
        $this->model->tocarConversacion($idConversacion);

        Audit::log('MENSAJE_ENCOLADO', 'Mensaje', (string) $idMensaje, [
            'canal'    => $canal,
            'contacto' => $idContacto,
            'remitente' => $remitenteTipo,
        ], null, $idUsuario);

        return ['idMensaje' => $idMensaje, 'idConversacion' => $idConversacion];
    }

    public function avisarRecepcion(int $enlace, array $pedido): int
    {
        if (!$this->canalesHabilitados()['EMAIL']) {
            throw new MensajeriaException('Correo no configurado.', 409);
        }
        $proveedor = $pedido['ProveedorOrganizacion'] ?: $pedido['ProveedorNombre'];
        $chofer = $pedido['Transportista'] ?: 'Sin informar';
        $desde = self::horaEntrega($pedido['VentanaDesde']);
        $hasta = self::horaEntrega($pedido['VentanaHasta']);
        $texto = "Despacho en camino: {$pedido['NumeroOC']}\nObra: {$pedido['ObraNombre']}\n"
            . "Proveedor: {$proveedor}\nTransportista: {$chofer}\nVentana de entrega: {$desde} a {$hasta}";
        return $this->model->encolarRecepcion($enlace, $texto);
    }

    public function avisarGestion(array $pedido, string $asunto, string $texto): array
    {
        if (!$this->canalesHabilitados()['EMAIL'] && getenv('PROVEEDOR_COLA_EMAIL') !== '1') {
            throw new MensajeriaException('Correo no configurado.', 409);
        }
        $pedidos = new PedidosService();
        return $pedidos->model()->db()->transaction(function () use ($pedido, $asunto, $texto, $pedidos) {
            $url = (new ProveedorEnlaceService($pedidos))->emitir($pedido);
            $horas = (int) $pedidos->config()['enlace_horas'];
            $texto .= "\nConfirme cada etapa hasta entregar la carga al transportista. El enlace privado dura {$horas} horas.";
            $esc = static fn($s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<!doctype html><html lang="es"><body style="font:16px/1.5 sans-serif;color:#132f47;padding:24px">'
                . '<h2>ObraSync</h2><p>' . nl2br($esc($texto)) . '</p>'
                . '<a data-gestion="proveedor" href="' . $esc($url) . '" style="display:inline-block;padding:14px 24px;'
                . 'border-radius:8px;background:#1456bc;color:white;text-decoration:none;font-weight:bold">Gestionar pedido</a>'
                . '<p>No reenvíe este correo. Al entregar la carga, muestre solo el QR al transportista.</p></body></html>';
            $aviso = $this->enviar((int) $pedido['IdProveedor'], 'EMAIL', $texto, $asunto, null, 'AGENTE', null, 'SISTEMA', $html);
            $this->model->vincularAvisoProveedor($aviso['idMensaje'], hash('sha256', parse_url($url, PHP_URL_FRAGMENT)));
            return $aviso;
        });
    }

    // ========================================================
    // CONSULTAS DE SEGUIMIENTO (prototipo)
    // ========================================================

    /** @return array<string,string> código => pregunta */
    public function catalogoPreguntas(): array
    {
        return $this->cfg['seguimiento']['preguntas'];
    }

    /**
     * Envía al proveedor un correo con preguntas sobre un pedido y un botón de confirmación.
     *
     * @param string[] $preguntas códigos del catálogo
     * @return array{idConsulta:int, idMensaje:int, idConversacion:int}
     * @throws MensajeriaException
     */
    public function crearConsultaSeguimiento(int $idContacto, string $referencia, array $preguntas, ?string $nota, ?string $idUsuario, string $etiqueta): array
    {
        if (empty($this->canalesHabilitados()['EMAIL'])) {
            throw new MensajeriaException('El canal EMAIL no está configurado en el servidor.', 409);
        }
        $contacto = $this->model->contacto($idContacto);
        if (!$contacto) {
            throw new MensajeriaException('El contacto no existe o está dado de baja.', 404);
        }
        if (empty($contacto['Email'])) {
            throw new MensajeriaException('El contacto no tiene correo registrado.');
        }
        $referencia = trim(preg_replace('/\s+/u', ' ', $referencia) ?? '');
        if ($referencia === '' || mb_strlen($referencia) > 100) {
            throw new MensajeriaException('Indique la referencia del pedido (máximo 100 caracteres).');
        }
        $catalogo = $this->catalogoPreguntas();
        $preguntas = array_values(array_unique(array_map('strval', $preguntas)));
        if (array_diff($preguntas, array_keys($catalogo))) {
            throw new MensajeriaException('Hay preguntas que no existen en el catálogo.');
        }
        // orden estable del catálogo
        $preguntas = array_values(array_filter(array_keys($catalogo), fn($c) => in_array($c, $preguntas, true)));
        if (!$preguntas) {
            throw new MensajeriaException('Elija al menos una pregunta válida.');
        }
        $nota = $nota !== null ? trim($nota) : null;
        if ($nota !== null && mb_strlen($nota) > 500) {
            throw new MensajeriaException('La nota supera los 500 caracteres.');
        }
        if ($nota === '') {
            $nota = null;
        }
        if ($idUsuario !== null
            && $this->model->enviosRecientesDeUsuario($idUsuario) >= $this->cfg['limites']['envios_por_minuto_usuario']) {
            throw new MensajeriaException('Demasiados envíos en el último minuto. Intente de nuevo en unos segundos.', 429);
        }

        $token = bin2hex(random_bytes(32));
        $enlace = $this->cfg['seguimiento']['url_base'] . '/seguimiento/confirmar?t=' . $token;
        $dias = (int) $this->cfg['seguimiento']['vigencia_dias'];

        $asunto = $this->limpiarAsunto('Consulta de seguimiento - Pedido ' . $referencia);
        $norm = $this->normalizarAsunto($asunto);
        $conv = $this->model->conversacionAbierta($idContacto, 'EMAIL', $norm);
        $idConversacion = $conv ? (int) $conv['IdConversacion']
            : $this->model->crearConversacion($idContacto, 'EMAIL', $norm, $etiqueta);

        $lineas = array_map(fn($c) => '- ' . $catalogo[$c], $preguntas);
        $texto = "Hola {$contacto['Nombre']},\n\nConsultamos por el pedido {$referencia}:\n" . implode("\n", $lineas)
            . ($nota !== null ? "\n\nNota: {$nota}" : '')
            . "\n\n[Se envió un botón de confirmación al proveedor; vence en {$dias} días.]";
        $html = $this->htmlConsulta((string) $contacto['Nombre'], $referencia, array_map(fn($c) => $catalogo[$c], $preguntas), $nota, $enlace, $dias);

        $idMensaje = $this->model->encolarSaliente($idConversacion, $texto, $idUsuario === null ? 'AGENTE' : 'USUARIO', $idUsuario, $etiqueta, $html);
        $this->model->tocarConversacion($idConversacion);

        $idConsulta = $this->model->crearConsulta([
            'IdContacto'      => $idContacto,
            'IdConversacion'  => $idConversacion,
            'IdMensaje'       => $idMensaje,
            'Referencia'      => $referencia,
            'Preguntas'       => json_encode($preguntas),
            'Nota'            => $nota,
            'TokenHash'       => hash('sha256', $token),
            'VenceEn'         => date('c', time() + $dias * 86400),
            'UsuarioCreacion' => $etiqueta,
        ]);

        Audit::log('CONSULTA_ENVIADA', 'ConsultaSeguimiento', (string) $idConsulta, [
            'contacto' => $idContacto, 'referencia' => $referencia, 'preguntas' => $preguntas,
        ], null, $idUsuario);

        return ['idConsulta' => $idConsulta, 'idMensaje' => $idMensaje, 'idConversacion' => $idConversacion];
    }

    /** @param string[] $preguntas textos ya del catálogo (confiables), el resto se escapa */
    private function htmlConsulta(string $nombre, string $ref, array $preguntas, ?string $nota, string $enlace, int $dias): string
    {
        $e = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $items = '';
        foreach ($preguntas as $p) {
            $items .= '<li style="margin:4px 0;">' . $e($p) . '</li>';
        }
        $notaHtml = $nota !== null
            ? '<p style="margin:16px 0 0;padding:10px 12px;background:#f3f4f6;border-radius:6px;color:#374151;">' . nl2br($e($nota)) . '</p>' : '';
        return '<!DOCTYPE html><html lang="es"><body style="margin:0;padding:24px;background:#f9fafb;font-family:Segoe UI,Arial,sans-serif;color:#1f2937;">'
            . '<table role="presentation" width="100%" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:10px;"><tr><td style="padding:28px;">'
            . '<div style="font-size:20px;font-weight:700;color:#1f2937;">Obra<span style="color:#2563eb;">Sync</span></div>'
            . '<h2 style="font-size:18px;margin:20px 0 4px;">Consulta de seguimiento</h2>'
            . '<p style="margin:0 0 16px;color:#6b7280;">Pedido <strong>' . $e($ref) . '</strong></p>'
            . '<p>Hola ' . $e($nombre) . ', necesitamos que nos confirme lo siguiente:</p>'
            . '<ul style="padding-left:20px;">' . $items . '</ul>' . $notaHtml
            . '<p style="text-align:center;margin:28px 0 8px;"><a href="' . $e($enlace) . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;font-weight:600;padding:12px 28px;border-radius:8px;">Responder y confirmar</a></p>'
            . '<p style="font-size:12px;color:#9ca3af;text-align:center;margin:16px 0 0;">El enlace es personal, se puede usar una vez y vence en ' . $dias . ' días. Si no corresponde, ignore este correo.</p>'
            . '</td></tr></table></body></html>';
    }

    /**
     * Estado público de un enlace.
     * @return array{estado:string, consulta?:array, preguntas?:array<string,string>}
     *         estado: ok | invalida | usada | vencida
     */
    public function consultaPublica(string $token): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return ['estado' => 'invalida'];
        }
        $c = $this->model->consultaPorHash(hash('sha256', $token));
        if (!$c) {
            return ['estado' => 'invalida'];
        }
        if ($c['Estado'] !== 'PENDIENTE') {
            return ['estado' => 'usada'];
        }
        if ((int) $c['Vencida'] === 1) {
            return ['estado' => 'vencida'];
        }
        $catalogo = $this->catalogoPreguntas();
        $codigos = array_values(array_filter((array) json_decode((string) $c['Preguntas'], true), fn($x) => isset($catalogo[$x])));
        return ['estado' => 'ok', 'consulta' => $c, 'preguntas' => array_intersect_key($catalogo, array_flip($codigos))];
    }

    /**
     * Registra la respuesta del proveedor. Devuelve el estado final ('ok' o el motivo del rechazo).
     * @param array<string,mixed> $respuestas código => 'si'|'no'
     */
    public function responderConsultaPublica(string $token, array $respuestas, string $comentario): string
    {
        $r = $this->consultaPublica($token);
        if ($r['estado'] !== 'ok') {
            return $r['estado'];
        }
        $c = $r['consulta'];
        $guardar = [];
        foreach ($r['preguntas'] as $codigo => $texto) {
            $v = $respuestas[$codigo] ?? null;
            if ($v !== 'si' && $v !== 'no') {
                return 'incompleta';
            }
            $guardar[$codigo] = $v === 'si';
        }
        $comentario = trim($comentario);
        if (mb_strlen($comentario) > 500) {
            return 'comentario_largo';
        }
        if (!$this->model->responderConsulta((int) $c['IdConsulta'], json_encode($guardar), $comentario !== '' ? $comentario : null)) {
            return 'usada';
        }

        $lineas = [];
        foreach ($r['preguntas'] as $codigo => $texto) {
            $lineas[] = ($guardar[$codigo] ? 'Sí' : 'No') . ' - ' . $texto;
        }
        $cuerpo = "Respuesta a la consulta de seguimiento (pedido {$c['Referencia']}):\n" . implode("\n", $lineas)
            . ($comentario !== '' ? "\n\nComentario: {$comentario}" : '');
        if ($c['IdConversacion']) {
            $this->model->guardarEntrante((int) $c['IdConversacion'], $cuerpo, null);
        }
        Audit::log('CONSULTA_RESPONDIDA', 'ConsultaSeguimiento', (string) $c['IdConsulta'], [
            'contacto' => (int) $c['IdContacto'], 'respuestas' => $guardar,
        ], 'proveedor');
        return 'ok';
    }

    // ========================================================
    // CANAL WEB (portal del proveedor)
    // ========================================================

    /** Conversación web continua del contacto; se crea la primera vez. */
    private function conversacionWeb(int $idContacto, string $etiqueta): int
    {
        $conv = $this->model->conversacionAbierta($idContacto, 'WEB');
        return $conv ? (int) $conv['IdConversacion']
            : $this->model->crearConversacion($idContacto, 'WEB', null, $etiqueta);
    }

    /**
     * Personal (o agente) escribe al proveedor por el chat web: se entrega al instante.
     * Si escribe una persona, la conversación pasa a atención PERSONA (el agente se calla).
     */
    private function enviarWeb(int $idContacto, string $cuerpo, ?int $idConversacion, string $remitenteTipo, ?string $idUsuario, string $etiqueta): array
    {
        if ($idConversacion !== null) {
            $conv = $this->model->conversacion($idConversacion);
            if (!$conv || (int) $conv['IdContacto'] !== $idContacto || $conv['Canal'] !== 'WEB') {
                throw new MensajeriaException('La conversación no corresponde al contacto y canal indicados.');
            }
        } else {
            $idConversacion = $this->conversacionWeb($idContacto, $etiqueta);
        }

        $idMensaje = $this->model->guardarSalienteWeb($idConversacion, $cuerpo, $remitenteTipo, $idUsuario, $etiqueta);
        if ($remitenteTipo === 'USUARIO') {
            $this->model->establecerAtencion($idConversacion, 'PERSONA', $idUsuario);
        }
        Audit::log('MENSAJE_ENVIADO', 'Mensaje', (string) $idMensaje, [
            'canal' => 'WEB', 'contacto' => $idContacto, 'remitente' => $remitenteTipo,
        ], null, $idUsuario);

        return ['idMensaje' => $idMensaje, 'idConversacion' => $idConversacion];
    }

    /**
     * Chat del proveedor autenticado. La identidad sale SIEMPRE de la sesión: no hay ids que
     * el cliente pueda manipular para leer la conversación de otro proveedor.
     *
     * @return array{contacto:array, idConversacion:?int, atencion:string}
     * @throws MensajeriaException 403 si la cuenta no tiene un contacto vinculado
     */
    private function contextoPortal(string $idUsuario): array
    {
        $contacto = $this->model->contactoPorUsuario($idUsuario);
        if (!$contacto) {
            throw new MensajeriaException('Su cuenta aún no está vinculada a un contacto. Pida al equipo que la active.', 403);
        }
        $conv = $this->model->conversacionAbierta((int) $contacto['IdContacto'], 'WEB');
        $atencion = 'AGENTE';
        if ($conv) {
            $completa = $this->model->conversacion((int) $conv['IdConversacion']);
            $atencion = $completa['Atencion'] ?? 'AGENTE';
        }
        return [
            'contacto'       => $contacto,
            'idConversacion' => $conv ? (int) $conv['IdConversacion'] : null,
            'atencion'       => $atencion,
        ];
    }

    /** Lectura incremental del chat del proveedor (mensajes con id > $desde). */
    public function leerPortal(string $idUsuario, int $desde = 0): array
    {
        $ctx = $this->contextoPortal($idUsuario);
        $mensajes = $ctx['idConversacion'] ? $this->model->mensajesWeb($ctx['idConversacion'], max(0, $desde)) : [];
        return [
            'contacto'    => ['nombre' => $ctx['contacto']['Nombre'], 'organizacion' => $ctx['contacto']['Organizacion']],
            'atencion'    => $ctx['atencion'],
            'agenteActivo' => (bool) $this->cfg['agente']['habilitado'],
            'escribiendo' => $ctx['idConversacion'] && $this->cfg['agente']['habilitado']
                             ? $this->model->agenteEscribiendo($ctx['idConversacion']) : false,
            'mensajes'    => $mensajes,
        ];
    }

    /** El proveedor escribe en su chat. */
    public function escribirPortal(string $idUsuario, string $cuerpo, string $etiqueta): array
    {
        $ctx = $this->contextoPortal($idUsuario);

        $cuerpo = trim($cuerpo);
        if ($cuerpo === '') {
            throw new MensajeriaException('El mensaje no puede estar vacío.');
        }
        $max = (int) $this->cfg['limites']['cuerpo_web_max'];
        if (mb_strlen($cuerpo) > $max) {
            throw new MensajeriaException("El mensaje supera el máximo de {$max} caracteres.");
        }
        if ($this->model->entrantesWebRecientes($idUsuario) >= (int) $this->cfg['limites']['web_por_minuto_usuario']) {
            throw new MensajeriaException('Está escribiendo muy rápido. Espere unos segundos.', 429);
        }

        $idConv = $ctx['idConversacion'] ?? $this->conversacionWeb((int) $ctx['contacto']['IdContacto'], $etiqueta);
        $pendiente = $ctx['atencion'] === 'AGENTE' && $this->cfg['agente']['habilitado'];
        $idMensaje = $this->model->guardarEntranteWeb($idConv, $cuerpo, $idUsuario, $pendiente);

        Audit::log('MENSAJE_RECIBIDO', 'Mensaje', (string) $idMensaje, ['canal' => 'WEB'], null, $idUsuario);
        return ['idMensaje' => $idMensaje];
    }

    /** Traspasa una conversación web a una persona o la devuelve al agente. */
    public function cambiarAtencion(int $idConversacion, string $atencion, ?string $idUsuario): void
    {
        $conv = $this->model->conversacion($idConversacion);
        if (!$conv || $conv['Canal'] !== 'WEB') {
            throw new MensajeriaException('Conversación web no encontrada.', 404);
        }
        if (!in_array($atencion, ['AGENTE', 'PERSONA'], true)) {
            throw new MensajeriaException('Atención inválida.');
        }
        if ($atencion === 'AGENTE' && !$this->cfg['agente']['habilitado']) {
            throw new MensajeriaException('El agente no está configurado en el servidor.', 409);
        }
        $this->model->establecerAtencion($idConversacion, $atencion, $idUsuario);
        Audit::log('CONVERSACION_ATENCION', 'Conversacion', (string) $idConversacion, ['atencion' => $atencion], null, $idUsuario);
    }

    // ========================================================
    // AGENTE (lo ejecuta el proceso en segundo plano)
    // ========================================================

    /** El agente responde: en la web se entrega al instante; en Telegram entra a la cola de envío. */
    private function guardarRespuestaAgente(int $idConv, string $canal, string $texto): void
    {
        if ($canal === 'TELEGRAM') {
            $this->model->encolarSaliente($idConv, $texto, 'AGENTE', null, 'AGENTE');
            return;
        }
        $this->model->guardarSalienteWeb($idConv, $texto, 'AGENTE', null, 'AGENTE');
    }

    /** Responde las conversaciones pendientes del agente (web y Telegram). @return int respuestas generadas */
    public function procesarAgente(): int
    {
        if (!$this->cfg['agente']['habilitado']) {
            return 0;
        }
        $agente = new AgenteService($this->cfg['agente']);
        $hechas = 0;
        $ultimoError = null;
        $trabajo = false;

        foreach ($this->model->conversacionesConPendienteAgente(3) as $fila) {
            $trabajo = true;
            $idConv = (int) $fila['IdConversacion'];
            $conv = $this->model->conversacion($idConv);
            if (!$conv) {
                $this->model->limpiarPendientesAgente($idConv);
                continue;
            }
            $historial = array_map(fn(array $m) => [
                'role'    => $m['Direccion'] === 'ENTRANTE' ? 'user' : 'assistant',
                'content' => (string) $m['Cuerpo'],
            ], $this->model->ultimosMensajes($idConv, (int) $this->cfg['agente']['contexto']));

            try {
                $contacto = $this->model->contacto((int) $conv['IdContacto']);
                // Solo los pedidos del PROPIO proveedor de la conversación (nunca de otros)
                $pedidos = '';
                try {
                    $pedidos = (new PedidosService())->resumenParaAgente((int) $conv['IdContacto']);
                } catch (\Throwable $e) {
                    Logger::warning('El agente continúa sin contexto de pedidos', ['error' => $e->getMessage()]);
                }
                // Con historiales largos el modelo repite estados dichos antes (ya desactualizados) e ignora el sistema:
                // los datos vigentes viajan también pegados al último mensaje, que es lo que más pesa.
                if ($pedidos !== '' && $historial && end($historial)['role'] === 'user') {
                    $historial[array_key_last($historial)]['content'] .= "\n\n[Datos vigentes del sistema ahora mismo; prevalecen sobre lo dicho antes en la conversación:\n{$pedidos}]";
                }
                $texto = $agente->responder(
                    AgenteService::instrucciones((string) $conv['ContactoNombre'], $contacto['Organizacion'] ?? null, $pedidos),
                    $historial
                );
                // Si una persona tomó la conversación mientras el agente pensaba, no se responde
                $actual = $this->model->conversacion($idConv);
                if (!$actual || $actual['Atencion'] !== 'AGENTE') {
                    $this->model->limpiarPendientesAgente($idConv);
                    continue;
                }
                $this->guardarRespuestaAgente($idConv, (string) $conv['Canal'], mb_substr($texto, 0, 4000));
                $this->model->limpiarPendientesAgente($idConv);
                $hechas++;
            } catch (\Throwable $e) {
                $permanente = $e instanceof MensajeriaException && $e->esPermanente();
                $intentos = (int) $fila['Intentos'] + 1;
                $this->model->sumarIntentoAgente($idConv);
                $motivo = $e instanceof \RuntimeException ? $e->getMessage() : 'Error interno del agente.';
                $ultimoError = $motivo;
                Logger::warning('Falla del agente', ['conversacion' => $idConv, 'error' => $motivo, 'intento' => $intentos]);

                if ($permanente || $intentos >= (int) $this->cfg['agente']['max_intentos']) {
                    $this->guardarRespuestaAgente(
                        $idConv,
                        (string) $conv['Canal'],
                        'Un integrante del equipo continuará esta conversación en cuanto pueda. Gracias por su paciencia.'
                    );
                    $this->model->establecerAtencion($idConv, 'PERSONA', null);
                    Audit::log('AGENTE_FALLIDO', 'Conversacion', (string) $idConv, ['motivo' => $motivo], 'sistema');
                }
            }
        }
        if ($trabajo) {
            $this->model->guardarEstadoSync('AGENTE', null, $ultimoError);
        }
        return $hechas;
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

    /**
     * Aviso directo a un usuario interno por su Telegram vinculado.
     * No propaga errores: sin vínculo o con el envío fallido solo queda el aviso en el log.
     * @return bool true si el mensaje salió
     */
    public function enviarTelegramUsuario(string $idUsuario, string $texto): bool
    {
        try {
            if (empty($this->cfg['telegram']['habilitado'])) {
                return false;
            }
            $chatId = $this->model->chatIdDeUsuario($idUsuario);
            if ($chatId === null) {
                Logger::info('Aviso por Telegram omitido: usuario sin chat vinculado', ['usuario' => $idUsuario]);
                return false;
            }
            $this->telegram()->enviarMensaje($chatId, mb_substr($texto, 0, 4000));
            return true;
        } catch (\Throwable $e) {
            Logger::warning('No se pudo avisar al usuario por Telegram', ['usuario' => $idUsuario, 'error' => $e->getMessage()]);
            return false;
        }
    }

    // ========================================================
    // COLA DE ENVÍO (la ejecuta el proceso en segundo plano)
    // ========================================================

    /** @return array{enviados:int, fallidos:int} */
    public function procesarCola(bool $soloRecordatorios = false): array
    {
        if (!$soloRecordatorios) {
            $this->model->recuperarAtascados();
        }
        $ids = $this->model->reclamarPendientes((int) $this->cfg['cola']['lote_envio'], $soloRecordatorios);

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
                if ($idExterno === null && $msg['NumeroRecordatorio'] !== null) {
                    continue;
                }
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

    private static function horaEntrega(?string $fecha): string
    {
        return $fecha ? (new \DateTimeImmutable($fecha))->setTimezone(new \DateTimeZone('America/Santiago'))
            ->format('d/m/Y H:i') : 'Sin informar';
    }

    private function enviarRecepcion(array $msg, SmtpClient $smtp): string
    {
        if (!$msg['Salida']) {
            throw new MensajeriaException('El aviso no corresponde a una salida.', 409, true);
        }
        try {
            $destino = (new EnlacesService())->destinoRecepcion(
                (int) $msg['IdEnlaceRecepcion'], (int) $msg['IdEventoSalida'], $msg['UsuarioRecepcion']
            );
        } catch (PedidosException) {
            throw new MensajeriaException('Responsable, correo o enlace de recepción no vigente.', 409, true);
        }
        $asunto = 'ObraSync | ' . explode("\n", $msg['Cuerpo'], 2)[0];
        $texto = $msg['Cuerpo'] . "\nSalida: " . self::horaEntrega($msg['Salida'])
            . "\nLlegada estimada: " . self::horaEntrega($msg['EtaSalida'])
            . "\nHorarios de Chile.\n\nCuando llegue el despacho, confirme la llegada y revise la carga."
            . "\nEl enlace es personal y temporal. No lo reenvíe.";
        $esc = static fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="es"><body style="font:16px/1.5 sans-serif;color:#132f47;padding:24px">'
            . '<h2>ObraSync</h2><p>' . nl2br($esc($texto)) . '</p><a href="' . $esc($destino['url']) . '"'
            . ' style="display:inline-block;padding:14px 24px;border-radius:8px;background:#1456bc;color:white;'
            . 'text-decoration:none;font-weight:bold">Gestionar recepción</a></body></html>';
        $texto .= "\n\nGestionar recepción: " . $destino['url'];
        return $smtp->enviar($destino['email'], $asunto, $texto, null, null, $html);
    }

    private function enviarCorreo(array $msg): ?string
    {
        $c = $this->cfg['email'];
        $smtp = new SmtpClient($c['smtp_host'], $c['smtp_port'], $c['usuario'], $c['password'], $c['remitente_nombre']);
        if ($msg['NumeroRecordatorio'] !== null) {
            return (new RecordatoriosService())->enviar($msg, $smtp);
        }
        if (!empty($msg['IdEnlaceRecepcion'])) {
            return $this->enviarRecepcion($msg, $smtp);
        }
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

        $html  = !empty($msg['CuerpoHtml']) ? (string) $msg['CuerpoHtml'] : null;
        $texto = (string) $msg['Cuerpo'];
        if ($html !== null && str_contains($html, 'data-gestion="proveedor"')) {
            if (!preg_match('~href="(https?://[^"]+/o/proveedor/gestion#([a-f0-9]{64}))"~', $html, $m)) {
                throw new MensajeriaException('Enlace de gestión inválido.', 422, true);
            }
            try {
                [$enlace] = (new ProveedorEnlaceService())->resolver($m[2]);
            } catch (PedidosException $e) {
                throw new MensajeriaException('El destinatario cambió o el enlace venció.', 409, true);
            }
            if ((int) $enlace['IdContacto'] !== (int) $msg['IdContacto'] || strcasecmp($enlace['CorreoDestino'], $contacto['Email']) !== 0) {
                throw new MensajeriaException('Destinatario de gestión no válido.', 409, true);
            }
            $texto .= "\n\nGestionar pedido: " . html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        } elseif ($html !== null && preg_match('/href="(https?:[^"]+)"/', $html, $m)) {
            // Alternativa de texto: el enlace solo viaja en el correo, no se guarda en el texto visible al personal
            $texto .= "\n\nResponder y confirmar: " . html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        return $smtp->enviar($contacto['Email'], $asunto, $texto, $enRespuestaA, $referencias, $html);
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
        // También pueden contestar usuarios de obra o transporte sin ficha de contacto.
        $refs = array_merge(MimeMessage::ids($msg->enRespuestaA), array_reverse(MimeMessage::ids($msg->referencias)));
        $auth = $this->cfg['oc_correo'];
        if ($refs && !$msg->automatico && $msg->de !== '' && (trim($msg->cuerpo) !== '' || $msg->adjuntos)
            && (empty($auth['exigir_auth']) || OcCorreoService::autenticado($msg->autenticacion, $msg->de, $auth['auth_servidor']))) {
            $evento = $this->model->registrarRespuestaEtapa($msg->de, $refs);
            if ($evento !== null) {
                Audit::log('AGENTE_RESPUESTA', 'PedidoEvento', (string) $evento, [], 'sistema');
            }
        }
        $contacto = $this->model->contactoPorEmail($msg->de);
        // Un usuario interno (Comprador o administrador) que envió una orden de compra al proveedor con el sistema en copia:
        // la ingresa el agente. Si además es un contacto, solo se toma como orden cuando la IA reconoce una orden de compra.
        try {
            if ((new OcCorreoService($this->cfg))->procesar($msg, $contacto !== null)) {
                return false;   // no es un mensaje de conversación
            }
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
        }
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
        foreach ($msg->adjuntos as $adj) {
            try {
                (new \App\Models\AdjuntosCorreoModel())->guardar([
                    'IdMensaje' => $id, 'NombreArchivo' => $adj['nombre'],
                    'ContentType' => $adj['mime'], 'bin' => $adj['datos'],
                ]);
            } catch (\Throwable $e) {
                Logger::warning('Mensajería: no se pudo guardar adjunto', ['nombre' => $adj['nombre'] ?? '', 'error' => $e->getMessage()]);
            }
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

        // Solo consultas privadas de la cuenta vinculada. Los demás chats conservan Mensajería.
        if ($chatId > 0 && (int)($m['from']['id'] ?? 0) === $chatId && empty($m['from']['is_bot'])) {
            $respuesta = ConsultaPedidosChat::telegram($chatId, $texto);
            if ($respuesta !== null) {
                $tg->enviarMensaje($chatId, $respuesta);
                return true;
            }
        }

        // /start <codigo>: vincula el chat con un contacto o con un usuario interno
        if (preg_match('#^/start(?:@\w+)?(?:\s+(\S+))?$#u', $texto, $mm)) {
            $codigo = $mm[1] ?? '';
            if ($codigo !== '' && preg_match('/^[A-Za-z0-9]{8,32}$/', $codigo)) {
                $c = $this->model->vincularTelegram(strtoupper($codigo), $chatId);
                if ($c) {
                    Audit::log('TELEGRAM_VINCULADO', 'Contacto', (string) $c['IdContacto'], null, 'sistema');
                    $tg->enviarMensaje($chatId, 'Listo, ' . $c['Nombre'] . ': tu Telegram quedó vinculado a ObraSync.');
                } elseif ($u = $this->model->vincularTelegramUsuario(strtoupper($codigo), $chatId)) {
                    $nombre = trim((string) ($u['Nombres'] ?? '') . ' ' . (string) ($u['Apellidos'] ?? '')) ?: (string) $u['Email'];
                    Audit::log('TELEGRAM_VINCULADO', 'Usuario', (string) $u['IdUsuario'], null, 'sistema');
                    $tg->enviarMensaje($chatId, 'Listo, ' . $nombre . ': tu Telegram quedó vinculado a ObraSync.');
                } else {
                    $tg->enviarMensaje($chatId, 'El código no es válido o venció. Pide uno nuevo.');
                }
            } else {
                $tg->enviarMensaje($chatId, "Este chat todavía no está autorizado para consultar pedidos. Tu ID es {$chatId}. Confírmalo con el administrador de ObraSync. Si eres proveedor y tienes un código de contacto, usa /start seguido del código.");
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

        // El agente atiende Telegram igual que el chat web, salvo que una persona haya tomado la conversación
        $atencion = $conv ? ($this->model->conversacion($idConv)['Atencion'] ?? 'AGENTE') : 'AGENTE';
        $pendiente = $atencion === 'AGENTE' && !empty($this->cfg['agente']['habilitado']);
        $id = $this->model->guardarEntrante($idConv, mb_substr($texto, 0, 4096), 'tg:' . (int) ($m['message_id'] ?? 0), $pendiente);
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
