<?php
/**
 * ObraSync - Orquestador por enlace (botón de check, chat de texto y chat de voz)
 *
 * Un enlace es una credencial temporal para UNA persona sobre UN pedido: abre una página móvil sin
 * contraseña donde esa persona consulta el estado y ejecuta el paso que le toca. Según el estado:
 *   - CHECK:    el paso no necesita datos → un botón grande de check.
 *   - CHAT:     el paso necesita datos (ETA, cantidades, motivo) → chat de texto o de voz; el asistente
 *               propone y la persona confirma.
 *   - CONSULTA: no le toca actuar ahora → solo consultar el estado.
 *   - FINAL:    pedido cerrado.
 *
 * Seguridad:
 *  - El token tiene 256 bits de azar y en la BD solo se guarda su hash SHA-256.
 *  - Vence (PEDIDOS_ENLACE_HORAS, 48 h por defecto) y se puede revocar.
 *  - Solo habilita pasos OPERATIVOS (bodega, transportista, recepción). Aprobar o rechazar una OC
 *    exige iniciar sesión.
 *  - Toda acción pasa por PedidosService con el contexto REAL del usuario del enlace: mismas reglas,
 *    mismo registro inmutable y misma visibilidad que en la aplicación.
 *  - Los mensajes de error no distinguen "no existe" de "venció".
 */

namespace App\Services;

use App\Core\Audit;

class EnlacesService
{
    public const OPERATIVOS = ['BODEGA_ORIGEN', 'REPARTIDOR', 'RECEPCIONISTA'];

    private PedidosService $pedidos;

    public function __construct(?PedidosService $pedidos = null)
    {
        $this->pedidos = $pedidos ?? new PedidosService();
    }

    // ========================================================
    // EMISIÓN (usuario autenticado)
    // ========================================================

    /** Rol operativo con el que esa persona puede actuar sobre el pedido, o null si no participa. */
    private function rolOperativo(array $p, string $idUsuario): ?string
    {
        if (!$this->pedidos->model()->usuarioActivo($idUsuario)) {
            return null;
        }
        $ctx = $this->pedidos->contexto($idUsuario);
        if (!$this->pedidos->visible($ctx, $p)) {
            return null;
        }
        foreach (self::OPERATIVOS as $actor) {
            if ($this->pedidos->puedeActuarComo($ctx, $actor, $p)) {
                return $actor;
            }
        }
        return null;
    }

    private function puedeEmitirAOtros(array $ctx): bool
    {
        return $ctx['esAdmin'] || in_array('EMISOR', $ctx['actores'], true);
    }

