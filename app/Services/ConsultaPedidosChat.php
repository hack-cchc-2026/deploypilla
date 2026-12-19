<?php
namespace App\Services;

use App\Core\Database;
use DomainException;

final class ConsultaPedidosChat
{
    private static function exigir($ok, string $error): void
    {
        if (!$ok) throw new DomainException($error);
    }

    public static function telegram(int $chat, string $texto): ?string
    {
        if ($texto === '/id') return 'Tu ID privado de Telegram es '.$chat;
        $map = json_decode(getenv('TELEGRAM_USERS') ?: '{}', true);
        $email = $map[$chat] ?? null;
        if (!is_string($email) || !$email) return null;
        if (preg_match('#^/(start|ayuda)(?:@\w+)?$#iu', trim($texto))) {
            return 'Tu Telegram ya está vinculado a ObraSync. Prueba: ¿Qué materiales llegan a Torre Norte? · Historial OC-2026-00001';
        }
        $db = Database::getInstance();
        $id = $db->fetchColumn('SELECT IdUsuario FROM sis.Usuarios WHERE Email=:e AND Activo=1',[':e'=>$email]);
        if (!$id) return 'Cuenta no habilitada para consultar pedidos.';
        $ctx = (new PedidosService())->contexto($id);
        $fecha = null;
        $hoy = new \DateTimeImmutable('today',new \DateTimeZone('America/Santiago'));
        $q = strtr(mb_strtolower($texto), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u']);
        if (preg_match('/\b(\d{4}-\d{2}-\d{2}|\d{2}\/\d{2}\/\d{4})\b/',$q,$m)) {
            $fmt = str_contains($m[1],'/') ? 'd/m/Y' : 'Y-m-d';
            $dia = \DateTimeImmutable::createFromFormat('!'.$fmt,$m[1]);
            if (!$dia || $dia->format($fmt)!==$m[1]) return 'Indica una fecha válida.';
            $fecha = $dia->format('Y-m-d');
        } elseif (preg_match('/\b(hoy|mañana|lunes|martes|miercoles|jueves|viernes|sabado|domingo)\b/u',$q,$m)) {
            $dias=['lunes','martes','miercoles','jueves','viernes','sabado','domingo'];
            $n=match($m[1]) {
                'hoy'=>0, 'mañana'=>1,
                default=>(array_search($m[1],$dias,true)-(int)$hoy->format('N')+8)%7
            };
            $fecha=$hoy->modify("+$n days")->format('Y-m-d');
        }
        try {
            $respuesta=self::consultar($ctx,$texto,$fecha);
            return mb_strlen($respuesta)>3900 ? mb_substr($respuesta,0,3850)."\nConsulta una OC para más detalle." : $respuesta;
        } catch (DomainException $e) {
            return $e->getMessage();
        }
    }

    public static function consultar(array $ctx, string $pregunta, ?string $fecha): string
    {
        $db=Database::getInstance();
        self::exigir($ctx['alcance']['todos'], 'Solo responsables internos');
        self::exigir($db->fetchColumn("SELECT COUNT(*) FROM sis.UsuariosRoles u JOIN sis.RolesPermisos r ON r.IdRol=u.IdRol
            JOIN sis.PermisosAcciones a ON a.IdPermisoAccion=r.IdPermisoAccion JOIN sis.ModulosRutas m ON m.IdModuloRuta=a.IdModuloRuta
            JOIN sis.Roles rol ON rol.IdRol=u.IdRol WHERE u.IdUsuario=:u AND u.Activo=1 AND rol.Activo=1 AND r.Activo=1 AND a.Activo=1
            AND m.Habilitado=1 AND m.Activo=1 AND m.Ruta='/pedidos' AND a.MetodoHttp='GET'", [':u'=>$ctx['idUsuario']]), 'Sin permiso');
        $q=mb_strtolower($pregunta);
        $obras=array_values(array_filter($db->fetchAll('SELECT IdObra,Nombre FROM prc.Obras WHERE Activo=1'),
            fn($o)=>str_contains($q,mb_strtolower($o['Nombre'])) || str_contains($q,mb_strtolower(preg_replace('/\s*\(demo\)$/i','',$o['Nombre'])))));
        $sql="SELECT oc.IdOrdenCompra,oc.NumeroOC,o.Nombre,oc.EstadoActual,ct.Nombre proveedor,
            CONVERT(varchar(10),COALESCE(oc.FechaEstimadaEntrega,oc.VentanaDesde) AT TIME ZONE 'Pacific SA Standard Time',23) fecha,
            d.Descripcion,d.CantidadSolicitada,d.CantidadDespachada
            FROM prc.OrdenesCompra oc JOIN prc.Obras o ON o.IdObra=oc.IdObra JOIN prc.Contactos ct ON ct.IdContacto=oc.IdProveedor
            JOIN prc.OrdenesCompraDetalle d ON d.IdOrdenCompra=oc.IdOrdenCompra AND d.Activo=1 WHERE oc.Activo=1";
        if (preg_match('/\bOC[-._\/][A-Z0-9._\/-]+/i',$q,$m)) {
            $sql.=' AND oc.NumeroOC=:oc';
            $args=[':oc'=>strtoupper($m[0])];
        } else {
            self::exigir(count($obras)===1,'Indica una obra o el número de OC.');
            $sql.=" AND o.IdObra=:o AND oc.EstadoActual NOT IN ('BORRADOR','RECHAZADA','INGRESADO_A_BODEGA')";
            $args=[':o'=>$obras[0]['IdObra']];
            if ($fecha) {
                $sql.=" AND CONVERT(varchar(10),COALESCE(oc.FechaEstimadaEntrega,oc.VentanaDesde) AT TIME ZONE 'Pacific SA Standard Time',23)=:f";
                $args[':f']=$fecha;
            }
        }
        $lines=[];
        foreach($db->fetchAll($sql.' ORDER BY oc.IdOrdenCompra,d.SKU',$args) as $r) {
            $id=$r['IdOrdenCompra'];
            if (!isset($lines[$id])) {
                $docs=$db->fetchAll('SELECT Tipo,Folio FROM prc.DocumentosCorreo WHERE IdOrdenCompra=:id AND Activo=1',[':id'=>$id]);
                $lines[$id]="{$r['Nombre']} · {$r['fecha']} · {$r['NumeroOC']} · {$r['proveedor']} · ".str_replace('_',' ',$r['EstadoActual']);
                foreach($docs as $doc) if($doc['Tipo']!=='OC') $lines[$id].=" · ".$doc['Folio'];
                if (preg_match('/historial|seguimiento|cambio/u',$q)) {
                    foreach($db->fetchAll('SELECT EstadoNuevo,Observaciones FROM prc.PedidosEventos WHERE IdOrdenCompra=:id AND Activo=1 ORDER BY IdPedidoEvento',[':id'=>$id]) as $e)
                        $lines[$id].="\n".$e['EstadoNuevo'].' '.$e['Observaciones'];
                }
            }
            $lines[$id].="\n".(float)($r['CantidadDespachada']??$r['CantidadSolicitada']).' '.$r['Descripcion'];
            if ($r['CantidadDespachada']!==null && (float)$r['CantidadDespachada']!==(float)$r['CantidadSolicitada'])
                $lines[$id].=' (solicitado: '.(float)$r['CantidadSolicitada'].')';
        }
        return $lines ? implode("\n\n",$lines) : 'No hay pedidos para esa consulta.';
    }
}
