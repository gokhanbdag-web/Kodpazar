<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{Config,Database,Migrations};

$config=Config::read();
if(!$config){fwrite(STDERR,"Not installed\n");exit(1);}
$maintenance=\KodPazar\Core\Maintenance::exclusive();
$lock=fopen(Config::directory().'/worker.lock','c');
if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"Worker is running\n");exit(1);}
try {
    foreach((new Migrations(new Database($config),$config['mode']))->apply() as $version) {
        echo "Applied $version\n";
    }
    echo "Schema current\n";
} finally {
    flock($lock,LOCK_UN);
    fclose($lock);
    fclose($maintenance);
}
