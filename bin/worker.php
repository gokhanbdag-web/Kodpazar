<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database};use KodPazar\Modules\Worker;
$config=Config::read();if(!$config)exit("Not installed\n");
$lock=fopen(Config::directory().'/worker.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit(0);
$worker=new Worker(new Database($config),$config);
for($i=0;$i<100&&$worker->runOne();$i++){}
