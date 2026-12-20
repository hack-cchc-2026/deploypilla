<?php

namespace App\Services;

use App\Core\Audit;

class ProveedorEnlaceService
{
    private const SIGUIENTE = [
        'APROBADA' => 'EN_REVISION_ORIGEN',
        'EN_REVISION_ORIGEN' => 'EN_PREPARACION',
        'REVISION_CON_DIFERENCIAS' => 'EN_PREPARACION',
        'EN_PREPARACION' => 'EMPACADO',
        'EMPACADO' => 'LISTO_PARA_RETIRO',
        'LISTO_PARA_RETIRO' => 'ENTREGADO_A_TRANSPORTISTA',
    ];

    public function __construct(private PedidosService $pedidos = new PedidosService())
    {
    }

    public static function admiteEtapa(string $estado): bool
    {
        return isset(self::SIGUIENTE[$estado]);
    }

    public function emitir(array $pedido): string
    {
        $model = $this->pedidos->model();
        $contacto = $model->proveedor((int) $pedido['IdProveedor']);
        if (!$contacto || !filter_var($contacto['Email'], FILTER_VALIDATE_EMAIL)) {
            throw new PedidosException('El proveedor no tiene un correo válido.', 422);
        }
        $token = bin2hex(random_bytes(32));
        $horas = (int) $this->pedidos->config()['enlace_horas'];
        $model->crearEnlace((int) $pedido['IdOrdenCompra'], null, hash('sha256', $token),
            (new \DateTimeImmutable("+{$horas} hours"))->format('c'), null, 'PROVEEDOR', $contacto);
        Audit::log('ENLACE_PROVEEDOR_EMITIDO', 'OrdenCompra', (string) $pedido['IdOrdenCompra'],
            ['contacto' => $contacto['IdContacto']]);
        // El fragmento no se envía a los registros HTTP del servidor.
        return EnlacesService::urlBase() . '/o/proveedor/gestion#' . $token;
    }

    public function resolver(string $token, bool $bloquear = false): array
    {
        $model = $this->pedidos->model();
        $e = preg_match('/^[a-f0-9]{64}$/D', $token)
            ? $model->enlacePorHash(hash('sha256', $token), 'PROVEEDOR', $bloquear) : null;
        $p = $e ? $model->pedido((int) $e['IdOrdenCompra'], $bloquear) : null;
        $contacto = $p ? $model->proveedor((int) $p['IdProveedor']) : null;
        if (!$contacto || (int) $contacto['IdContacto'] !== (int) $e['IdContacto']
            || strcasecmp((string) $contacto['Email'], $e['CorreoDestino']) !== 0) {
            throw new PedidosException('El enlace no está disponible. Solicite uno nuevo.', 404);
        }
        return [$e, $p];
    }

    public function qr(string $token): array
    {
        return $this->pedidos->model()->db()->transaction(function () use ($token) {
            [, $p] = $this->resolver($token, true);
            $url = (new EnlacesService($this->pedidos))->emitirInicioDespacho($p);
            if (!$url) {
                throw new PedidosException('No hay un despacho pendiente de inicio.', 409);
            }
            return ['ruta' => parse_url($url, PHP_URL_PATH)];
        });
    }

