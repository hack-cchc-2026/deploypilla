<?php
namespace App\Controllers;
use App\Core\Audit;
use App\Core\Logger;
use App\Middleware\RBACMiddleware;
use App\Models\AdjuntosCorreoModel;
use App\Services\PedidosService;

final class CorreoAIController extends BaseController
{
    public function index(): void
    {
        $data = $this->db->fetchOne("SELECT COUNT(*) Total,
            COUNT(CASE WHEN Estado='REVISION' THEN 1 END) Pendientes,
            COUNT(CASE WHEN Estado='APLICADO' THEN 1 END) Aplicados FROM prc.CorreosAI WHERE Activo=1");
        $alerts = $this->db->fetchAll("SELECT oc.NumeroOC, oc.EstadoActual,
            CASE WHEN oc.VentanaHasta<SYSDATETIMEOFFSET() THEN 1 ELSE 0 END Atraso,
            CASE WHEN oc.FechaEstimadaEntrega IS NOT NULL AND (oc.FechaEstimadaEntrega<oc.VentanaDesde
              OR oc.FechaEstimadaEntrega>oc.VentanaHasta) THEN 1 ELSE 0 END Cambio,
            CASE WHEN oc.EstadoActual IN ('LISTO_PARA_RETIRO','ENTREGADO_A_TRANSPORTISTA','EN_RUTA')
              AND NOT EXISTS (SELECT 1 FROM prc.DocumentosCorreo d WHERE d.IdOrdenCompra=oc.IdOrdenCompra AND Tipo='RETIRO') THEN 1 ELSE 0 END SinRetiro,
            CASE WHEN oc.EstadoActual IN ('ENTREGADO_A_TRANSPORTISTA','EN_RUTA','REPROGRAMADO')
              AND NOT EXISTS (SELECT 1 FROM prc.DocumentosCorreo d WHERE d.IdOrdenCompra=oc.IdOrdenCompra AND Tipo='GUIA') THEN 1 ELSE 0 END SinGuia
            FROM prc.OrdenesCompra oc WHERE Activo=1 AND EstadoActual NOT IN ('RECHAZADA','INGRESADO_A_BODEGA','ENTREGADO_EN_DESTINO')
            AND EXISTS (SELECT 1 FROM prc.CorreosAI c WHERE c.IdOrdenCompra=oc.IdOrdenCompra)");
        $data['alertas']=array_values(array_filter($alerts,fn($a)=>$a['Atraso']||$a['Cambio']||$a['SinRetiro']||$a['SinGuia']));
        if (!$this->request->getQuery('resumen')) {
            $data['mensajes']=$this->db->fetchAll("SELECT TOP 100 c.IdCorreoAI,c.Remitente,c.Asunto,c.Estado,c.Motivo,c.FechaCreacion,
                oc.NumeroOC,LEFT(JSON_VALUE(c.Datos,'$.body'),1000) Extracto,JSON_QUERY(c.Datos,'$.fields') Campos,
                JSON_QUERY(c.Datos,'$.attachments') Adjuntos,JSON_QUERY(c.Datos,'$.suggestion') Sugerencia
                FROM prc.CorreosAI c LEFT JOIN prc.OrdenesCompra oc ON oc.IdOrdenCompra=c.IdOrdenCompra
                WHERE c.Activo=1 ORDER BY CASE WHEN c.Estado='REVISION' THEN 0 ELSE 1 END, c.IdCorreoAI DESC");
            $adjModelo = new AdjuntosCorreoModel();
            foreach ($data['mensajes'] as &$m) {
                $m['AdjuntosArchivos'] = $adjModelo->porCorreo((int) $m['IdCorreoAI']);
            }
            unset($m);
        }
        $this->response->success($data);
    }

    public function revisar(): void
    {
        $id=(int)$this->request->getBody('id');
        $estado=$this->request->getBody('estado');
        if (!in_array($estado,['REINTENTAR','RESUELTO'],true) || !$id) {
            $this->response->error('Acción no válida.',422);
            return;
        }
        $changed=$this->db->query("UPDATE prc.CorreosAI SET Estado=:s,FechaActualizacion=SYSDATETIMEOFFSET()
            WHERE IdCorreoAI=:i AND Estado='REVISION' AND Activo=1",[':s'=>$estado,':i'=>$id]);
        if ($changed->rowCount()!==1) {
            $this->response->error('El mensaje ya fue revisado.',409);
            return;
        }
        Audit::log('CORREO_REVISION','CorreoAI',(string)$id,['estado'=>$estado]);
        $this->response->success(['estado'=>$estado]);
    }

    /**
     * GET /correo-ai/adjunto?id= — descarga/muestra un adjunto almacenado.
     * Ruta auth-only (sin RBAC de módulo): el acceso se verifica aquí —
     * si el adjunto tiene OC enlazada exige la visibilidad por fila;
     * si no, exige permiso GET sobre el módulo de su padre
     * (/correo-ai para el agente, /mensajeria para IMAP).
     */
    public function adjunto(): void
    {
        try {
            $id = (int) ($this->request->getQuery('id') ?? 0);
            $modelo = new AdjuntosCorreoModel();
            $a = $id > 0 ? $modelo->adjunto($id) : null;
            if ($a === null) {
                $this->response->notFound('Adjunto no encontrado.');
                return;
            }
            $idUsuario = $this->getUserId();
            if (!$idUsuario) {
                $this->response->unauthorized();
                return;
            }

            if (!empty($a['IdOrdenCompra'])) {
                $svc = new PedidosService();
                $p = $svc->model()->pedido((int) $a['IdOrdenCompra']);
                if ($p === null || !$svc->visible($svc->contexto((string) $idUsuario), $p)) {
                    $this->response->forbidden('No tiene acceso a este adjunto.');
                    return;
                }
            } else {
                $modulo = $a['IdCorreoAI'] !== null ? '/correo-ai' : '/mensajeria';
                $ok = false;
                foreach (RBACMiddleware::getUserPermissions((string) $idUsuario) as $perm) {
                    if (($perm['metodo_http'] ?? '') === 'GET' && ($perm['ruta'] ?? '') === $modulo) {
                        $ok = true;
                        break;
                    }
                }
                if (!$ok) {
                    $this->response->forbidden('No tiene acceso a este adjunto.');
                    return;
                }
            }

            $bin = $modelo->contenido($id);
            if ($bin === null) {
                $this->response->notFound('Adjunto no encontrado.');
                return;
            }
            Audit::log('ADJUNTO_CORREO_DESCARGADO', 'AdjuntoCorreo', (string) $id, ['nombre' => $a['NombreArchivo']]);
            $this->response->setHeader('Cache-Control', 'no-store');
            $this->response->binary($bin, (string) $a['ContentType'], (string) $a['NombreArchivo']);
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al descargar el adjunto.');
        }
    }
}
