<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database};use KodPazar\Modules\Worker;
try{$maintenance=\KodPazar\Core\Maintenance::enter();}catch(\KodPazar\Core\HttpError $e){exit("Maintenance enabled\n");}
$config=Config::read();if(!$config)exit("Not installed\n");
$lock=fopen(Config::directory().'/worker.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit(0);
$db=new Database($config);
$lease=new \KodPazar\Core\DatabaseLease($db);
$lease->run('worker',function()use($db,$config){
if((new \KodPazar\Core\Migrations($db,$config['mode']))->pending())exit("Run migrations first\n");
if(\KodPazar\Core\Mode::packages($config))(new \KodPazar\Domain\SubscriptionLifecycle($db))->tick();
(new \KodPazar\Domain\ReservationExpiry($db))->tick();
(new \KodPazar\Domain\ManualReservations($db))->tick();
(new \KodPazar\Modules\Schedules($db,new \KodPazar\Modules\Registry($db,$config)))->tick();
if(\KodPazar\Core\Mode::packages($config))(new \KodPazar\Domain\SubscriptionReminders($db))->tick();
$db->execute('DELETE FROM module_action_artifacts WHERE expires_at<=NOW() LIMIT 1000');
$db->execute("UPDATE jobs SET payload=JSON_REMOVE(payload,'$._core_action_files') WHERE status IN ('review','resolved') AND claimed_at<DATE_SUB(NOW(),INTERVAL 30 DAY) AND JSON_CONTAINS_PATH(payload,'one','$._core_action_files') LIMIT 1000");
$worker=new Worker($db,$config);
for($i=0;$i<100;$i++){
    if(!$worker->runOne())break;
}

(new \KodPazar\Modules\ConnectionHealthAlerts($db,new \KodPazar\Modules\Registry($db,$config)))->tick();
(new \KodPazar\Modules\ModuleVersionNotices($db,new \KodPazar\Modules\Registry($db,$config)))->tick();
(new \KodPazar\Domain\NotificationMail($db))->tick();

(new \KodPazar\Domain\OutboundDelivery($db,$config))->tick();

return true;
},false);
