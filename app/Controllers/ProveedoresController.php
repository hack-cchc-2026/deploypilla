<?php
/**
 * ObraSync - Controlador del módulo Proveedores (administración de la ficha)
 *
 * Todas las rutas son autenticadas y pasan por RBAC sobre `/proveedores` (administrador y Comprador):
 *  - GET    /api/proveedores            → listado (?q= busca por nombre, empresa, correo, RUT o rubro)
 *  - GET    /api/proveedores?id=N       → ficha con sus órdenes recientes
 *  - POST   /api/proveedores            → alta (solo un administrador puede pedir además la cuenta del portal)
 *  - PUT    /api/proveedores            → edición de la ficha
 *  - DELETE /api/proveedores            → baja lógica (se bloquea con órdenes en curso)
 */

namespace App\Controllers;

use App\Core\Logger;
use App\Services\PedidosException;
use App\Services\PedidosService;
use App\Services\ProveedoresService;

class ProveedoresController extends BaseController
{
    private ProveedoresService $service;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->service = new ProveedoresService();
    }

    public function index(): void
    {
        $this->ejecutar(function () {
            $id = $this->request->getQuery('id');
            if ($id !== null && $id !== '') {
                $this->response->success($this->service->detalle($this->contexto(), $this->entero($id)));
                return;
            }
            $q = $this->request->getQuery('q');
            $this->response->success($this->service->listar($this->contexto(), is_string($q) ? $q : null));
        }, __METHOD__);
    }

    public function crear(): void
    {
        $this->ejecutar(function () {
            $r = $this->service->crear($this->contexto(), $this->cuerpo());
            $this->response->success($r, 'Proveedor registrado.', 201);
        }, __METHOD__);
    }

    public function actualizar(): void
    {
        $this->ejecutar(function () {
            $b = $this->cuerpo();
            $r = $this->service->actualizar($this->contexto(), $this->entero($b['id'] ?? null), $b);
            $this->response->success($r, 'Proveedor actualizado.');
        }, __METHOD__);
    }

    public function baja(): void
    {
        $this->ejecutar(function () {
            $r = $this->service->baja($this->contexto(), $this->entero($this->cuerpo()['id'] ?? null));
            $this->response->success($r, 'Proveedor dado de baja.');
        }, __METHOD__);
    }

    // ---- Utilidades ----

    private function entero(mixed $v): int
    {
        if (is_int($v) && $v > 0) {
            return $v;
        }
        if (is_string($v) && ctype_digit($v) && (int) $v > 0) {
            return (int) $v;
        }
        throw new PedidosException('Proveedor inválido.', 422);
    }

    private function cuerpo(): array
    {
        $b = $this->request->getBody();
        return is_array($b) ? $b : [];
    }

    /** Contexto del usuario autenticado. La identidad sale de la sesión. */
    private function contexto(): array
    {
        $id = $this->getUserId();
        if ($id === null || $id === '') {
            throw new PedidosException('Sesión no válida.', 401);
        }
        return (new PedidosService())->contexto($id);
    }

    private function ejecutar(callable $accion, string $origen): void
    {
        try {
            $accion();
        } catch (PedidosException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp(), $e->errores());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => $origen]);
            $this->response->internalError('Error al procesar la solicitud.');
        }
    }
}
