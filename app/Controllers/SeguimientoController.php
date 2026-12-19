<?php
/**
 * ObraSync - Confirmación pública de consultas de seguimiento (prototipo)
 *
 * Rutas públicas (sin sesión): la autorización es el token de un solo uso del enlace.
 * - GET  /seguimiento/confirmar?t=TOKEN  → muestra el formulario (NO cambia estado)
 * - POST /seguimiento/confirmar          → registra la respuesta
 * Los motivos de rechazo no revelan si el token existió (mensaje genérico salvo "ya respondida" / "vencida").
 */

namespace App\Controllers;

use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Models\MensajeriaModel;
use App\Services\MensajeriaService;

class SeguimientoController
{
    private MensajeriaService $service;

    public function __construct(private Request $request, private Response $response)
    {
        $this->service = new MensajeriaService(new MensajeriaModel());
    }

    public function formulario(): void
    {
        $token = (string) $this->request->getQuery('t', '');
        $this->mostrar($this->service->consultaPublica($token), $token);
    }

    public function confirmar(): void
    {
        $token = (string) $this->request->getBody('t', '');
        $resp  = $this->request->getBody('r', []);
        $comentario = (string) $this->request->getBody('comentario', '');
        try {
            $res = $this->service->responderConsultaPublica($token, is_array($resp) ? $resp : [], $comentario);
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->mostrar(['estado' => 'error'], $token);
            return;
        }
        if ($res === 'ok') {
            $this->mostrar(['estado' => 'gracias'], '');
            return;
        }
        if ($res === 'incompleta' || $res === 'comentario_largo') {
            $this->mostrar($this->service->consultaPublica($token), $token, $res === 'incompleta'
                ? 'Responda Sí o No en todas las preguntas.' : 'El comentario supera los 500 caracteres.');
            return;
        }
        $this->mostrar(['estado' => $res], '');
    }

    private function mostrar(array $r, string $token, ?string $aviso = null): void
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $this->response->setHeader('Referrer-Policy', 'no-referrer');
        $this->response->setHeader('X-Robots-Tag', 'noindex');
        $this->response->view('seguimiento.confirmar', [
            'estado'    => $r['estado'],
            'preguntas' => $r['preguntas'] ?? [],
            'consulta'  => $r['consulta'] ?? null,
            'token'     => $token,
            'aviso'     => $aviso,
        ], in_array($r['estado'], ['ok', 'gracias'], true) ? 200 : 410);
    }
}
