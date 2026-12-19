<?php
/**
 * ObraSync - Controlador del portal del proveedor (chat web)
 *
 * - GET  /api/portal/chat?desde=ID → mensajes de SU conversación (incremental)
 * - POST /api/portal/chat          → escribe en SU conversación
 *
 * No recibe ids de conversación ni de contacto: todo se resuelve desde la sesión,
 * por lo que un proveedor no puede apuntar a la conversación de otro.
 */

namespace App\Controllers;

use App\Core\Logger;
use App\Services\MensajeriaException;
use App\Services\MensajeriaService;

class PortalController extends BaseController
{
    private MensajeriaService $service;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->service = new MensajeriaService();
    }

    public function leer(): void
    {
        $desde = (int) $this->request->getQuery('desde', 0);
        try {
            $r = $this->service->leerPortal((string) $this->getUserId(), max(0, $desde));
            $this->response->success([
                'contacto'     => $r['contacto'],
                'atencion'     => $r['atencion'],
                'agenteActivo' => $r['agenteActivo'],
                'escribiendo'  => (bool) $r['escribiendo'],
                'mensajes'     => array_map(fn(array $m) => [
                    'id'        => (int) $m['IdMensaje'],
                    'propio'    => $m['Direccion'] === 'ENTRANTE',
                    'remitente' => $m['Direccion'] === 'ENTRANTE' ? 'YO'
                                   : ($m['RemitenteTipo'] === 'AGENTE' ? 'ASISTENTE' : 'EQUIPO'),
                    'cuerpo'    => $m['Cuerpo'],
                    'fecha'     => $m['FechaCreacion'],
                ], $r['mensajes']),
            ]);
        } catch (MensajeriaException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al cargar el chat.');
        }
    }

    public function escribir(): void
    {
        $data = $this->validateRequired(['cuerpo']);
        if ($data === null) return;

        try {
            $r = $this->service->escribirPortal((string) $this->getUserId(), (string) $data['cuerpo'], (string) $this->getUserId());
            $this->response->success(['id' => $r['idMensaje']], 'Mensaje enviado.', 201);
        } catch (MensajeriaException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al enviar el mensaje.');
        }
    }
}
