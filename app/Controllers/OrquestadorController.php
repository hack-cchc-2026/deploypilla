<?php
/**
 * ObraSync - Controlador del módulo Orquestador (órdenes de compra por conversación desde un enlace)
 *
 * Gestión (autenticada, RBAC sobre `/orquestador`: administrador y Comprador):
 *  - GET    /api/orquestador          → enlaces y a quién se puede enviar uno
 *  - POST   /api/orquestador/enlace   → generar un enlace (el token se muestra una sola vez)
 *  - DELETE /api/orquestador          → revocar un enlace
 *
 * Uso del enlace (PÚBLICO: la credencial es el token, que va en el cuerpo de la petición):
 *  - GET  /c/{token}                  → página de la conversación (igual para cualquier token)
 *  - POST /api/orquestador/estado     → saludo, borrador y pendiente
 *  - POST /api/orquestador/chat       → un mensaje (escrito o dictado)
 *  - POST /api/orquestador/accion     → confirmar o cancelar lo pendiente
 *  - POST /api/orquestador/hablar     → texto → voz (modelo de audio)
 *  - POST /api/orquestador/escuchar   → voz → texto (modelo de audio)
 */

namespace App\Controllers;

use App\Core\Logger;
use App\Services\OrquestadorService;
use App\Services\PedidosException;

class OrquestadorController extends BaseController
{
    private OrquestadorService $service;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->service = new OrquestadorService();
    }

    // ---- Gestión (autenticada) ----

    public function index(): void
    {
        $this->ejecutar(fn() => $this->response->success($this->service->listar($this->contexto())), __METHOD__);
    }

    /** GET /api/orquestador/ordenes[?idUsuario=] → órdenes en borrador o devueltas que se pueden asociar a un enlace nuevo */
    public function ordenes(): void
    {
        $this->ejecutar(function () {
            $u = $this->request->getQuery('idUsuario');
            $this->response->success($this->service->ordenesEditables($this->contexto(), is_string($u) ? trim($u) : null));
        }, __METHOD__);
    }

    /** GET /api/orquestador/abrir?id=N → URL de un enlace que sigue vigente (solo quien lo emitió, el destinatario o un administrador) */
    public function abrir(): void
    {
        $this->ejecutar(function () {
            $id = $this->request->getQuery('id');
            if (!is_string($id) || !ctype_digit($id) || (int) $id <= 0) {
                throw new PedidosException("Falta el parámetro 'id'.", 422);
            }
            $this->response->setHeader('Cache-Control', 'no-store');
            $this->response->success($this->service->abrir($this->contexto(), (int) $id));
        }, __METHOD__);
    }

    public function emitir(): void
    {
        $this->ejecutar(function () {
            $b = $this->cuerpo();
            $destino = isset($b['idDestino']) && is_string($b['idDestino']) ? trim($b['idDestino']) : null;
            $etiqueta = isset($b['etiqueta']) && is_string($b['etiqueta']) ? $b['etiqueta'] : null;
            $o = $b['idOrden'] ?? null;
            if ($o !== null && $o !== '' && !(is_int($o) && $o > 0) && !(is_string($o) && ctype_digit($o) && (int) $o > 0)) {
                throw new PedidosException('Orden inválida.', 422);
            }
            $idOrden = $o !== null && $o !== '' ? (int) $o : null;
            $this->response->success($this->service->emitir($this->contexto(), $destino, $etiqueta, $idOrden), 'Enlace generado.', 201);
        }, __METHOD__);
    }

    public function revocar(): void
    {
        $this->ejecutar(function () {
            $id = $this->cuerpo()['id'] ?? null;
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                throw new PedidosException("Falta el campo 'id'.", 422);
            }
            $this->service->revocar($this->contexto(), (int) $id);
            $this->response->success(null, 'Enlace revocado.');
        }, __METHOD__);
    }

    // ---- Uso del enlace (público) ----

    public function pagina(): void
    {
        // El token viaja en la URL: que no se filtre por Referer ni se guarde en cachés
        $this->response->setHeader('Cache-Control', 'no-store');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Permissions-Policy', 'microphone=(self)');
        $this->response->view('orquestador');
    }

    public function estado(): void
    {
        $this->publico(fn() => $this->response->success($this->service->estado($this->token())), __METHOD__);
    }

    public function chat(): void
    {
        $this->publico(function () {
            $t = $this->request->getBody('texto');
            $this->response->success($this->service->chat($this->token(), is_string($t) ? $t : ''));
        }, __METHOD__);
    }

    public function accion(): void
    {
        $this->publico(function () {
            $a = $this->request->getBody('tipo');
            $this->response->success($this->service->accion($this->token(), is_string($a) ? $a : ''));
        }, __METHOD__);
    }

    public function hablar(): void
    {
        $this->publico(function () {
            $t = $this->request->getBody('texto');
            $this->response->success($this->service->hablar($this->token(), is_string($t) ? $t : ''));
        }, __METHOD__);
    }

    public function escuchar(): void
    {
        $this->publico(function () {
            $a = $this->request->getBody('audio');
            $this->response->success($this->service->escuchar($this->token(), is_string($a) ? $a : ''));
        }, __METHOD__);
    }

    // ---- Utilidades ----

    private function token(): string
    {
        $t = $this->request->getBody('token');
        return is_string($t) ? trim($t) : '';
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
        return (new \App\Services\PedidosService())->contexto($id);
    }

    private function publico(callable $accion, string $origen): void
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $this->ejecutar($accion, $origen);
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
