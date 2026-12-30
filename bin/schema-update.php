<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
try{
    if($argc!==1)throw new \InvalidArgumentException('Usage: php bin/schema-update.php');
    $result=(new \KodPazar\Core\SchemaUpdate())->run((string)getenv('KODPAZAR_BACKUP_KEY'));
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
    echo "Schema current\n";
}catch(Throwable $e){
    fwrite(STDERR,'Schema update failed: '.get_class($e).PHP_EOL);
    exit(1);
}
