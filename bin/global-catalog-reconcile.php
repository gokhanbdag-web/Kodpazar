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
        if($mode==='legacy'&&in_array($argc,[4,5],true)){
            $tenant=\KodPazar\Domain\GlobalProductCatalog::inputId($argv[3]);
            $after=isset($argv[4])?\KodPazar\Domain\GlobalProductCatalog::inputId($argv[4]):0;
            if($tenant===null||$after===null)throw new RuntimeException('Tenant and cursor required.');
            $result=$matcher->legacy($tenant,$apply,$after);
        }elseif($mode==='legacy-values'&&in_array($argc,[4,5],true)){
            $tenant=\KodPazar\Domain\GlobalProductCatalog::inputId($argv[3]);
            $after=isset($argv[4])?\KodPazar\Domain\GlobalProductCatalog::inputId($argv[4]):0;
            if($tenant===null||$after===null)throw new RuntimeException('Tenant and cursor required.');
            $result=(new \KodPazar\Domain\GlobalCatalogLegacyValues(new Database($config)))->batch($tenant,$after,$apply);
        }elseif($mode==='brand-create'&&$argc===4&&$apply){
            $result=['brand_id'=>(new \KodPazar\Domain\GlobalCatalogBrands(new Database($config)))->create($argv[3])];
        }elseif($mode==='brand-approve'&&$argc===4&&$apply){
            $file=$argv[3];
            if(!is_file($file)||filesize($file)>1048576)throw new RuntimeException('Reviewed brand metadata required.');
            $raw=(string)file_get_contents($file);$m=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            $id=\KodPazar\Domain\GlobalProductCatalog::inputId($m['brand_id']??null);
            if($id===null||!is_string($m['provider']??null)||!is_string($m['external_id']??null))throw new RuntimeException('Exact brand mapping identity required.');
            (new \KodPazar\Domain\GlobalCatalogBrands(new Database($config)))->approve($id,$m['provider'],$m['external_id'],hash('sha256',$raw));
            $result=['brand_id'=>$id,'live_api_verified'=>false];
        }elseif($mode==='brand-revoke'&&$argc===6&&$apply){
            $id=\KodPazar\Domain\GlobalProductCatalog::inputId($argv[3]);
            if($id===null)throw new RuntimeException('Brand ID required.');
            (new \KodPazar\Domain\GlobalCatalogBrands(new Database($config)))->revoke($id,$argv[4],$argv[5]);
            $result=['revoked_brand_id'=>$id,'provider'=>$argv[4]];
        }elseif($mode==='brand-legacy'&&$argc===5){
            $tenant=\KodPazar\Domain\GlobalProductCatalog::inputId($argv[3]);$product=\KodPazar\Domain\GlobalProductCatalog::inputId($argv[4]);
            if($tenant===null||$product===null)throw new RuntimeException('Tenant and product required.');
            $result=['ready'=>(new \KodPazar\Domain\GlobalCatalogBrands(new Database($config)))->legacy($tenant,$product,$apply)];
        }elseif($mode==='activate'&&$argc===3){
            $cutover=new \KodPazar\Domain\GlobalCatalogCutover(new Database($config));
            $result=$apply?$cutover->activate():$cutover->readiness();
            if($apply&&!($result['activated']??false)){
                echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
                exit(2);
            }
        }elseif(in_array($mode,['approve-mapping','reapprove-mapping'],true)&&$argc===5&&$apply){
            $id=\KodPazar\Domain\GlobalProductCatalog::inputId($argv[3]);
            $file=$argv[4];
            if($id===null||!is_file($file)||filesize($file)>16777216)throw new RuntimeException('Mapping metadata required.');
            $raw=(string)file_get_contents($file);
            $metadata=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($metadata)||!is_array($metadata['schema']??null)||!is_array($metadata['attributes']??null))throw new RuntimeException('Review schema and attribute mappings first.');
            $db=new Database($config);
            $candidate=$db->one('SELECT provider,category_id,external_id FROM global_catalog_provider_categories WHERE id=?',[$id]);
            if(!$candidate||($metadata['provider']??null)!==$candidate['provider']||($metadata['external_id']??null)!==$candidate['external_id']||(string)($metadata['category_id']??'')!==(string)$candidate['category_id'])throw new RuntimeException('Evidence must identify the exact candidate.');
            $previous=$metadata['previous_evidence_sha256']??null;
            if($mode==='reapprove-mapping'&&!is_string($previous))throw new RuntimeException('Prior approved evidence digest required.');
            if($mode==='approve-mapping'&&$previous!==null)throw new RuntimeException('Use explicit reapprove-mapping for prior evidence.');
            (new \KodPazar\Domain\GlobalCatalogMappings($db))->approve($id,$metadata['schema'],$metadata['attributes'],hash('sha256',$raw),$previous);
            $result=['approved_candidate'=>$id,'evidence_sha256'=>hash('sha256',$raw),'live_api_verified'=>false];
        }elseif($mode==='revoke-mapping'&&$argc===4&&$apply){
            $id=\KodPazar\Domain\GlobalProductCatalog::inputId($argv[3]);
            if($id===null)throw new RuntimeException('Mapping ID required.');
            (new \KodPazar\Domain\GlobalCatalogMappings(new Database($config)))->revoke($id);
            $result=['revoked'=>$id];
        }elseif($mode==='provider'&&$argc===5){
            $file=$argv[4];
            if(!is_file($file)||filesize($file)>16777216)throw new RuntimeException('Provider metadata JSON exceeds limit.');
            $rows=json_decode((string)file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($rows)||array_values($rows)!==$rows)throw new RuntimeException('Expected a list of category records.');
            $result=$matcher->provider($argv[3],$rows,'operator-reviewed-json:'.hash_file('sha256',$file),$apply);
        }else throw new RuntimeException('Usage: legacy --preview|--apply TENANT_ID [AFTER]; legacy-values --preview|--apply TENANT_ID [AFTER]; provider --preview|--apply MODULE_ID FILE.json');
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
    }finally{fclose($lock);}
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
