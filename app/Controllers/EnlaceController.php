<?php
/**
 * ObraSync - Acciones operativas por enlace
 *
 * RUTAS PÚBLICAS (sin sesión): la credencial es el token del enlace, que va en el cuerpo de la
 * petición (nunca en la URL de la API). El token solo habilita pasos operativos de UN pedido para
 * UNA persona, vence y se puede revocar (ver EnlacesService).
 *
 * - GET  /o/{token}          → página móvil (la misma para cualquier token: no revela si es válido)
 * - POST /api/enlace/estado  → estado del pedido y modo (CHECK | CHAT | CONSULTA | FINAL)
 * - POST /api/enlace/accion  → ejecuta el paso (check, o propuesta confirmada por la persona)
 */

namespace App\Controllers;

use App\Core\Logger;
use App\Services\EnlacesService;
use App\Services\PedidosException;
use App\Services\ProveedorEnlaceService;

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
        $this->mostrarPagina('enlace');
    }

    public function paginaDespacho(): void
    {
        $this->mostrarPagina('despacho');
    }

    public function promocion(): void
    {
        $this->response->setHeader('Referrer-Policy', 'no-referrer');
        $this->response->view('obrasync');
    }

    private function mostrarPagina(string $vista): void
    {
        // El token viaja en la URL: que no se filtre por Referer ni se guarde en cachés
        $this->response->setHeader('Cache-Control', 'no-store');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Permissions-Policy', 'microphone=()');
        if ($vista === 'despacho' && $this->service->despachoRecibido(basename($this->request->getPath()))) {
            $this->response->redirect('/obrasync');
            return;
        }
        $this->response->view($vista);
    }

    public function paginaProveedor(): void
    {
        $this->mostrarPagina('proveedor');
    }

    public function proveedor(): void
    {
        $this->ejecutar(fn() => $this->response->success((new ProveedorEnlaceService())->gestionar($this->token())), __METHOD__);
    }

    public function qrProveedor(): void
    {
        $this->ejecutar(fn() => $this->response->success((new ProveedorEnlaceService())->qr($this->token())), __METHOD__);
    }

    public function confirmarProveedor(): void
    {
        $this->ejecutar(fn() => $this->response->success(
            (new ProveedorEnlaceService())->gestionar($this->token(), (array) $this->request->getBody())
        ), __METHOD__);
    }

    public function despacho(): void
    {
        $this->ejecutar(fn() => $this->response->success($this->service->despacho($this->token())), __METHOD__);
    }

    public function recepcionDespacho(): void
    {
        $this->ejecutar(fn() => $this->response->success([
            'redirigir' => $this->service->despachoRecibido($this->token()),
        ]), __METHOD__);
    }

    public function iniciarDespacho(): void
    {
        $this->ejecutar(fn() => $this->response->success(
            $this->service->despacho($this->token(), (array) $this->request->getBody())
        ), __METHOD__);
    }

    public function estado(): void
    {
        $this->ejecutar(fn() => $this->response->success($this->service->estado($this->token())), __METHOD__);
    }

    public function accion(): void
    {
        $this->ejecutar(function () {
            $body = $this->request->getBody();
            $r = $this->service->accion($this->token(), is_array($body) ? $body : []);
            $this->response->success($r, 'Cambio registrado.');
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
