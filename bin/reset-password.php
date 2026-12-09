<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{Config,Database,Password,Migrations};

$config=Config::read();
if(!$config||count($argv)!==2){fwrite(STDERR,"Usage: php bin/reset-password.php email < protected-password-input\n");exit(1);}
try {
    $lock=\KodPazar\Core\Maintenance::enter();
    $db=new Database($config);
    if((new Migrations($db,$config['mode']))->pending())throw new RuntimeException('Run migrations first.');
    $password=rtrim((string)fgets(STDIN,256),"\r\n");
    (new Password($db))->recover($argv[1],$password);
    echo "Password reset. Existing sessions invalidated.\n";
} catch(Throwable $e){
    fwrite(STDERR,"Password reset failed.\n");
    exit(1);
}
finally{if(isset($lock)&&is_resource($lock))fclose($lock);}