    public function gestionar(string $token, ?array $datos = null): array
    {
        $model = $this->pedidos->model();
        return $model->db()->transaction(function () use ($model, $token, $datos) {
            [$e, $p] = $this->resolver($token, $datos !== null);
            $id = (int) $p['IdOrdenCompra'];
            $estado = $p['EstadoActual'];
            if ($datos !== null) {
                if (!isset(self::SIGUIENTE[$estado]) || ($datos['etapa'] ?? null) !== $estado) {
                    throw new PedidosException('La etapa cambió. Actualice la página.', 409);
                }
                $entrada = $this->entrada($estado, $datos);
                $contacto = (int) $e['IdContacto'];
                $ctx = ['esAdmin' => false, 'actores' => ['BODEGA_ORIGEN'], 'idUsuario' => null,
                    'idContacto' => $contacto, 'alcance' => ['idContacto' => $contacto], 'externo' => 'Contacto:' . $contacto];
                $this->pedidos->transicionar($ctx, $id, $entrada, 'ENLACE');
                $model->registrarUsoEnlace((int) $e['IdPedidoEnlace']);
                $p = $model->pedido($id);
                $estado = $p['EstadoActual'];
            }
            if (!isset(self::SIGUIENTE[$estado]) && $estado !== 'ENTREGADO_A_TRANSPORTISTA') {
                return ['finalizado' => true];
            }
            $vista = [
                'numero' => $p['NumeroOC'], 'obra' => $p['ObraNombre'], 'estado' => $estado,
                'desde' => PedidosService::iso($p['VentanaDesde']), 'hasta' => PedidosService::iso($p['VentanaHasta']),
                'items' => array_map(static fn($i) => [
                    'sku' => $i['SKU'], 'descripcion' => $i['Descripcion'], 'solicitada' => (float) $i['CantidadSolicitada'],
                    'cantidad' => (float) ($i['CantidadDespachada'] ?? $i['CantidadSolicitada']),
                ], $model->items($id)),
            ];
            if ($estado === 'LISTO_PARA_RETIRO') {
                $vista['repartidores'] = array_map(static fn($u) => [
                    'id' => $u['IdUsuario'], 'nombre' => $u['Nombre'] ?: 'Repartidor registrado',
                ], $model->usuariosConRol('Repartidor'));
            }
            return $vista;
        });
    }

    private function entrada(string $estado, array $d): array
    {
        $campos = match ($estado) {
            'EN_REVISION_ORIGEN' => ['items', 'diferencias'],
            'LISTO_PARA_RETIRO' => ['idRepartidor', 'transportista', 'numeroGuia'],
            default => [],
        };
        if (array_diff(array_keys($d), ['token', 'etapa', 'comentario', ...$campos])) {
            throw new PedidosException('Datos ajenos a esta etapa.', 422);
        }
        foreach (['comentario', 'idRepartidor', 'transportista', 'numeroGuia'] as $campo) {
            if (isset($d[$campo]) && !is_string($d[$campo])) {
                throw new PedidosException('Formato de campo inválido.', 422);
            }
        }
        $in = ['estadoNuevo' => self::SIGUIENTE[$estado], 'observaciones' => trim($d['comentario'] ?? '')];
        if ($estado === 'EN_REVISION_ORIGEN') {
            $in['items'] = $d['items'] ?? [];
            if (($d['diferencias'] ?? false) === true) {
                $in['estadoNuevo'] = 'REVISION_CON_DIFERENCIAS';
                $in['observaciones'] = $in['observaciones'] ?: 'Stock parcial según cantidades informadas.';
            }
        }
        if ($estado === 'REVISION_CON_DIFERENCIAS') {
            $in['observaciones'] = $in['observaciones'] ?: 'Preparación confirmada con las cantidades disponibles.';
        }
        if ($estado === 'LISTO_PARA_RETIRO') {
            $id = trim($d['idRepartidor'] ?? '');
            $nombre = trim($d['transportista'] ?? '');
            if ($id !== '') {
                $model = $this->pedidos->model();
                if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $id) || !$model->usuarioEsRepartidor($id)) {
                    throw new PedidosException('Repartidor no disponible.', 422);
                }
                $nombre = $model->nombreUsuario($id);
                $in['idRepartidor'] = $id;
            }
            if (mb_strlen((string) $nombre) < 2) {
                throw new PedidosException('Indique quién retira la carga.', 422);
            }
            $in['transportista'] = $nombre;
            $in['evidencia'] = ['numeroGuia' => $d['numeroGuia'] ?? null];
        }
        return $in;
    }
}
