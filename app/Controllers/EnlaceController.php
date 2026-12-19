<?php
/**
 * ObraSync - Controlador del orquestador por enlace (check / chat / voz)
 *
 * RUTAS PÚBLICAS (sin sesión): la credencial es el token del enlace, que va en el cuerpo de la
 * petición (nunca en la URL de la API). El token solo habilita pasos operativos de UN pedido para
 * UNA persona, vence y se puede revocar (ver EnlacesService).
 *
 * - GET  /o/{token}          → página móvil (la misma para cualquier token: no revela si es válido)
 * - POST /api/enlace/estado  → estado del pedido y modo (CHECK | CHAT | CONSULTA | FINAL)
 * - POST /api/enlace/chat    → mensaje escrito o dictado → consulta o propuesta (no ejecuta)
 * - POST /api/enlace/accion  → ejecuta el paso (check, o propuesta confirmada por la persona)
 * - POST /api/enlace/hablar  → texto → voz con el modelo de audio (si está configurado)
 * - POST /api/enlace/escuchar → voz → texto con el modelo de audio (si está configurado)
 */

namespace App\Controllers;

use App\Core\Logger;
use App\Services\EnlacesService;
use App\Services\PedidosException;

class EnlaceController extends BaseController
{
    private EnlacesService $service;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->service = new EnlacesService();
    }

    public function pagina(): void
    {
        // El token viaja en la URL: que no se filtre por Referer ni se guarde en cachés
        $this->response->setHeader('Cache-Control', 'no-store');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Permissions-Policy', 'microphone=(self)');
        $this->response->view('enlace');
    }

    public function estado(): void
    {
        $this->ejecutar(fn() => $this->response->success($this->service->estado($this->token())), __METHOD__);
    }

    public function chat(): void
    {
        $this->ejecutar(function () {
            $m = $this->request->getBody('mensajes');
            $this->response->success($this->service->chat($this->token(), is_array($m) ? $m : []));
        }, __METHOD__);
    }

    public function accion(): void
    {
        $this->ejecutar(function () {
            $body = $this->request->getBody();
            $r = $this->service->accion($this->token(), is_array($body) ? $body : []);
            $this->response->success($r, 'Cambio registrado.');
        }, __METHOD__);
    }

    public function hablar(): void
    {
        $this->ejecutar(function () {
            $t = $this->request->getBody('texto');
            $this->response->success($this->service->hablar($this->token(), is_string($t) ? $t : ''));
        }, __METHOD__);
    }

    public function escuchar(): void
    {
        $this->ejecutar(function () {
            $a = $this->request->getBody('audio');
            $this->response->success($this->service->escuchar($this->token(), is_string($a) ? $a : ''));
        }, __METHOD__);
    }

    private function token(): string
    {
        $t = $this->request->getBody('token');
        return is_string($t) ? trim($t) : '';
    }

    private function ejecutar(callable $accion, string $origen): void
    {
        $this->response->setHeader('Cache-Control', 'no-store');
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
