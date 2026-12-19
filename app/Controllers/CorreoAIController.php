<?php
namespace App\Controllers;
use App\Core\Audit;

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
}
