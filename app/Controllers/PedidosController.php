<?php
/**
 * ObraSync - Controlador del módulo Pedidos (trazabilidad de órdenes de compra)
 *
 * Todas las rutas están protegidas por Auth → Module → RBAC sobre `/pedidos`. Además, el servicio
 * verifica en el backend la visibilidad por fila y la transición permitida para el rol del usuario:
 * el actor y su rol salen SIEMPRE de la sesión, nunca del cuerpo de la petición.
 *
 * - GET  /api/pedidos                  → lista (filtros: estado, obra, proveedor, q, riesgo, mios, activos)
 * - GET  /api/pedidos/detalle?id=      → cabecera, líneas, línea de tiempo y acciones del usuario
 * - GET  /api/pedidos/catalogos        → obras, proveedores y repartidores para los formularios
 * - GET  /api/pedidos/indicadores      → cumplimiento por proveedor y por obra
 * - POST /api/pedidos                  → crear orden de compra (borrador)
 * - PUT  /api/pedidos                  → editar una orden en borrador o devuelta
 * - POST /api/pedidos/transicion       → ejecutar un cambio de estado
 * - POST /api/pedidos/interpretar      → propuesta de cambio a partir de texto libre (IA, no ejecuta)
 * - POST /api/pedidos/obras            → crear una obra
 */

namespace App\Controllers;

use App\Core\Logger;
use App\Services\EnlacesService;
use App\Services\PedidosAsistente;
use App\Services\PedidosException;
use App\Services\PedidosService;
use App\Services\ProveedoresService;
use App\Services\VozService;

