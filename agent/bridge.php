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
        // El correo verificado del emisor ya es la autorización: aprobación
        // automática del sistema (rol SISTEMA), sin paso de aprobador humano.
        $svc->transicionar($svc->contextoSistema(),$id,
            ['estadoNuevo'=>'APROBADA','observaciones'=>'Aprobación automática por ingreso por correo'],'CORREO');
        $nota[]='OC importada';
    } else {
        $esProveedor=$p && $p['Activo'] && $ctx['idContacto'] && (int)$p['IdProveedor']===$ctx['idContacto']
            && in_array('BODEGA_ORIGEN',$ctx['actores'],true);
        if(!$esProveedor && $p && $p['Activo'] && $svc->puedeActuarComo($ctx,'RECEPCIONISTA',$p)) {
            // Recepcionista: confirma la recepción del despacho por correo (acuse con copia al buzón)
            $id=(int)$p['IdOrdenCompra'];
            exigir(isset($a['estado']) && in_array($a['estado'],['ENTREGADO_EN_DESTINO','REVISION_CON_DIFERENCIAS'],true),
                'Recepción por correo solo puede informar: ENTREGADO_EN_DESTINO o REVISION_CON_DIFERENCIAS');
            $data=['estadoNuevo'=>$a['estado'],'observaciones'=>$a['observaciones']??'Recepción informada por correo'];
            if(isset($a['cantidades'])) $data['items']=$a['cantidades'];
            $svc->transicionar($ctx,$id,$data,'CORREO');
            $nota[]=$a['estado'];
        } else {
        exigir($esProveedor,'Proveedor u orden sin correspondencia');
        $id=(int)$p['IdOrdenCompra'];
        exigir(!in_array($p['EstadoActual'],['BORRADOR','PENDIENTE_APROBACION','RECHAZADA','DEVUELTA_EMISOR','INGRESADO_A_BODEGA'],true),'Revisar aprobación o cierre');

        // Orden de retiro recibida: se crea a nombre del emisor de la OC (canal CORREO)
        // y desde ahí las novedades del hilo se aplican al retiro, no a la OC padre.
        if(isset($a['retiro'])) {
            $retiro=$db->fetchOne("SELECT * FROM prc.OrdenesCompra WHERE NumeroOC=:n AND Activo=1",[':n'=>$a['retiro']]);
            if(!$retiro) {
                exigir(in_array('RETIRO',array_column($m['docs'],'type')),'Retiro sin documento adjunto');
                $ritems=[];
                foreach(($a['items']??[]) as $it) $ritems[]=['sku'=>$it['sku'],'cantidad'=>$it['cantidad']];
                if(!$ritems) foreach(($a['cantidades']??[]) as $it) $ritems[]=['sku'=>$it['sku'],'cantidad'=>$it['cantidadDespachada']];
                $cre=$svc->crearRetiro($svc->contexto((string)$p['IdEmisor']),$id,['items'=>$ritems,
                    'ventanaDesde'=>$a['desde']??null,'ventanaHasta'=>$a['hasta']??null,
                    'responsableRecepcion'=>$a['responsable']??null,
                    'observaciones'=>'Orden de retiro '.$a['retiro'].' recibida por correo'],'CORREO');
                $retiro=$db->fetchOne("SELECT * FROM prc.OrdenesCompra WHERE IdOrdenCompra=:i",[':i'=>$cre['id']]);
                $nota[]='Retiro '.$cre['numeroOC'].' creado';
            }
            $p=$retiro;
            $id=(int)$retiro['IdOrdenCompra'];
            exigir(!in_array($p['EstadoActual'],['RECHAZADA','INGRESADO_A_BODEGA','CERRADA'],true),'Retiro cerrado');
        }
        if(isset($a['obra'])) exigir($db->fetchColumn('SELECT COUNT(*) FROM prc.Obras WHERE IdObra=:id AND Nombre=:n',[':id'=>$p['IdObra'],':n'=>$a['obra']]),'La obra no coincide');
        if(isset($a['eta'])) {
            $prev=$p['FechaEstimadaEntrega'] ?: $p['VentanaDesde'];
            $nota[]='Entrega: '.$prev.' → '.$a['eta'];
            $db->query('UPDATE prc.OrdenesCompra SET FechaEstimadaEntrega=:e,FechaUltimoEvento=SYSDATETIMEOFFSET() WHERE IdOrdenCompra=:id',[':e'=>$a['eta'],':id'=>$id]);
        }
        if(isset($a['estado'])) {
            $data=['estadoNuevo'=>$a['estado'],'observaciones'=>'Confirmado por correo'];
            if(isset($a['cantidades'])) $data['items']=$a['cantidades'];
            if(isset($a['transportista'])) $data['transportista']=$a['transportista'];
            if(isset($a['repartidor'])) {
                $ctxRep=usuario($a['repartidor']);
                $data['idRepartidor']=$ctxRep['idUsuario'];
                if(!isset($data['transportista'])) {
                    $perf=$db->fetchOne('SELECT Nombres,Apellidos FROM sis.UsuariosPerfiles WHERE IdUsuario=:u',[':u'=>$ctxRep['idUsuario']]);
                    $data['transportista']=trim(($perf['Nombres']??'').' '.($perf['Apellidos']??'')) ?: $a['repartidor'];
                }
            }
            if(isset($a['guia'])) $data['evidencia']=['numeroGuia'=>$a['guia']];
            if($a['estado']==='ENTREGADO_A_TRANSPORTISTA') exigir(in_array('GUIA',array_column($m['docs'],'type')),'Falta guía PDF');
            $svc->transicionar($ctx,$id,$data,'CORREO');
            $nota[]=$a['estado'];
        }
        exigir(!isset($a['cantidades']) || in_array($a['estado']??'',['EN_PREPARACION','REVISION_CON_DIFERENCIAS'],true),'Cantidades sin transición de stock');
        }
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

// Guarda los binarios de los adjuntos que el agente incluyó en `content` (base64).
// El JSON del correo guardado en Datos NO lleva el binario: solo hash, nombre y texto.
function guardarAdjuntos($m,$key,$id) {
    global $db;
    foreach(($m['attachments']??[]) as $att){
        $bin=isset($att['content'])?base64_decode((string)$att['content'],true):false;
        if($bin===false||$bin==='') continue;
        $db->query("INSERT prc.AdjuntosCorreo(IdCorreoAI,IdOrdenCompra,NombreArchivo,ContentType,TamanoBytes,Hash,Contenido,UsuarioCreacion)
            VALUES(:c,:o,:n,'application/pdf',:s,:h,CONVERT(VARBINARY(MAX),:b,2),'correo-ai')",
            [':c'=>$key,':o'=>$id,':n'=>mb_substr($att['name']??'adjunto.pdf',0,200),':s'=>strlen($bin),
             ':h'=>$att['hash']??hash('sha256',$bin),':b'=>bin2hex($bin)]);
    }
}

// Acuse de recibo al remitente, en el mismo hilo. Mejor esfuerzo: un fallo de
// SMTP nunca revierte lo aplicado — solo queda en el registro del worker.
function acuse($m,$status,$id,$reason) {
    global $db;
    if(in_array($status,['DUPLICADO','OMITIDO'],true) || !empty($m['ack'])) return;
    $to=strtolower(trim((string)($m['sender']??'')));
    if(!$to || !filter_var($to,FILTER_VALIDATE_EMAIL)) return;
    $propio=strtolower(trim((string)getenv('MAIL_USER')));
    $buzon=strtolower(trim((string)(getenv('GMAIL_MAILBOX') ?: getenv('GRAPH_MAILBOX'))));
    if(($propio!=='' && $to===$propio) || ($buzon!=='' && $to===$buzon)) return;
    $cfg=require BASE_PATH.'/config/mensajeria.php';
    if(empty($cfg['email']['habilitado'])) return;
    $c=$cfg['email'];
    $doc=$id ? (string)($db->fetchColumn('SELECT NumeroOC FROM prc.OrdenesCompra WHERE IdOrdenCompra=:i',[':i'=>$id])?:'') : '';
    if($status==='APLICADO') {
        $texto="Su correo fue procesado por ObraSync.\n\n"
            .($doc!=='' ? "Orden: {$doc}\n" : '')
            ."Resultado: {$reason}\n\n"
            ."Para mantener la trazabilidad logística:\n"
            ."- Responda siempre en este mismo hilo (así la novedad queda asociada a la orden).\n"
            ."- Adjunte los documentos en PDF legible (orden, retiro, guía de despacho).\n"
            ."- Indique el folio del documento de forma visible.";
    } else {
        $texto="Su correo no pudo aplicarse en ObraSync y quedó para revisión manual.\n\n"
            ."Motivo: {$reason}\n\n"
            ."Para que ingrese correctamente:\n"
            ."- Responda en el hilo original de la orden de compra.\n"
            ."- Adjunte el documento en PDF legible y con su folio visible.\n"
            ."- Si informa cantidades, hágalo por SKU.\n"
            ."- Si el correo no le corresponde, no requiere acción.";
    }
    try {
        $smtp=new App\Services\SmtpClient($c['smtp_host'],$c['smtp_port'],$c['usuario'],$c['password'],$c['remitente_nombre']);
        $inReply=trim((string)($m['messageId']??''));
        $asunto='RE: '.(trim((string)($m['subject']??'')) ?: 'Su correo a ObraSync');
        $smtp->enviar($to,$asunto,$texto,$inReply!==''?$inReply:null,$inReply!==''?$inReply:null,null,['X-ObraSync-Ack'=>'1']);
        fwrite(STDERR,"[SGR] [INFO] Acuse enviado a {$to} ({$status})\n");
    } catch (Throwable $e) {
        fwrite(STDERR,'[SGR] [ERROR] Acuse no enviado: '.$e->getMessage()."\n");
    }
}

function importar($m) {
    global $db;
    $res=$db->transaction(function() use ($m,$db) {
        $exists=$db->fetchOne('SELECT IdCorreoAI,Estado FROM prc.CorreosAI WITH(UPDLOCK,HOLDLOCK) WHERE Mensaje=:m',[':m'=>$m['id']]);
        if($exists && $exists['Estado']!=='REINTENTAR') return ['status'=>'DUPLICADO'];
        $mJson=$m;
        foreach($mJson['attachments']??[] as &$aa) unset($aa['content']);   // el binario va a AdjuntosCorreo, no a Datos
        unset($aa);
        $key=$exists['IdCorreoAI']??$db->fetchColumn("INSERT prc.CorreosAI(Mensaje,Hilo,Remitente,Asunto,Estado,Datos)
            OUTPUT inserted.IdCorreoAI VALUES(:m,:h,:r,:a,'REVISION',:d)",[
            ':m'=>$m['id'],':h'=>$m['thread'],':r'=>mb_substr($m['sender'],0,300),':a'=>mb_substr($m['subject'],0,190),
            ':d'=>json_encode($mJson,JSON_THROW_ON_ERROR)]);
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
        guardarAdjuntos($m,$key,$id);
        return ['status'=>$state,'order'=>$id,'reason'=>$reason];
    });
    acuse($m,$res['status']??'',$res['order']??null,$res['reason']??'');
    return $res;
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
