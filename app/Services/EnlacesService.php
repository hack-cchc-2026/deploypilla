<?php
/**
 * ObraSync - Acciones por enlace
 *
 * Un enlace es una credencial temporal para UNA persona sobre UN pedido: abre una página móvil sin
 * contraseña donde esa persona consulta el estado y ejecuta el paso que le toca. Según el estado:
 *   - CHECK:    el paso no necesita datos → un botón grande de check.
 *   - FORMULARIO: el paso necesita datos (ETA, cantidades, motivo).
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

    public function destinoEtapa(array $ctx, array $p): ?string
    {
        if (!$this->pedidos->visible($ctx, $p)) {
            return null;
        }
        $otros = $this->puedeEmitirAOtros($ctx);
        $estado = $p['EstadoActual'];
        $model = $this->pedidos->model();
        if (ProveedorEnlaceService::admiteEtapa($estado)) {
            if (!$otros && !$this->pedidos->puedeActuarComo($ctx, 'BODEGA_ORIGEN', $p)) {
                return null;
            }
            $proveedor = $model->proveedor((int) $p['IdProveedor']);
            return filter_var($proveedor['Email'] ?? '', FILTER_VALIDATE_EMAIL) ? 'proveedor' : null;
        }
        if ($estado === 'ENTREGADO_A_TRANSPORTISTA') {
            $chofer = (string) $p['IdRepartidor'];
            if (!$otros && ($chofer === '' || strcasecmp($chofer, $ctx['idUsuario']) !== 0)) {
                return null;
            }
            return $this->retiroDisponible($p, $chofer) && $model->ultimaEntregaTransportista((int) $p['IdOrdenCompra'])
                ? 'despacho' : null;
        }
        if (in_array($estado, ['EN_RUTA', 'ENTREGADO_EN_DESTINO', 'EN_INSPECCION_RECEPCION', 'RECEPCION_CONFORME'], true)) {
            try {
                $u = $this->receptor($p);
            } catch (PedidosException) {
                return null;
            }
            return $otros || strcasecmp($ctx['idUsuario'], $u['IdUsuario']) === 0 ? 'recepcion' : null;
        }
        return null;
    }

    public function emitirEtapa(array $ctx, int $id, string $estado): array
    {
        $model = $this->pedidos->model();
        return $model->db()->transaction(function () use ($model, $ctx, $id, $estado) {
            $p = $model->pedido($id, true);
            if (!$p || !$this->pedidos->visible($ctx, $p)) {
                throw new PedidosException('Pedido no encontrado.', 404);
            }
            if ($p['EstadoActual'] !== $estado) {
                throw new PedidosException('La etapa cambió. Actualice el detalle del pedido.', 409);
            }
            $destino = $this->destinoEtapa($ctx, $p);
            $url = match ($destino) {
                'proveedor' => (new ProveedorEnlaceService($this->pedidos))->emitir($p),
                'despacho' => $this->emitirInicioDespacho($p),
                'recepcion' => $this->emitirRecepcionManual($p, $ctx),
                default => null,
            };
            if (!$url) {
                throw new PedidosException('No hay un enlace disponible para este pedido y usuario.', 403);
            }
            Audit::log('PEDIDO_ENLACE_EMITIDO', 'OrdenCompra', (string) $id,
                ['estado' => $estado, 'destino' => $destino], null, $ctx['idUsuario']);
            return ['url' => $url, 'destino' => $destino, 'horas' => (int) $this->pedidos->config()['enlace_horas']];
        });
    }

    private function emitirRecepcionManual(array $p, array $ctx): string
    {
        $u = $this->receptor($p);
        if (!$this->puedeEmitirAOtros($ctx) && strcasecmp($ctx['idUsuario'], $u['IdUsuario']) !== 0) {
            throw new PedidosException('El responsable cambió. Actualice el detalle.', 409);
        }
        return $this->crearUrlRecepcion($p, $u, $ctx['idUsuario']);
    }

    private function crearUrlRecepcion(array $p, array $u, ?string $emisor): string
    {
        $token = bin2hex(random_bytes(32));
        $horas = (int) $this->pedidos->config()['enlace_horas'];
        $this->pedidos->model()->crearEnlace((int) $p['IdOrdenCompra'], $u['IdUsuario'], hash('sha256', $token),
            (new \DateTimeImmutable("+{$horas} hours"))->format('c'), $emisor, contacto: ['Email' => $u['Email']]);
        return self::urlBase() . '/o/recepcion/gestion#' . $token;
    }

    public function responsableRecordatorio(array $p): ?array
    {
        $model = $this->pedidos->model();
        $estado = $p['EstadoActual'];
        if (ProveedorEnlaceService::admiteEtapa($estado)) {
            $id = (int) $p['IdProveedor'];
            $correo = $model->proveedor($id)['Email'] ?? null;
            $rol = 'proveedor';
        } elseif ($estado === 'ENTREGADO_A_TRANSPORTISTA' && $p['IdRepartidor']) {
            $id = $p['IdRepartidor'];
            $correo = $model->correoRepartidor($id);
            $rol = 'despacho';
        } elseif (in_array($estado, ['EN_RUTA','ENTREGADO_EN_DESTINO','EN_INSPECCION_RECEPCION','RECEPCION_CONFORME'], true)) {
            try {
                $u = $this->receptor($p);
            } catch (PedidosException) {
                return null;
            }
            $id = $u['IdUsuario'];
            $correo = $u['Email'];
            $rol = 'recepcion';
        } else {
            return null;
        }
        return filter_var($correo, FILTER_VALIDATE_EMAIL)
            ? ['rol'=>$rol, 'clave'=>$rol . ':' . $id, 'correo'=>$correo] : null;
    }

    public function enlaceRecordatorio(array $p, array $destino): string
    {
        if ($this->responsableRecordatorio($p) !== $destino) {
            throw new PedidosException('Cambió el responsable del pedido.', 409);
        }
        if ($destino['rol'] === 'proveedor') {
            return (new ProveedorEnlaceService($this->pedidos))->emitir($p);
        }
        if ($destino['rol'] === 'despacho') {
            $url = $this->emitirInicioDespacho($p);
            if (!$url) {
                throw new PedidosException('Despacho no disponible.', 409);
            }
            return self::urlBase() . '/o/despacho/iniciar#' . basename($url);
        }
        $u = $this->receptor($p);
        if ('recepcion:' . $u['IdUsuario'] !== $destino['clave'] || $u['Email'] !== $destino['correo']) {
            throw new PedidosException('Cambió el responsable de recepción.', 409);
        }
        return $this->crearUrlRecepcion($p, $u, null);
    }

    private function receptor(array $pedido): array
    {
        $u = $this->pedidos->model()->receptorDeObra((int) $pedido['IdObra']);
        if (!$u || !filter_var($u['Email'], FILTER_VALIDATE_EMAIL)) {
            throw new PedidosException('Obra sin responsable activo con correo válido.', 409);
        }
        $ctx = $this->pedidos->contexto($u['IdUsuario']);
        if (!in_array('RECEPCIONISTA', $ctx['actores'], true) || !$this->pedidos->visible($ctx, $pedido)) {
            throw new PedidosException('Responsable sin permiso de recepción.', 403);
        }
        return $u;
    }

    // El worker reconstruye el enlace sin guardar la credencial en la cola ni en el historial.
    private static function tokenRecepcion(int $evento, string $usuario): string
    {
        $secret = getenv('TOKEN_SECRET');
        if (!$secret) {
            throw new \RuntimeException('Falta la configuración de enlaces.');
        }
        return hash_hmac('sha256', 'recepcion:v1:' . $evento . ':' . strtolower($usuario), $secret);
    }

    public function emitirRecepcion(array $pedido, int $evento): int
    {
        $u = $this->receptor($pedido);
        $token = self::tokenRecepcion($evento, $u['IdUsuario']);
        $horas = (int) $this->pedidos->config()['enlace_horas'];
        return $this->pedidos->model()->crearEnlace(
            (int) $pedido['IdOrdenCompra'], $u['IdUsuario'], hash('sha256', $token),
            (new \DateTimeImmutable("+{$horas} hours"))->format('c'), null,
            contacto: ['Email' => $u['Email']], salida: $evento
        );
    }

    public function destinoRecepcion(int $idEnlace, int $evento, string $usuario): array
    {
        $token = self::tokenRecepcion($evento, $usuario);
        $r = $this->resolver($token);
        if ((int) $r['enlace']['IdPedidoEnlace'] !== $idEnlace || (int) $r['enlace']['IdEventoSalida'] !== $evento) {
            throw new PedidosException('Enlace de recepción no disponible.', 404);
        }
        return ['email' => $r['enlace']['CorreoDestino'], 'url' => self::urlBase() . '/o/recepcion/gestion#' . $token];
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

    public function emitirInicioDespacho(array $p): ?string
    {
        $id = (string) ($p['IdRepartidor'] ?? '');
        $model = $this->pedidos->model();
        $entrega = $model->ultimaEntregaTransportista((int) $p['IdOrdenCompra']);
        if (!$entrega || !$this->retiroDisponible($p, $id)) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $horas = (int) $this->pedidos->config()['enlace_horas'];
        $model->crearEnlace((int) $p['IdOrdenCompra'], $id ?: null, hash('sha256', $token),
            (new \DateTimeImmutable("+{$horas} hours"))->format('c'), null, 'INICIO_DESPACHO', null, $entrega);
        Audit::log('QR_DESPACHO_EMITIDO', 'OrdenCompra', (string) $p['IdOrdenCompra'], ['horas' => $horas]);
        return self::urlBase() . '/o/despacho/' . $token;
    }

    private function retiroDisponible(?array $p, string $id): bool
    {
        return $p && $p['EstadoActual'] === 'ENTREGADO_A_TRANSPORTISTA'
            && strcasecmp((string) $p['IdRepartidor'], $id) === 0
            && ($id === '' ? !empty($p['Transportista']) : $this->pedidos->model()->usuarioEsRepartidor($id));
    }

    public function despachoRecibido(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $token)
            && $this->pedidos->model()->qrDespachoRecibido(hash('sha256', $token));
    }

    public function despacho(string $token, ?array $confirmacion = null): array
    {
        $model = $this->pedidos->model();
        return $model->db()->transaction(function () use ($model, $token, $confirmacion) {
            $confirmar = $confirmacion !== null;
            $r = $this->resolver($token, 'INICIO_DESPACHO', $confirmar);
            $p = $model->pedido($r['id'], $confirmar);
            if ($this->despachoRecibido($token)) {
                throw new PedidosException('El despacho ya fue recibido.', 409);
            }
            $usuario = (string) $r['ctx']['idUsuario'];
            if (!$confirmar && $p && $p['EstadoActual'] === 'EN_RUTA'
                && ($usuario === '' || $model->usuarioEsRepartidor($usuario))) {
                return ['iniciado' => true];
            }
            if (!$this->retiroDisponible($p, $usuario)) {
                throw new PedidosException('Este retiro ya no está disponible para iniciar el despacho.', 409);
            }
            if (!$confirmar) {
                return [
                    'numeroOC' => $p['NumeroOC'], 'destino' => $p['ObraNombre'],
                    'ventanaDesde' => PedidosService::iso($p['VentanaDesde']),
                    'ventanaHasta' => PedidosService::iso($p['VentanaHasta']),
                ];
            }
            if (($confirmacion['confirmar'] ?? null) !== true ||
                array_diff_key($confirmacion, array_flip(['token', 'confirmar', 'fechaEstimadaEntrega', 'observaciones']))) {
                throw new PedidosException('Solo se permite confirmar el inicio del despacho.', 422);
            }
            $this->pedidos->transicionar($r['ctx'], $r['id'], [
                'estadoNuevo' => 'EN_RUTA',
                'fechaEstimadaEntrega' => $confirmacion['fechaEstimadaEntrega'] ?? null,
                'observaciones' => $confirmacion['observaciones'] ?? null,
            ], 'ENLACE');
            $model->registrarUsoEnlace((int) $r['enlace']['IdPedidoEnlace']);
            return ['iniciado' => true];
        });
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
    private function resolver(string $token, string $proposito = 'GENERAL', bool $bloquear = false): array
    {
        $noValido = new PedidosException('Este enlace no es válido o venció. Pida uno nuevo.', 404);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            throw $noValido;
        }
        $enlace = $this->pedidos->model()->enlacePorHash(hash('sha256', $token), $proposito, $bloquear);
        if (!$enlace) {
            throw $noValido;
        }
        if ($proposito === 'INICIO_DESPACHO') {
            $model = $this->pedidos->model();
            $p = $model->pedido((int) $enlace['IdOrdenCompra'], $bloquear);
            $evento = $enlace['IdEventoEntrega'];
            if (!$p || ($evento !== null && (int) $evento !== $model->ultimaEntregaTransportista((int) $p['IdOrdenCompra']))
                || ($evento === null && $p['Tipo'] !== 'RETIRO')
                || strcasecmp((string) $p['IdRepartidor'], (string) $enlace['IdUsuario']) !== 0) {
                throw $noValido;
            }
            if (!$enlace['IdUsuario'] && $evento && $p['Transportista']) {
                $ctx = ['esAdmin' => false, 'actores' => ['REPARTIDOR'], 'idUsuario' => null, 'idContacto' => null,
                    'alcance' => ['despacho' => (int) $p['IdOrdenCompra']], 'externo' => 'Entrega:' . $evento];
                return ['enlace' => $enlace, 'ctx' => $ctx, 'id' => (int) $p['IdOrdenCompra']];
            }
        }
        if (!$enlace['IdUsuario']) {
            throw $noValido;
        }
        // La emisión manual también fija el correo, pero no consume el evento único de salida.
        if ($proposito === 'GENERAL' && ($enlace['IdEventoSalida'] !== null || $enlace['CorreoDestino'] !== null)) {
            $id = (int) $enlace['IdOrdenCompra'];
            $pedido = $this->pedidos->model()->pedido($id);
            if (!$pedido) {
                throw $noValido;
            }
            try {
                $u = $this->receptor($pedido);
            } catch (PedidosException) {
                throw $noValido;
            }
            if (strcasecmp($u['IdUsuario'], $enlace['IdUsuario']) !== 0 || strcasecmp($u['Email'], $enlace['CorreoDestino']) !== 0) {
                throw $noValido;
            }
            $ctx = ['idUsuario' => $u['IdUsuario'], 'actores' => ['RECEPCIONISTA'], 'esAdmin' => false,
                'alcance' => ['despacho' => $id], 'idContacto' => null];
            return compact('enlace', 'ctx', 'id');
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

    /** Qué muestra la página: check, formulario, consulta o cerrado. */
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
            $modo = array_reduce($acciones, fn($c, $a) => $c && $a['simple'], true) ? 'CHECK' : 'FORMULARIO';
        }


        return [
            'modo'     => $modo,
            'usuario'  => $this->pedidos->model()->nombreUsuario($r['ctx']['idUsuario']),
            'expiraEn' => PedidosService::iso($r['enlace']['ExpiraEn']),
            'pedido'   => [
                'numeroOC' => $d['numeroOC'], 'estado' => $d['estado'], 'obra' => $d['obra']['nombre'],
                'proveedor' => $d['proveedor']['nombre'], 'ventanaDesde' => $d['ventanaDesde'], 'ventanaHasta' => $d['ventanaHasta'],
                'eta' => $d['fechaEstimadaEntrega'], 'responsableRecepcion' => $d['responsableRecepcion'],
                'riesgo' => $d['riesgo'], 'alertas' => $d['alertas'], 'siguienteActor' => $d['siguienteActor'],
                'inspeccion' => $d['inspeccion'] ?? null,
                'items' => isset($d['inspeccion']) ? array_values(array_filter($d['items'], static fn($i) => $i['despachada'] !== null)) : $d['items'],
                'transportista' => $d['transportista'] ?? null,
                'eventos' => array_slice(array_reverse($d['eventos']), 0, 5),
            ],
            'acciones'     => $acciones,
            'resumen'      => $this->pedidos->respuestaConsulta($d),
        ];
    }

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

        if (isset($in['viaChat']) || isset($in['voz']) || isset($in['viaAgente'])) {
            throw new PedidosException('Confirme el paso desde el formulario.', 422);
        }
        $cuerpo = array_intersect_key($in, array_flip(
            ['transportista', 'fechaEstimadaEntrega', 'observaciones', 'items', 'evidencia']));
        $cuerpo['estadoNuevo'] = $estadoNuevo;
        $res = $this->pedidos->transicionar($r['ctx'], $r['id'], $cuerpo, 'ENLACE');
        $this->pedidos->model()->registrarUsoEnlace((int) $r['enlace']['IdPedidoEnlace']);

        return ['resultado' => $res, 'estado' => $this->estado($token)];
    }
}
