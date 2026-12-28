<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,Maintenance,DatabaseLease,Migrations};
use KodPazar\Domain\{HubEventOutbox,HubServiceIdentity};

try{Maintenance::enter();}catch(\KodPazar\Core\HttpError $e){exit("Maintenance enabled\n");}
$config=Config::read();if(!$config)exit("Not installed\n");
$db=new Database($config);
if((new Migrations($db,$config['mode']))->pending())exit("Run migrations first\n");
$audience=$config['hub_audience']??null;
if(!is_string($audience)||$audience==='')exit("Hub audience unavailable\n");
$queue=new HubEventOutbox($db,$config,new HubServiceIdentity($db,$audience));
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
},0);
fwrite(STDOUT,'H06 worker: '.(is_int($result)?'expired leases recovered '.$result:$result).PHP_EOL);
