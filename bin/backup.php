<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\InstallationBackup;
try{
    $key=(string)getenv('KODPAZAR_BACKUP_KEY');
    $service=new InstallationBackup();
    if(($argv[1]??'')==='create'&&count($argv)===3){
        echo $service->create($argv[2],$key)."\n";
    }elseif(($argv[1]??'')==='restore'&&count($argv)===4){
        $target=json_decode((string)file_get_contents($argv[3]),true,512,JSON_THROW_ON_ERROR);
        $service->restore($argv[2],$target,$key);
        echo "Restore completed; maintenance remains enabled. Verify before opening access.\n";
    }else{fwrite(STDERR,"Usage: php bin/backup.php create NAME | restore ARCHIVE TARGET_CONFIG_JSON\n");exit(2);}
}catch(Throwable $e){fwrite(STDERR,"Backup operation failed: ".$e->getMessage()."\n");exit(1);}
