<?php
/**
 * ObraSync - Controlador del módulo Obras (administración y ventanas de entrega)
 *
 * Todas las rutas son autenticadas y pasan por RBAC sobre `/obras` (administrador y Comprador):
 *  - GET    /api/obras            → listado (?q= busca por nombre, dirección o responsable)
 *  - GET    /api/obras?id=N       → obra con sus horarios de recepción y órdenes recientes
 *  - POST   /api/obras            → alta (con sus ventanas de entrega)
 *  - PUT    /api/obras            → edición de la obra y reemplazo de sus horarios
 *  - DELETE /api/obras            → baja lógica (se bloquea con órdenes en curso)
 */

namespace App\Controllers;

use App\Core\Logger;
use App\Services\PedidosException;
use App\Services\PedidosService;
use App\Services\ObrasService;

class ObrasController extends BaseController
{
    private ObrasService $service;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->service = new ObrasService();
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

    public function recepcionistas(): void
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $this->ejecutar(fn() => $this->response->success($this->service->recepcionistas($this->contexto())), __METHOD__);
    }

    /** GET /api/obras/calendario?id=N&semana=YYYY-MM-DD[&excepto=ocId] → horarios y reservas de la semana */
    public function calendario(): void
    {
        $this->ejecutar(function () {
            $s = $this->request->getQuery('semana');
            $x = $this->request->getQuery('excepto');
            $this->response->success($this->service->calendario(
                $this->contexto(), $this->entero($this->request->getQuery('id')), is_string($s) ? $s : null,
                is_string($x) && ctype_digit($x) && (int) $x > 0 ? (int) $x : null
            ));
        }, __METHOD__);
    }

    public function crear(): void
    {
        $this->ejecutar(function () {
            $r = $this->service->crear($this->contexto(), $this->cuerpo());
            $this->response->success($r, 'Obra creada.', 201);
        }, __METHOD__);
    }

    public function actualizar(): void
    {
        $this->ejecutar(function () {
            $b = $this->cuerpo();
            $r = $this->service->actualizar($this->contexto(), $this->entero($b['id'] ?? null), $b);
            $this->response->success($r, 'Obra actualizada.');
        }, __METHOD__);
    }

    public function baja(): void
    {
        $this->ejecutar(function () {
            $r = $this->service->baja($this->contexto(), $this->entero($this->cuerpo()['id'] ?? null));
            $this->response->success($r, 'Obra dada de baja.');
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
        throw new PedidosException('Obra inválida.', 422);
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
