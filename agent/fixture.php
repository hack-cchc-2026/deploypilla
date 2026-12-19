<?php
if (PHP_SAPI!=='cli'||!preg_match('/^correo_test_[a-z0-9_]+$/',getenv('DB_NAME'))) exit(1);
define('BASE_PATH',dirname(__DIR__));
require BASE_PATH.'/app/Core/Autoloader.php';
\App\Core\Autoloader::register();
$_SESSION=[];
$db=App\Core\Database::getInstance();
if ($db->fetchColumn('SELECT DB_NAME()')!==getenv('DB_NAME')) exit(2);
$svc=new App\Services\PedidosService();
$ctx=function($email)use($db,$svc) {
    return $svc->contexto($db->fetchColumn('SELECT IdUsuario FROM sis.Usuarios WHERE Email=:e',[':e'=>$email]));
};
switch($argv[1]){
case 'obra':
    $svc->crearObra($ctx('comprador@demo.cl'),['nombre'=>'Cerro Verde','direccion'=>'Santiago']);
    break;
case 'approve':
    $svc->transicionar($ctx('aprobador@demo.cl'),(int)$argv[2],['estadoNuevo'=>'APROBADA']);
    break;
case 'check':
    $p=$db->fetchOne("SELECT IdOrdenCompra,EstadoActual FROM prc.OrdenesCompra WHERE NumeroOC='OC-CV-101'");
    $id=$p['IdOrdenCompra'];
    echo json_encode([
        'estado'=>$p['EstadoActual'],
        'eventos'=>$db->fetchColumn("SELECT COUNT(*) FROM prc.PedidosEventos WHERE IdOrdenCompra=:i AND CanalOrigen='CORREO'",[':i'=>$id]),
        'docs'=>$db->fetchColumn("SELECT COUNT(*) FROM prc.DocumentosCorreo WHERE IdOrdenCompra=:i",[':i'=>$id]),
        'revisiones'=>$db->fetchColumn("SELECT COUNT(*) FROM prc.CorreosAI WHERE Estado='REVISION'"),
        'total'=>$db->fetchColumn("SELECT COUNT(*) FROM prc.OrdenesCompra WHERE NumeroOC='OC-CV-101'"),
        'lista'=>count($svc->listar($ctx('comprador@demo.cl'),['texto'=>'Cerro Verde'])['pedidos'])
    ]);
}
