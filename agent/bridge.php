<?php
// Entrada exclusivamente CLI. La autorización del mensaje se comprueba antes de mutar pedidos.
if (PHP_SAPI !== 'cli') exit(1);
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH.'/app/Core/Autoloader.php';
\App\Core\Autoloader::register();
use App\Core\Database;
use App\Services\PedidosService;
use App\Services\PedidosException;
$_SESSION = [];
$db = Database::getInstance();
$svc = new PedidosService();
$in = json_decode(stream_get_contents(STDIN), true, 64, JSON_THROW_ON_ERROR);
function exigir($cond, $texto) {
    if (!$cond) throw new DomainException($texto);
}
function usuario($email) {
    global $db, $svc;
    $id = $db->fetchColumn('SELECT IdUsuario FROM sis.Usuarios WHERE Activo=1 AND Email=:e', [':e'=>$email]);
    exigir($id, 'Cuenta no registrada o inactiva');
    return $svc->contexto($id);
}
function responderWA($in) {
    global $db,$svc;
    $map = json_decode(getenv('WA_USERS') ?: '{}', true);
    $ctx = usuario($map[$in['phone']] ?? '');
    return ['text'=>\App\Services\ConsultaPedidosChat::consultar($ctx,$in['q'],$in['date']??null)];
}
function aplicar($m,$key) {
    global $db,$svc;
    exigir(empty($m['issue']),$m['issue']??'Revisar');
    exigir($m['trusted'],'Remitente no verificado');
    $a=$m['fields'];
    $sender=$m['sender'];
    $thread=$db->fetchAll("SELECT DISTINCT oc.NumeroOC FROM prc.CorreosAI c JOIN prc.OrdenesCompra oc ON oc.IdOrdenCompra=c.IdOrdenCompra
        WHERE c.Hilo=:h AND c.Estado='APLICADO'",[':h'=>$m['thread']]);
    exigir(count($thread)<=1,'Conversación con múltiples OC');
    $num=$a['oc']??($thread[0]['NumeroOC']??'');
    exigir($num && (!$thread || $thread[0]['NumeroOC']===$num),'OC ausente o distinta del hilo');
    $p=$db->fetchOne('SELECT * FROM prc.OrdenesCompra WITH(UPDLOCK,HOLDLOCK) WHERE NumeroOC=:n',[':n'=>$num]);
    $ctx=usuario($sender);
    $nota=[];
    if(isset($a['proveedor'])) {
        exigir(in_array($sender,array_map('trim',explode(',',strtolower(getenv('OC_BUYERS')))),true)
            && in_array('EMISOR',$ctx['actores'],true),'Emisor no autorizado');
        exigir(!$p,'OC existente. Revisar posible corrección.');
        $obra=$db->fetchAll('SELECT IdObra FROM prc.Obras WHERE Activo=1 AND Nombre=:n',[':n'=>$a['obra']??'']);
        $prov=$db->fetchAll('SELECT IdContacto FROM prc.Contactos WHERE Activo=1 AND Email=:e',[':e'=>$a['proveedor']]);
        exigir(count($obra)===1 && count($prov)===1,'Obra o proveedor sin correspondencia única');
        exigir(in_array('OC',array_column($m['docs'],'type')),'Falta PDF de la OC');
        $created=$svc->crear($ctx,['numeroOC'=>$num,'idObra'=>$obra[0]['IdObra'],'idProveedor'=>$prov[0]['IdContacto'],
            'responsableRecepcion'=>$a['responsable']??null,'plazoPagoDias'=>$a['plazo']??null,
            'ventanaDesde'=>$a['desde']??null,'ventanaHasta'=>$a['hasta']??null,'items'=>$a['items']??[]],'CORREO');
        $id=$created['id'];
        $svc->transicionar($ctx,$id,['estadoNuevo'=>'PENDIENTE_APROBACION'],'CORREO');
        $nota[]='OC importada';
    } else {
        exigir($p && $p['Activo'] && $ctx['idContacto'] && (int)$p['IdProveedor']===$ctx['idContacto']
            && in_array('BODEGA_ORIGEN',$ctx['actores'],true),'Proveedor u orden sin correspondencia');
        $id=(int)$p['IdOrdenCompra'];
        exigir(!in_array($p['EstadoActual'],['BORRADOR','PENDIENTE_APROBACION','RECHAZADA','DEVUELTA_EMISOR','INGRESADO_A_BODEGA'],true),'Revisar aprobación o cierre');
        if(isset($a['obra'])) exigir($db->fetchColumn('SELECT COUNT(*) FROM prc.Obras WHERE IdObra=:id AND Nombre=:n',[':id'=>$p['IdObra'],':n'=>$a['obra']]),'La obra no coincide');
        if(isset($a['eta'])) {
            $prev=$p['FechaEstimadaEntrega'] ?: $p['VentanaDesde'];
            $nota[]='Entrega: '.$prev.' → '.$a['eta'];
            $db->query('UPDATE prc.OrdenesCompra SET FechaEstimadaEntrega=:e,FechaUltimoEvento=SYSDATETIMEOFFSET() WHERE IdOrdenCompra=:id',[':e'=>$a['eta'],':id'=>$id]);
        }
        if(isset($a['estado'])) {
            $data=['estadoNuevo'=>$a['estado'],'observaciones'=>'Confirmado por correo'];
            if(isset($a['cantidades'])) $data['items']=$a['cantidades'];
            if(isset($a['repartidor'])) $data['idRepartidor']=usuario($a['repartidor'])['idUsuario'];
            if(isset($a['guia'])) $data['evidencia']=['numeroGuia'=>$a['guia']];
            if($a['estado']==='ENTREGADO_A_TRANSPORTISTA') exigir(in_array('GUIA',array_column($m['docs'],'type')),'Falta guía PDF');
            $svc->transicionar($ctx,$id,$data,'CORREO');
            $nota[]=$a['estado'];
        }
        exigir(!isset($a['cantidades']) || in_array($a['estado']??'',['EN_PREPARACION','REVISION_CON_DIFERENCIAS'],true),'Cantidades sin transición de stock');
    }
    foreach($m['docs'] as $d) {
        $old=$db->fetchOne('SELECT Huella,Folio FROM prc.DocumentosCorreo WHERE IdOrdenCompra=:i AND Tipo=:t AND (Folio=:f OR Huella=:h)',
            [':i'=>$id,':t'=>$d['type'],':f'=>$d['number'],':h'=>$d['hash']]);
        if ($old) {
            exigir($old['Huella']===$d['hash'] && $old['Folio']===$d['number'],'Documento con versión distinta');
            continue;
        }
        $db->query('INSERT prc.DocumentosCorreo(IdCorreoAI,IdOrdenCompra,Tipo,Folio,Huella) VALUES(:c,:i,:t,:f,:h)',
            [':c'=>$key,':i'=>$id,':t'=>$d['type'],':f'=>$d['number'],':h'=>$d['hash']]);
        $nota[]=$d['type'].' '.$d['number'];
    }
    exigir($nota || $m['docs'],'No se detectó una actualización inequívoca');
    if($nota) {
        $db->query("INSERT prc.PedidosEventos(IdOrdenCompra,EstadoAnterior,EstadoNuevo,RolActor,IdUsuarioActor,CanalOrigen,FechaEstimadaEntrega,Observaciones,EvidenciaJson)
            SELECT IdOrdenCompra,EstadoActual,EstadoActual,'SISTEMA',:u,'CORREO',FechaEstimadaEntrega,:n,:e FROM prc.OrdenesCompra WHERE IdOrdenCompra=:i",
            [':u'=>$ctx['idUsuario'],':i'=>$id,':n'=>mb_substr(implode(' · ',$nota),0,990),':e'=>json_encode(['correo'=>$key,'documentos'=>$m['docs']])]);
        \App\Core\Audit::log('CORREO_OC','OrdenCompra',(string)$id,['correo'=>$key],null,$ctx['idUsuario']);
    }
    return [$id,implode(' · ',$nota) ?: 'Documento duplicado'];
}

function importar($m) {
    global $db;
    return $db->transaction(function() use ($m,$db) {
        $exists=$db->fetchOne('SELECT IdCorreoAI,Estado FROM prc.CorreosAI WITH(UPDLOCK,HOLDLOCK) WHERE Mensaje=:m',[':m'=>$m['id']]);
        if($exists && $exists['Estado']!=='REINTENTAR') return ['status'=>'DUPLICADO'];
        $key=$exists['IdCorreoAI']??$db->fetchColumn("INSERT prc.CorreosAI(Mensaje,Hilo,Remitente,Asunto,Estado,Datos)
            OUTPUT inserted.IdCorreoAI VALUES(:m,:h,:r,:a,'REVISION',:d)",[
            ':m'=>$m['id'],':h'=>$m['thread'],':r'=>mb_substr($m['sender'],0,300),':a'=>mb_substr($m['subject'],0,190),
            ':d'=>json_encode($m,JSON_THROW_ON_ERROR)]);
        try {
            [$id,$reason]=$db->transaction(fn()=>aplicar($m,$key));
            $state='APLICADO';
        } catch (DomainException|PedidosException $e) {
            $state='REVISION';
            $id=null;
            $reason=$e->getMessage();
        }
        $db->query('UPDATE prc.CorreosAI SET Estado=:s,Motivo=:r,IdOrdenCompra=:i,FechaActualizacion=SYSDATETIMEOFFSET() WHERE IdCorreoAI=:k',
            [':s'=>$state,':r'=>mb_substr($reason,0,240),':i'=>$id,':k'=>$key]);
        return ['status'=>$state,'order'=>$id,'reason'=>$reason];
    });
}
try {
    $result=match($in['action']) {
        'mail'=>importar($in['message']),
        'retry'=>array_map(fn($row)=>importar(json_decode($row['Datos'],true)),
            $db->fetchAll("SELECT TOP 10 Datos FROM prc.CorreosAI WHERE Estado='REINTENTAR' ORDER BY IdCorreoAI")),
        'wa'=>responderWA($in),
        default=>throw new DomainException('Acción desconocida')
    };
    echo json_encode($result,JSON_THROW_ON_ERROR);
} catch(DomainException $e) {
    echo json_encode(['text'=>$e->getMessage()]);
} catch(Throwable $e) {
    fwrite(STDERR,get_class($e).' '.$e->getCode().' '.$e->getLine().PHP_EOL);
    if(str_starts_with(getenv('DB_NAME'),'correo_test_')) fwrite(STDERR,$e->getMessage().PHP_EOL);
    exit(1);
}
