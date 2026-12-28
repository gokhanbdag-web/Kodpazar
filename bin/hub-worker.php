<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,Maintenance,DatabaseLease,Migrations,HttpError};
use KodPazar\Domain\{HubEventOutbox,HubServiceIdentity};

$maintenanceLock=null;$exitCode=0;
try{
    // Keep the shared maintenance lock alive for the entire worker operation.
    $maintenanceLock=Maintenance::enter();
    $config=Config::read();if(!$config)throw new RuntimeException('Not installed.');
    $db=new Database($config);
    if((new Migrations($db,$config['mode']))->pending())throw new RuntimeException('Run migrations first.');
    // Local recovery/operations do not require an externally configured service audience.
    $queue=new HubEventOutbox($db,$config,new HubServiceIdentity($db,'kodpazar.internal'));
    $command=$argv[1]??'recover';
    $result=(new DatabaseLease($db))->run('worker',function()use($queue,$command,$argv){
        if($command==='recover'&&count($argv)===1)return $queue->recoverExpired(100);
        if($command==='--replay'&&count($argv)===4&&$argv[3]==='--confirm'){
            $queue->replay($argv[2],true);return 'replayed';
        }
        if(in_array($command,['--pause-stream','--resume-stream'],true)&&count($argv)===6&&$argv[5]==='--confirm'&&
            ctype_digit($argv[2])&&ctype_digit($argv[3])&&ctype_digit($argv[4])){
            $app=(int)$argv[2];$tenant=(int)$argv[3];$connection=(int)$argv[4];
            if($command==='--pause-stream')$queue->pauseStream($app,$tenant,$connection,true);
            else $queue->resumeStream($app,$tenant,$connection,true);
            return $command==='--pause-stream'?'paused':'resumed';
        }
        throw new InvalidArgumentException('Usage: php bin/hub-worker.php [recover | --replay EVENT_ID --confirm | --pause-stream APP TENANT CONNECTION --confirm | --resume-stream APP TENANT CONNECTION --confirm]');
    },'busy');
    fwrite(STDOUT,'H06 worker: '.(is_int($result)?'expired leases recovered '.$result:$result).PHP_EOL);
}catch(HttpError $e){
    fwrite(STDERR,$e->getMessage().PHP_EOL);$exitCode=2;
}catch(Throwable $e){
    fwrite(STDERR,$e->getMessage().PHP_EOL);$exitCode=1;
}finally{
    if(is_resource($maintenanceLock))fclose($maintenanceLock);
}
exit($exitCode);
