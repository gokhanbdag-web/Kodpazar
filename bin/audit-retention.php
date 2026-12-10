<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,AuditRetention};
if(!isset($argv[1])||!ctype_digit($argv[1])||isset($argv[2])&&$argv[2]!=='--apply'){
    fwrite(STDERR,"Usage: php bin/audit-retention.php DAYS [--apply]\n");exit(2);
}
$lock=isset($argv[2])?\KodPazar\Core\Maintenance::exclusive():null;
try{
$config=Config::read();
if(!$config)exit("Not installed\n");
echo json_encode((new AuditRetention(new Database($config)))->run((int)$argv[1],isset($argv[2])),JSON_THROW_ON_ERROR)."\n";
}finally{if(is_resource($lock))fclose($lock);}