class PedidosController extends BaseController
{
    private PedidosService $service;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->service = new PedidosService();
    }

    // ========================================================
    // LECTURA
    // ========================================================

    public function index(): void
    {
        $this->ejecutar(function () {
            $q = $this->request;
            $estado = strtoupper((string) $q->getQuery('estado', ''));
            $filtros = [
                'estado'    => preg_match('/^[A-Z_]{3,30}$/', $estado) ? $estado : null,
                'obra'      => $this->entero($q->getQuery('obra')),
                'proveedor' => $this->entero($q->getQuery('proveedor')),
                'texto'     => mb_substr(trim((string) $q->getQuery('q', '')), 0, 60) ?: null,
                'riesgo'    => in_array(strtoupper((string) $q->getQuery('riesgo', '')), ['OK', 'EN_RIESGO', 'ATRASADO'], true)
                               ? strtoupper((string) $q->getQuery('riesgo')) : null,
                'mios'      => (string) $q->getQuery('mios', '') === '1',
                'activos'   => (string) $q->getQuery('activos', '') === '1',
            ];
            $this->response->success($this->service->listar($this->contexto(), $filtros));
        }, __METHOD__);
    }

    public function detalle(): void
    {
        $this->ejecutar(function () {
            $id = $this->entero($this->request->getQuery('id'));
            if ($id === null) {
                throw new PedidosException("Falta el parámetro 'id'.", 422);
            }
            $this->response->success($this->service->detalle($this->contexto(), $id));
        }, __METHOD__);
    }

    public function catalogos(): void
    {
        $this->ejecutar(function () {
            $c = $this->service->catalogos($this->contexto());
            $c['asistente'] = (new PedidosAsistente($this->service))->habilitado();
            $c['vozModelo'] = (new VozService())->habilitado();
            $this->response->success($c);
        }, __METHOD__);
    }

    public function indicadores(): void
    {
        $this->ejecutar(function () {
            $this->response->success($this->service->indicadores($this->contexto()));
        }, __METHOD__);
    }

    // ========================================================
    // ESCRITURA
    // ========================================================

    public function store(): void
    {
        $this->ejecutar(function () {
            $r = $this->service->crear($this->contexto(), $this->cuerpo());
            $this->response->success($r, 'Orden de compra creada.', 201);
        }, __METHOD__);
    }

    public function update(): void
    {
        $this->ejecutar(function () {
            $body = $this->cuerpo();
            $id = $this->entero($body['id'] ?? null);
            if ($id === null) {
                throw new PedidosException("Falta el campo 'id'.", 422);
            }
            $this->response->success($this->service->actualizar($this->contexto(), $id, $body), 'Orden actualizada.');
        }, __METHOD__);
    }

    public function transicion(): void
    {
        $this->ejecutar(function () {
            $body = $this->cuerpo();
            $id = $this->entero($body['id'] ?? null);
            if ($id === null) {
                throw new PedidosException("Falta el campo 'id'.", 422);
            }
            // El canal AGENTE_IA solo indica que la propuesta vino del asistente; el actor sigue siendo
            // la persona de la sesión, que la confirmó.
            $canal = (($body['viaAgente'] ?? false) === true) ? 'AGENTE_IA' : 'WEB';
            $r = $this->service->transicionar($this->contexto(), $id, $body, $canal);
            $this->response->success($r, 'Cambio registrado.');
        }, __METHOD__);
    }

    /** POST /api/pedidos/retiros {id (de la orden de compra), ventanaDesde, ventanaHasta, items:[{sku,cantidad}]} */
    public function crearRetiro(): void
    {
        $this->ejecutar(function () {
            $body = $this->cuerpo();
            $id = $this->entero($body['id'] ?? null);
            if ($id === null) {
                throw new PedidosException("Falta el campo 'id' de la orden de compra.", 422);
            }
            $canal = (($body['viaAgente'] ?? false) === true) ? 'AGENTE_IA' : 'WEB';
            $this->response->success($this->service->crearRetiro($this->contexto(), $id, $body, $canal), 'Retiro programado.', 201);
        }, __METHOD__);
    }

    /** POST /api/pedidos/cierre {id, motivo} → cierra la orden de compra aunque quede saldo */
    public function cerrarOrden(): void
    {
        $this->ejecutar(function () {
            $body = $this->cuerpo();
            $id = $this->entero($body['id'] ?? null);
            if ($id === null) {
                throw new PedidosException("Falta el campo 'id'.", 422);
            }
            $this->response->success($this->service->cerrarOrden($this->contexto(), $id, (string) ($body['motivo'] ?? '')), 'Orden de compra cerrada.');
        }, __METHOD__);
    }

    public function interpretar(): void
    {
        $this->ejecutar(function () {
            $texto = (string) ($this->cuerpo()['texto'] ?? '');
            $p = (new PedidosAsistente($this->service))->interpretar($this->contexto(), $texto);
            $this->response->success($p, 'Propuesta lista para confirmar.');
        }, __METHOD__);
    }

    /** GET /api/pedidos/enlace/destinatarios?id= → personas a las que se puede enviar un enlace */
    public function enlaceDestinatarios(): void
    {
        $this->ejecutar(function () {
            $id = $this->entero($this->request->getQuery('id'));
            if ($id === null) {
                throw new PedidosException("Falta el parámetro 'id'.", 422);
            }
            $ctx = $this->contexto();
            $p = $this->service->model()->pedido($id);
            if (!$p || !$this->service->visible($ctx, $p)) {
                throw new PedidosException('Pedido no encontrado.', 404);
            }
            $this->response->success(['destinatarios' => (new EnlacesService($this->service))->destinatarios($ctx, $p)]);
        }, __METHOD__);
    }

    /** POST /api/pedidos/enlace {id, idDestino?} → genera un enlace de acción (el token se muestra una sola vez) */
    public function enlace(): void
    {
        $this->ejecutar(function () {
            $b = $this->cuerpo();
            $id = $this->entero($b['id'] ?? null);
            if ($id === null) {
                throw new PedidosException("Falta el campo 'id'.", 422);
            }
            $destino = isset($b['idDestino']) && is_string($b['idDestino']) ? trim($b['idDestino']) : null;
            $this->response->success((new EnlacesService($this->service))->emitir($this->contexto(), $id, $destino), 'Enlace generado.', 201);
        }, __METHOD__);
    }

    // ---- Alta de proveedores por voz (agente) ----

    /** POST /api/pedidos/proveedores/interpretar {mensajes:[...]} → propuesta (no crea nada) */
    public function proveedorInterpretar(): void
    {
        $this->ejecutar(function () {
            $m = $this->cuerpo()['mensajes'] ?? [];
            $this->response->success((new ProveedoresService($this->service))->interpretar($this->contexto(), is_array($m) ? $m : []));
        }, __METHOD__);
    }

    /** POST /api/pedidos/proveedores {nombre, organizacion, email, crearAcceso} → alta (al confirmar) */
    public function proveedorCrear(): void
    {
        $this->ejecutar(function () {
            $r = (new ProveedoresService($this->service))->crear($this->contexto(), $this->cuerpo());
            $this->response->success($r, 'Proveedor registrado.', 201);
        }, __METHOD__);
    }

    /** POST /api/pedidos/voz/hablar {texto} → audio del modelo de voz (solo quien puede registrar proveedores) */
    public function vozHablar(): void
    {
        $this->ejecutar(function () {
            $this->exigirVoz();
            $t = $this->cuerpo()['texto'] ?? '';
            try {
                $this->response->success(['audio' => (new VozService())->sintetizar(is_string($t) ? $t : ''), 'formato' => 'wav']);
            } catch (\App\Services\MensajeriaException $e) {
                throw new PedidosException($e->getMessage(), $e->codigoHttp() >= 500 ? 503 : 422);
            }
        }, __METHOD__);
    }

    /** POST /api/pedidos/voz/escuchar {audio} → texto transcrito */
    public function vozEscuchar(): void
    {
        $this->ejecutar(function () {
            $this->exigirVoz();
            $a = $this->cuerpo()['audio'] ?? '';
            try {
                $this->response->success(['texto' => (new VozService())->transcribir(is_string($a) ? $a : '')]);
            } catch (\App\Services\MensajeriaException $e) {
                throw new PedidosException($e->getMessage(), $e->codigoHttp() >= 500 ? 503 : 422);
            }
        }, __METHOD__);
    }

    private function exigirVoz(): void
    {
        if (!(new ProveedoresService($this->service))->puedeRegistrar($this->contexto())) {
            throw new PedidosException('No tiene permiso para usar la voz del asistente.', 403);
        }
        if (!(new VozService())->habilitado()) {
            throw new PedidosException('La voz del asistente no está configurada.', 409);
        }
    }

    public function crearObra(): void
    {
        $this->ejecutar(function () {
            $r = $this->service->crearObra($this->contexto(), $this->cuerpo());
            $this->response->success($r, 'Obra creada.', 201);
        }, __METHOD__);
    }

    // ========================================================
    // UTILIDADES
    // ========================================================

    /** Contexto del usuario autenticado (roles, visibilidad). La identidad sale de la sesión. */
    private function contexto(): array
    {
        $id = $this->getUserId();
        if ($id === null || $id === '') {
            throw new PedidosException('Sesión no válida.', 401);
        }
        return $this->service->contexto($id);
    }

    private function cuerpo(): array
    {
        $b = $this->request->getBody();
        return is_array($b) ? $b : [];
    }

    private function entero(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v > 0 ? $v : null;
        }
        return (is_string($v) && ctype_digit($v) && (int) $v > 0) ? (int) $v : null;
    }

    /** Ejecuta una acción traduciendo errores de negocio a respuestas HTTP y registrando los inesperados. */
    private function ejecutar(callable $accion, string $origen): void
    {
        try {
            $accion();
        } catch (PedidosException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp(), $e->errores());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => $origen]);
            $this->response->internalError('Error al procesar la solicitud de pedidos.');
        }
    }
}
