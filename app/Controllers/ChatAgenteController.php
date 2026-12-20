<?php
namespace App\Controllers;

use App\Core\Logger;
use App\Middleware\RBACMiddleware;
use App\Models\ChatAgenteModel;
use App\Services\ChatOpenRouterService;
use App\Services\PedidosException;
use App\Services\PedidosService;

final class ChatAgenteController extends BaseController
{
    public function index(): void
    {
        $this->atender(false);
    }

    public function preguntar(): void
    {
        $this->atender(true);
    }

    private function atender(bool $escribir): void
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        try {
            $usuario = (string) $this->getUserId();
            $pedidos = new PedidosService();
            $roles = array_map('mb_strtolower', $pedidos->model()->rolesDeUsuario($usuario));
            $lectura = array_column(array_filter(RBACMiddleware::getUserPermissions($usuario),
                static fn($p) => $p['metodo_http'] === 'GET'), 'ruta');
            if (!in_array('obrasync-agente', $roles, true) || !$pedidos->model()->usuarioActivo($usuario)
                || array_diff(['/pedidos', '/chat-agente'], $lectura)) {
                throw new PedidosException('No tiene acceso a este chat.', 403);
            }
            $datos = $escribir ? $this->request->getBody() : $this->request->getQuery();
            $id = $datos['id'] ?? null;
            if ($id !== null && (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1)) {
                throw new PedidosException('Conversación no válida.', 422);
            }
            $chat = new ChatAgenteModel();
            if (!$escribir) {
                $this->response->success($id ? $chat->turnos($usuario, (int) $id) : $chat->chats($usuario));
                return;
            }
            $pregunta = is_string($datos['pregunta'] ?? null) ? trim($datos['pregunta']) : '';
            if ($pregunta === '' || mb_strlen($pregunta) > 1000) {
                throw new PedidosException('Escriba una pregunta de hasta 1000 caracteres.', 422);
            }
            $anterior = $id ? $chat->turnos($usuario, (int) $id, true) : [];
            [$respuesta, $contexto] = (new ChatOpenRouterService($pedidos))->responder(
                $pedidos->contexto($usuario), $pregunta, $anterior
            );
            $id = $chat->guardar($usuario, $id ? (int) $id : null, $pregunta, $respuesta, $contexto);
            $this->response->success(compact('id', 'pregunta', 'respuesta') + $contexto);
        } catch (PedidosException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp());
        } catch (\Throwable $e) {
            Logger::warning('No se pudo consultar el chat', ['tipo'=>get_class($e)]);
            $this->response->internalError('No se pudo completar la consulta. Inténtelo de nuevo.');
        }
    }
}
