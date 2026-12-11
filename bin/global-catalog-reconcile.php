<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,Maintenance};
use KodPazar\Domain\GlobalCatalogMatcher;
try{
    $mode=$argv[1]??'';$apply=($argv[2]??'')==='--apply';
    if(!in_array($argv[2]??'',['--preview','--apply'],true))throw new RuntimeException('Use --preview or --apply.');
    $config=Config::read();if(!$config)throw new RuntimeException('Install first.');
    $lock=$apply?Maintenance::exclusive():Maintenance::enter();
    try{
        $matcher=new GlobalCatalogMatcher(new Database($config));
        if($mode==='legacy'&&$argc===4){
            $tenant=\KodPazar\Domain\GlobalProductCatalog::inputId($argv[3]);
            if($tenant===null)throw new RuntimeException('Tenant ID required.');
            $result=$matcher->legacy($tenant,$apply);
        }elseif($mode==='provider'&&$argc===5){
            $file=$argv[4];
            if(!is_file($file)||filesize($file)>16777216)throw new RuntimeException('Provider metadata JSON exceeds limit.');
            $rows=json_decode((string)file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($rows)||array_values($rows)!==$rows)throw new RuntimeException('Expected a list of category records.');
            $result=$matcher->provider($argv[3],$rows,'operator-reviewed-json:'.hash_file('sha256',$file),$apply);
        }else throw new RuntimeException('Usage: legacy --preview|--apply TENANT_ID; provider --preview|--apply MODULE_ID FILE.json');
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
    }finally{fclose($lock);}
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
