<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{CoreUpdate,CoreRelease};
try{
    $service=new CoreUpdate();$action=$argv[1]??'status';
    if($action==='build'&&$argc===4){CoreRelease::build(KP_ROOT,$argv[2],$argv[3]);echo "Release built; sign offline.\n";}
    elseif($action==='prepare'&&$argc===5)echo json_encode($service->prepare($argv[2],(string)file_get_contents($argv[3]),$argv[4],(string)getenv('KODPAZAR_BACKUP_KEY')),JSON_THROW_ON_ERROR)."\n";
    elseif($action==='deploy'&&$argc===2){$service->deploy();echo "Source deployed; run finish in a new PHP process.\n";}
    elseif($action==='finish'&&$argc===2){$service->finish();echo "Updated; maintenance remains enabled.\n";}
    elseif($action==='rollback'&&$argc===2){$service->rollback();echo "Source restored; maintenance remains enabled.\n";}
    elseif($action==='status'&&$argc<=2)echo json_encode($service->status(),JSON_THROW_ON_ERROR)."\n";
    else{fwrite(STDERR,"Usage: php bin/core-update.php build ARCHIVE FROM_VERSION | prepare ARCHIVE SIGNATURE_FILE BACKUP_NAME | deploy | finish | rollback | status\n");exit(2);}
}catch(Throwable $e){fwrite(STDERR,"Core release operation failed: ".$e->getMessage()."\n");exit(1);}