    /**
     * Personas a las que el usuario puede enviar un enlace de este pedido.
     * @return array<int, array{id:string, nombre:string, rol:string, soyYo:bool}>
     */
    public function destinatarios(array $ctx, array $p): array
    {
        $cand = [$ctx['idUsuario'] => true];
        if ($this->puedeEmitirAOtros($ctx)) {
            if (!empty($p['ProveedorIdUsuario'])) {
                $cand[(string) $p['ProveedorIdUsuario']] = true;
            }
            if (!empty($p['IdRepartidor'])) {
                $cand[(string) $p['IdRepartidor']] = true;
            }
            foreach ($this->pedidos->model()->usuariosConRol('Recepcionista') as $u) {
                $cand[$u['IdUsuario']] = true;
            }
        }
        $salida = [];
        $vistos = [];
        foreach (array_keys($cand) as $id) {
            $rol = $this->rolOperativo($p, (string) $id);
            $clave = strtolower((string) $id);
            if ($rol === null || isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $salida[] = [
                'id'     => (string) $id,
                'nombre' => $this->pedidos->model()->nombreUsuario((string) $id) ?? (string) $id,
                'rol'    => $rol,
                'soyYo'  => strcasecmp((string) $id, $ctx['idUsuario']) === 0,
            ];
        }
        return $salida;
    }

    /** Genera un enlace. El token en claro solo se devuelve aquí, una vez. */
    public function emitir(array $ctx, int $idOrden, ?string $idDestino): array
    {
        $p = $this->pedidos->model()->pedido($idOrden);
        if (!$p || !$this->pedidos->visible($ctx, $p)) {
            throw new PedidosException('Pedido no encontrado.', 404);
        }
        if (in_array($p['EstadoActual'], PedidosService::ESTADOS_FINALES, true)) {
            throw new PedidosException('El pedido ya está cerrado: no necesita enlaces.', 409);
        }
        $destino = $idDestino !== null && $idDestino !== '' ? $idDestino : $ctx['idUsuario'];
        if (!preg_match('/^[0-9a-f]{8}-([0-9a-f]{4}-){3}[0-9a-f]{12}$/i', $destino)) {
            throw new PedidosException('Destinatario inválido.', 422);
        }
        if (strcasecmp($destino, $ctx['idUsuario']) !== 0 && !$this->puedeEmitirAOtros($ctx)) {
            throw new PedidosException('Solo puede generar enlaces para usted mismo.', 403);
        }
        if ($this->rolOperativo($p, $destino) === null) {
            throw new PedidosException('Esa persona no participa en este pedido con un rol operativo (bodega, transportista o recepción).', 422);
        }

        $token = bin2hex(random_bytes(32));
        $horas = (int) $this->pedidos->config()['enlace_horas'];
        $expira = (new \DateTimeImmutable('now'))->modify("+{$horas} hours");
        $this->pedidos->model()->crearEnlace($idOrden, $destino, hash('sha256', $token), $expira->format('c'), $ctx['idUsuario']);

        Audit::log('PEDIDO_ENLACE_EMITIDO', 'OrdenCompra', (string) $idOrden, [
            'numeroOC' => $p['NumeroOC'], 'destinatario' => $destino, 'horas' => $horas,
        ], null, $ctx['idUsuario']);

        return [
            'url'          => self::urlBase() . '/o/' . $token,
            'expiraEn'     => $expira->format('c'),
            'destinatario' => $this->pedidos->model()->nombreUsuario($destino),
            'horas'        => $horas,
        ];
    }

    /** Enlace para el propio sistema (avisos al proveedor); null si no aplica. */
    public function emitirParaSistema(array $p, string $idUsuario): ?string
    {
        try {
            if ($this->rolOperativo($p, $idUsuario) === null) {
                return null;
            }
            $token = bin2hex(random_bytes(32));
            $horas = (int) $this->pedidos->config()['enlace_horas'];
            $expira = (new \DateTimeImmutable('now'))->modify("+{$horas} hours");
            $this->pedidos->model()->crearEnlace((int) $p['IdOrdenCompra'], $idUsuario, hash('sha256', $token), $expira->format('c'), null);
            return self::urlBase() . '/o/' . $token;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function urlBase(): string
    {
        $url = (string) (getenv('APP_URL') ?: 'http://localhost');
        return rtrim($url, '/');
    }

    // ========================================================
    // USO DEL ENLACE (público: la credencial es el propio token)
    // ========================================================

    /** @return array{enlace:array, ctx:array, id:int} */
    private function resolver(string $token): array
    {
        $noValido = new PedidosException('Este enlace no es válido o venció. Pida uno nuevo.', 404);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            throw $noValido;
        }
        $enlace = $this->pedidos->model()->enlacePorHash(hash('sha256', $token));
        if (!$enlace) {
            throw $noValido;
        }
        $ctx = $this->pedidos->contexto($enlace['IdUsuario']);
        return ['enlace' => $enlace, 'ctx' => $ctx, 'id' => (int) $enlace['IdOrdenCompra']];
    }

    /** Pasos que el enlace habilita ahora (solo operativos), marcando cuáles no necesitan datos. */
    private function accionesOperativas(array $detalle): array
    {
        $salida = [];
        foreach ($detalle['acciones'] as $a) {
            if (!in_array($a['rol'], self::OPERATIVOS, true)) {
                continue;
            }
            $a['simple'] = !$a['requiereEta'] && !$a['requiereObservacion'] && !$a['requiereEvidencia'] && $a['items'] === 'NINGUNO';
            $salida[] = $a;
        }
        return $salida;
    }

    /** Qué muestra la página: check, chat, consulta o cerrado. */
    public function estado(string $token): array
    {
        $r = $this->resolver($token);
        $d = $this->pedidos->detalle($r['ctx'], $r['id']);
        $acciones = $this->accionesOperativas($d);
        $final = in_array($d['estado'], PedidosService::ESTADOS_FINALES, true);

        if ($final) {
            $modo = 'FINAL';
        } elseif (!$acciones) {
            $modo = 'CONSULTA';
        } else {
            $modo = array_reduce($acciones, fn($c, $a) => $c && $a['simple'], true) ? 'CHECK' : 'CHAT';
        }


        return [
            'modo'     => $modo,
            'usuario'  => $this->pedidos->model()->nombreUsuario($r['ctx']['idUsuario']),
            'expiraEn' => PedidosService::iso($r['enlace']['ExpiraEn']),
            'iaDisponible' => (new PedidosAsistente($this->pedidos))->habilitado(),
            'vozModelo'    => (new VozService())->habilitado(),
            'pedido'   => [
                'numeroOC' => $d['numeroOC'], 'estado' => $d['estado'], 'obra' => $d['obra']['nombre'],
                'proveedor' => $d['proveedor']['nombre'], 'ventanaDesde' => $d['ventanaDesde'], 'ventanaHasta' => $d['ventanaHasta'],
                'eta' => $d['fechaEstimadaEntrega'], 'responsableRecepcion' => $d['responsableRecepcion'],
                'riesgo' => $d['riesgo'], 'alertas' => $d['alertas'], 'siguienteActor' => $d['siguienteActor'],
                'items' => $d['items'], 'transportista' => $d['transportista'] ?? null,
                'eventos' => array_slice(array_reverse($d['eventos']), 0, 5),
            ],
            'acciones'     => $acciones,
            'resumen'      => $this->pedidos->respuestaConsulta($d),
        ];
    }

    /**
     * Mensaje de la persona (texto escrito o dictado). Responde una consulta con datos del sistema o
     * devuelve una PROPUESTA que la persona debe confirmar; nunca ejecuta.
     *
     * @param string[] $mensajes últimos mensajes de la persona (para completar datos entre turnos)
     */
    public function chat(string $token, array $mensajes): array
    {
        $r = $this->resolver($token);
        $cfg = $this->pedidos->config();
        $this->limitar($r);

        $limpios = [];
        foreach (array_slice($mensajes, -4) as $m) {
            if (is_string($m) && trim($m) !== '') {
                $limpios[] = mb_substr(trim($m), 0, (int) $cfg['texto_max']);
            }
        }
        if (!$limpios) {
            throw new PedidosException('Escriba o diga su mensaje.', 422);
        }
        // Una pregunta se interpreta sola: si se mezcla con lo anterior, el modelo la toma por la acción en curso
        $ultimo = end($limpios);
        if (preg_match('/[?¿]/u', $ultimo) === 1) {
            $limpios = [$ultimo];
        }
        $texto = mb_substr(implode("\n", $limpios), -(int) $cfg['texto_max']);

        $d = $this->pedidos->detalle($r['ctx'], $r['id']);
        $acciones = $this->accionesOperativas($d);
        $resumen = $this->pedidos->respuestaConsulta($d);
        $asistente = new PedidosAsistente($this->pedidos);

        if (!$acciones || in_array($d['estado'], PedidosService::ESTADOS_FINALES, true)) {
            return ['tipo' => 'consulta', 'respuesta' => $resumen];
        }
        if (!$asistente->habilitado()) {
            return ['tipo' => 'sin_ia', 'respuesta' => 'El asistente no está disponible ahora. ' . $resumen];
        }

        $p = $asistente->interpretar($r['ctx'], $texto, $r['id'], self::OPERATIVOS);

        if ($p['intencion'] === 'consultar') {
            return ['tipo' => 'consulta', 'respuesta' => $resumen . ' ' . $this->queHacer($d, $acciones)];
        }
        if ($p['estadoNuevo'] === null) {
            $opciones = implode('; ', array_map(fn($a) => '«' . $a['etiqueta'] . '»', $acciones));
            return ['tipo' => 'no_entendido', 'respuesta' => 'No entendí qué quiere registrar. Ahora se puede: ' . $opciones . '. ' . $this->queHacer($d, $acciones)];
        }
        if (!$p['valida']) {
            return [
                'tipo' => 'faltan', 'propuesta' => $p,
                'respuesta' => 'Para registrar «' . $p['etiqueta'] . '» me falta o hay que corregir: ' . implode(' ', $p['errores'])
                    . ' ' . $this->queHacer($d, array_values(array_filter($acciones, fn($a) => $a['estadoNuevo'] === $p['estadoNuevo']))),
            ];
        }
        return ['tipo' => 'propuesta', 'propuesta' => $p, 'respuesta' => $this->resumirPropuesta($p)];
    }

    /** Qué debe decir la persona para avanzar, en lenguaje simple (qué datos pide cada paso disponible). */
    private function queHacer(array $d, array $acciones): string
    {
        $skus = implode(', ', array_map(fn($i) => $i['sku'], $d['items']));
        $partes = [];
        foreach ($acciones as $a) {
            $pide = [];
            if ($a['requiereRepartidor']) {
                $pide[] = 'el nombre de quien retira';
            }
            if ($a['requiereEta']) {
                $pide[] = 'la hora estimada de entrega (por ejemplo «llego hoy a las 15:00»)';
            }
            if ($a['items'] === 'RECEPCION') {
                $pide[] = "cuánto recibió de cada producto ({$skus})";
            } elseif ($a['items'] === 'DESPACHO') {
                $pide[] = "cuánto puede despachar de cada producto ({$skus})";
            }
            if ($a['requiereObservacion']) {
                $pide[] = 'el motivo';
            }
            if ($a['requiereEvidencia']) {
                $pide[] = 'el número de guía o una foto';
            }
            $partes[] = '«' . $a['etiqueta'] . '»' . ($pide ? ': dígame ' . implode(', ', $pide) : ': solo dígame que lo hizo');
        }
        return $partes ? 'Para avanzar puede decir, por ejemplo — ' . implode(' · ', $partes) . '.' : '';
    }

    /** Límite de uso por enlace y minuto (cada llamada al modelo cuesta). */
    private function limitar(array $r): void
    {
        if ($this->pedidos->model()->contarChatEnlace((int) $r['enlace']['IdPedidoEnlace']) > (int) $this->pedidos->config()['enlace_chat_por_minuto']) {
            throw new PedidosException('Está usando el enlace muy rápido. Espere unos segundos.', 429);
        }
    }

    /** Texto → voz con el modelo de audio (la página lo reproduce). @return array{audio:string, formato:string} */
    public function hablar(string $token, string $texto): array
    {
        $r = $this->resolver($token);
        $this->limitar($r);
        $voz = new VozService();
        if (!$voz->habilitado()) {
            throw new PedidosException('La voz del asistente no está configurada.', 409);
        }
        try {
            return ['audio' => $voz->sintetizar($texto), 'formato' => 'wav'];
        } catch (MensajeriaException $e) {
            throw new PedidosException($e->getMessage(), $e->codigoHttp() === 429 ? 429 : 503);
        }
    }

    /** Voz → texto con el modelo de audio (WAV en base64). El texto vuelve al chat como un mensaje más. */
    public function escuchar(string $token, string $audio): array
    {
        $r = $this->resolver($token);
        $this->limitar($r);
        $voz = new VozService();
        if (!$voz->habilitado()) {
            throw new PedidosException('La voz del asistente no está configurada.', 409);
        }
        try {
            return ['texto' => $voz->transcribir($audio)];
        } catch (MensajeriaException $e) {
            throw new PedidosException($e->getMessage(), $e->codigoHttp() >= 500 ? 503 : 422);
        }
    }

    private function resumirPropuesta(array $p): string
    {
        $t = 'Voy a registrar «' . $p['etiqueta'] . '» en la orden ' . $p['numeroOC'] . '.';
        if ($p['fechaEstimadaEntrega']) {
            try {
                $t .= ' Hora estimada de entrega: ' . (new \DateTimeImmutable($p['fechaEstimadaEntrega'], new \DateTimeZone('America/Santiago')))->format('d-m H:i') . '.';
            } catch (\Throwable) {
            }
        }
        if ($p['items']) {
            $t .= ' Cantidades: ' . implode(', ', array_map(fn($i) => $i['sku'] . ' ' . rtrim(rtrim(number_format($i['cantidad'], 2, '.', ''), '0'), '.') . ($i['danado'] ? ' dañado' : ''), $p['items'])) . '.';
        }
        if ($p['observaciones']) {
            $t .= ' Motivo: ' . $p['observaciones'] . '.';
        }
        foreach ($p['advertencias'] as $w) {
            $t .= ' ' . $w;
        }
        return $t . ' ¿Confirma?';
    }

    /**
     * Ejecuta un paso. Sin chat solo se admiten pasos "simples" (botón de check); con chat
     * (`viaChat`) entra la propuesta confirmada por la persona. En ambos casos rige la misma
     * validación del servicio.
     */
    public function accion(string $token, array $in): array
    {
        $r = $this->resolver($token);
        $d = $this->pedidos->detalle($r['ctx'], $r['id']);
        $estadoNuevo = strtoupper(trim((string) ($in['estadoNuevo'] ?? '')));

        $accion = null;
        foreach ($this->accionesOperativas($d) as $a) {
            if ($a['estadoNuevo'] === $estadoNuevo) {
                $accion = $a;
                break;
            }
        }
        if (!$accion) {
            throw new PedidosException('Ese paso no está disponible para usted en este momento.', 409);
        }

        $viaChat = ($in['viaChat'] ?? false) === true;
        $voz = ($in['voz'] ?? false) === true;
        // Sin chat (botones y formulario de la página) solo pasan los campos del formulario; la validación es la misma
        $cuerpo = $viaChat ? $in : array_intersect_key($in, array_flip(
            ['transportista', 'fechaEstimadaEntrega', 'observaciones', 'items', 'evidencia']));
        $cuerpo['estadoNuevo'] = $estadoNuevo;
        $canal = !$viaChat ? 'ENLACE' : ($voz ? 'VOZ' : 'AGENTE_IA');

        $res = $this->pedidos->transicionar($r['ctx'], $r['id'], $cuerpo, $canal);
        $this->pedidos->model()->registrarUsoEnlace((int) $r['enlace']['IdPedidoEnlace']);

        return ['resultado' => $res, 'estado' => $this->estado($token)];
    }
}
