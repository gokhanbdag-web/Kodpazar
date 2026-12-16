<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__,2).'/app/bootstrap.php';
use KodPazar\Core\{ApiTraffic,Config,Database,HttpError};
use KodPazar\Domain\{Orders,ManualReservations,ReservationExpiry};
use KodPazar\Modules\Worker;
$path=$argv[1];$task=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
$config=Config::read();$db=new Database($config);
touch($path.'.ready');$deadline=microtime(true)+30;
while(!is_file(dirname($path).'/start')){
    if(microtime(true)>$deadline)throw new RuntimeException('Child barrier timeout');
    usleep(10000);
}
try{
    $tenant=(int)($task['tenant']??0);$action=$task['action'];
    if($action==='order'){
        $result=(new Orders($db))->recordMany($tenant,'manual',$task['reference'],[$task['line']],[],$task['status']);
    }elseif($action==='transition'){
        (new Orders($db))->transition($tenant,$task['id'],$task['operation']);$result=true;
    }elseif($action==='expire'){
        $result=(new ReservationExpiry($db))->due($tenant,$task['id']);
    }elseif($action==='release'){
        $result=(new ManualReservations($db))->release($tenant,$task['id']);
    }elseif($action==='quota'){
        $traffic=new ApiTraffic($db,fn()=>$task['time']);$result=0;
        for($i=0;$i<$task['count'];$i++)if($traffic->allow($task['token']))$result++;
    }elseif($action==='core-app-bind'){
        $result=(new \KodPazar\Domain\CoreApplicationBindings($db))->bind($task['operator'],$task['app'],$task['sector'],$task['external'],$task['owner'],$task['request']);
    }elseif($action==='core-app-provision'){
        $result=(new \KodPazar\Domain\CoreApplicationProvisioning($db))->provision($task['principal'],$task['sector'],$task['company'],$task['request']);
    }elseif($action==='hub-assertion'){
        $identity=new \KodPazar\Domain\HubServiceIdentity($db,'hub-race');
        $signature=base64_decode($task['signature'],true);
        if($signature===false)throw new RuntimeException('Invalid fixture signature');
        $result=$db->transaction(fn()=>$identity->consume($task['assertion'],$signature,'connection.read','race-payload'));
    }elseif($action==='worker'){
        $result=(new Worker($db,$config))->runOne();
    }else throw new RuntimeException('Unknown concurrent fixture operation');
    echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR);
}catch(HttpError $e){echo json_encode(['ok'=>false,'status'=>$e->status],JSON_THROW_ON_ERROR);}
