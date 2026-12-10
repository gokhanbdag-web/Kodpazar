<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Maintenance,Mode};
use KodPazar\Http\AdminLoginPath;
if(count($argv)!==2){fwrite(STDERR,"Usage: enable maintenance, then php bin/admin-login-path.php /new/path\n");exit(1);}
try{
    $lock=Maintenance::exclusive();
    try{
        $config=Config::read();
        if(!$config||!Mode::saas($config))throw new RuntimeException('SaaS installation required.');
        $config['admin_login_path']=AdminLoginPath::validate($argv[1]);Config::write($config);
        echo "Administrator entry path updated. Disable maintenance before use.\n";
    }finally{fclose($lock);}
}catch(Throwable $e){fwrite(STDERR,"Path recovery failed.\n");exit(1);}
