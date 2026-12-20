<?php
/**
 * ObraSync - Controlador del módulo Guías de despacho (revisión de guías recibidas)
 *
 * Rutas protegidas por Auth → Module → RBAC sobre `/guias-despacho` (la página del
 * documento hereda el permiso GET del módulo por prefijo). Además se verifica en el
 * backend la visibilidad por fila de la OC asociada con la misma regla del módulo Pedidos.
 *
 * - GET /api/guias-despacho           → lista las guías (Tipo GUIA) cuya OC es visible
 * - GET /guias-despacho/documento?id= → página imprimible de la guía (formato estándar)
 */

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Logger;
use App\Models\AdjuntosCorreoModel;
use App\Models\GuiasDespachoModel;
use App\Services\PedidosException;
use App\Services\PedidosService;

class GuiasDespachoController extends BaseController
{
    private PedidosService $service;
    private GuiasDespachoModel $model;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->service = new PedidosService();
        $this->model = new GuiasDespachoModel();
    }

    /** GET /api/guias-despacho — guías cuya OC asociada es visible para el usuario. */
    public function index(): void
    {
        $this->ejecutar(function () {
            $ctx = $this->contexto();
            $guias = array_values(array_filter(
                $this->model->listar(),
                fn($g) => $this->service->visible($ctx, $g)
            ));
            $this->response->success(['guias' => $guias]);
        }, __METHOD__);
    }

    /**
     * GET /guias-despacho/documento?id= — página imprimible en formato estándar.
     * 404 si la guía no existe o está inactiva; 403 si su OC no es visible para el usuario.
     */
    public function documento(): void
    {
        try {
            $id = $this->entero($this->request->getQuery('id'));
            $g = $id !== null ? $this->model->guia($id) : null;
            if ($g === null) {
                $this->response->view('errors.404', [], 404);
                return;
            }
            if (!$this->service->visible($this->contexto(), $g)) {
                $this->response->forbidden('No tiene acceso a esta guía de despacho.');
                return;
            }

            Audit::log('GUIA_DOCUMENTO_ABIERTO', 'DocumentoCorreo', (string) $id, [
                'folio' => $g['Folio'], 'numeroOC' => $g['NumeroOC'],
            ]);

            // El documento se imprime o guarda como PDF: que no quede en cachés compartidas
            $this->response->setHeader('Cache-Control', 'no-store');
            $this->response->view('guias-despacho.documento', [
                'g'     => $g,
                'texto' => $this->textoAdjunto($g),
                'adjunto' => (new AdjuntosCorreoModel())->porHuella((string) $g['Huella']),
            ]);
        } catch (PedidosException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp(), $e->errores());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al generar el documento de la guía de despacho.');
        }
    }

    // ========================================================
    // UTILIDADES
    // ========================================================

    /**
     * Texto extraído del PDF de la guía: se enlaza el adjunto del correo
     * cuyo hash coincide con la huella registrada del documento.
     */
    private function textoAdjunto(array $g): ?string
    {
        $datos = json_decode((string) ($g['Datos'] ?? ''), true);
        foreach (($datos['attachments'] ?? []) as $a) {
            if (is_array($a) && ($a['hash'] ?? null) === $g['Huella'] && !empty($a['text'])) {
                return (string) $a['text'];
            }
        }
        return null;
    }

    /** Contexto del usuario autenticado (roles, visibilidad). La identidad sale de la sesión. */
    private function contexto(): array
    {
        $id = $this->getUserId();
        if ($id === null || $id === '') {
            throw new PedidosException('Sesión no válida.', 401);
        }
        return $this->service->contexto($id);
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
            $this->response->internalError('Error al procesar la solicitud de guías de despacho.');
        }
    }
}
