<?php
namespace App\Controllers;

use App\Models\PedidosModel;
use App\Core\Audit;
use App\Middleware\RBACMiddleware;
use App\Services\AgentePedidos;

final class PedidosController extends BaseController
{
    public function listar(): void
    {
        $this->response->success((new PedidosModel())->piloto());
    }

    public function consultar(): void
    {
        $rbac = new RBACMiddleware($this->request, $this->response);
        if (!$rbac->handle('GET', '/api/pedidos')) return;
        $pregunta = $this->request->getBody('pregunta');
        $ordenes = $this->request->getBody('ordenes');
        if (!is_string($pregunta) || trim($pregunta) === '' || mb_strlen($pregunta) > 500
            || !is_array($ordenes) || !$ordenes || count($ordenes) > 15) {
            $this->response->error('Escribe una pregunta y selecciona entre 1 y 15 pedidos.', 422);
            return;
        }
        $datos = (new PedidosModel())->piloto();
        $pedidos = array_filter($datos['pedidos'], fn($p) => in_array($p['orden'], $ordenes, true));
        if (count($pedidos) !== count($ordenes)) {
            $this->response->error('Actualiza la lista de pedidos y vuelve a intentar.', 422);
            return;
        }
        Audit::log('CONSULTA_IA', 'Pedidos', null, ['cantidad'=>count($pedidos)]);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try {
            $resultado = (new AgentePedidos())->consultar(trim($pregunta), $pedidos);
        } catch (\RuntimeException $e) {
            $this->response->error('Ollama no respondió. Comprueba el servicio y el modelo configurado.', 503);
            return;
        }
        $this->response->success($resultado);
    }
}
