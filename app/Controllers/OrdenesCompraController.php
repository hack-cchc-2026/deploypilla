<?php
/**
 * ObraSync - Controlador del módulo Órdenes de compra (documento imprimible)
 *
 * Rutas protegidas por Auth → Module → RBAC sobre `/ordenes-compra` (la página del
 * documento hereda el permiso GET del módulo por prefijo). Además se verifica en el
 * backend la visibilidad por fila con la misma regla del módulo Pedidos.
 *
 * - GET  /api/ordenes-compra           → lista las OC (Tipo COMPRA) visibles para el usuario
 * - GET  /api/ordenes-compra/catalogos → obras, proveedores y permisos para el formulario de emisión
 * - POST /api/ordenes-compra           → emite una OC (delega en PedidosService::crear; nace en BORRADOR)
 * - GET  /ordenes-compra/documento?id= → página imprimible de la OC (estándar CChC-Gemines)
 *   o de la orden de retiro, según el Tipo de la fila
 */

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Logger;
use App\Models\OrdenesCompraModel;
use App\Services\EnlacesService;
use App\Services\PedidosException;
use App\Services\PedidosService;

class OrdenesCompraController extends BaseController
{
    private PedidosService $service;
    private OrdenesCompraModel $model;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->service = new PedidosService();
        $this->model = new OrdenesCompraModel();
    }

    /** GET /api/ordenes-compra?q= — listado de OC (sin retiros) visibles para el usuario. */
    public function index(): void
    {
        $this->ejecutar(function () {
            $texto = mb_substr(trim((string) $this->request->getQuery('q', '')), 0, 60) ?: null;
            $r = $this->service->listar($this->contexto(), ['texto' => $texto]);
            $ordenes = array_values(array_filter(
                $r['pedidos'],
                fn($o) => ($o['tipo'] ?? 'COMPRA') === 'COMPRA'
            ));
            $this->response->success(['ordenes' => $ordenes]);
        }, __METHOD__);
    }

    /** GET /api/ordenes-compra/catalogos — obras, proveedores y permisos para emitir. */
    public function catalogos(): void
    {
        $this->ejecutar(function () {
            $this->response->success($this->service->catalogos($this->contexto()));
        }, __METHOD__);
    }

    /** POST /api/ordenes-compra — emite la OC (misma validación y auditoría que pedidos). */
    public function store(): void
    {
        $this->ejecutar(function () {
            $r = $this->service->crear($this->contexto(), $this->cuerpo());
            $this->response->success($r, 'Orden de compra creada.', 201);
        }, __METHOD__);
    }

    /**
     * GET /ordenes-compra/documento?id= — página imprimible.
     * 404 si la OC no existe o está inactiva; 403 si existe pero no es visible para el usuario.
     */
    public function documento(): void
    {
        try {
            $id = $this->entero($this->request->getQuery('id'));
            $p = $id !== null ? $this->service->model()->pedido($id) : null;
            if ($p === null) {
                $this->response->view('errors.404', [], 404);
                return;
            }
            if (!$this->service->visible($this->contexto(), $p)) {
                $this->response->forbidden('No tiene acceso a esta orden de compra.');
                return;
            }

            $doc = $this->model->documento($id);
            if ($doc === null) {
                $this->response->view('errors.404', [], 404);
                return;
            }

            Audit::log('OC_DOCUMENTO_ABIERTO', 'OrdenCompra', (string) $id, ['numeroOC' => $doc['NumeroOC']]);

            // El documento se imprime o guarda como PDF: que no quede en cachés compartidas
            $this->response->setHeader('Cache-Control', 'no-store');
            $vista = ($doc['Tipo'] ?? 'COMPRA') === 'RETIRO' ? 'ordenes-compra.retiro' : 'ordenes-compra.documento';
            // Retiro listo para ser recogido: QR con el enlace de acción del repartidor (inicio de ruta sin contraseña)
            $qrEnlace = (new EnlacesService($this->service))->emitirInicioDespacho($doc);
            $this->response->view($vista, [
                'oc'    => $doc,
                'items' => $this->service->model()->items($id),
                'qrEnlace' => $qrEnlace,
            ]);
        } catch (PedidosException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp(), $e->errores());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al generar el documento de la orden de compra.');
        }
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
            $this->response->internalError('Error al procesar la solicitud de órdenes de compra.');
        }
    }
}
