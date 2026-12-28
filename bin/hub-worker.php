<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,Maintenance};
use KodPazar\Domain\HubEventOutbox;
use KodPazar\Domain\HubServiceIdentity;

try{$maintenance=Maintenance::enter();}catch(\KodPazar\Core\HttpError $e){exit("Maintenance enabled\n");}
$config=Config::read();if(!$config)exit("Not installed\n");
$db=new Database($config);
if((new \KodPazar\Core\Migrations($db,$config['mode']))->pending())exit("Run migrations first\n");
$audience=$config['hub_audience']??null;
if(!is_string($audience)||$audience==='')exit("Hub audience unavailable\n");
$count=(new \KodPazar\Core\DatabaseLease($db))->run('worker',function()use($db,$config,$audience){
    return (new HubEventOutbox($db,$config,new HubServiceIdentity($db,$audience)))->recoverExpired(100);
},0);
fwrite(STDOUT,'H06 expired leases recovered: '.(int)$count.PHP_EOL);
