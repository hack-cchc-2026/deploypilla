<?php
if (PHP_SAPI!=='cli' || !str_starts_with(getenv('DB_NAME'),'correo_test_')) exit(1);
define('BASE_PATH',dirname(__DIR__));
require BASE_PATH.'/app/Core/Autoloader.php';
App\Core\Autoloader::register();
use App\Services\ConsultaPedidosChat;
putenv('TELEGRAM_USERS={"123":"comprador@demo.cl","456":"proveedor@demo.cl"}');
if(ConsultaPedidosChat::telegram(789,'OC-CV-101')!==null) throw new Exception('Usuario desconocido');
if(str_contains(ConsultaPedidosChat::telegram(456,'OC-CV-101'),'Cerro Verde')) throw new Exception('Permiso incorrecto');
if(!str_contains(ConsultaPedidosChat::telegram(123,'/id'),'123')) throw new Exception('ID');
$date=App\Core\Database::getInstance()->fetchColumn("SELECT CONVERT(varchar(10),VentanaDesde,23) FROM prc.OrdenesCompra WHERE NumeroOC='OC-CV-101'");
$r=ConsultaPedidosChat::telegram(123,"¿Qué llega el $date a Cerro Verde?");
if(!str_contains($r,'40 sacos') || !str_contains($r,'12 tubos')) throw new Exception($r);
echo $r.PHP_EOL;
echo ConsultaPedidosChat::telegram(123,'¿Qué llega el lunes a Cerro Verde?').PHP_EOL;
$bot=new class('fake') extends App\Services\TelegramClient {
    public array $sent=[];
    public function enviarMensaje(int $chatId,string $texto): int {
        $this->sent[]=[$chatId,$texto];
        return count($this->sent);
    }
};
$svc=new App\Services\MensajeriaService();
$method=new ReflectionMethod($svc,'procesarActualizacionTelegram');
foreach(['group','private'] as $tipo) {
    $method->invoke($svc,$bot,['chat'=>['id'=>123,'type'=>$tipo],'from'=>['id'=>123],'text'=>'OC-CV-101']);
}
if(count($bot->sent)!==1 || !str_contains($bot->sent[0][1],'Cerro Verde')) throw new Exception('Fallo de respuesta privada');
echo "Telegram privado OK, grupo ignorado".PHP_EOL;
