<?php
declare(strict_types=1);
use KodPazar\Core\{Database,HttpError};
use KodPazar\Domain\{CoreApplicationRegistry,HubProjectionPolicy,HubServiceIdentity};
use KodPazar\Http\HubManagementApi;

function checkH05Projection(Database $db,array $operator,HubServiceIdentity $identity,callable $call,array $config,int $sector,int $tenant,int $first,int $second,int $category,string $stockGrant,string $grant,string $read): void
{
    $check=static function(bool $ok,string $label):void{
        if(!$ok)throw new RuntimeException('H05 '.$label);
        echo "PASS H05 $label\n";
    };
    $deny=static function(callable $action,int $status,string $label)use($check):void{
        try{$action();}catch(HttpError $e){$check($e->status===$status,$label);return;}
        $check(false,$label);
    };
    $registry=new CoreApplicationRegistry($db);$policy=new HubProjectionPolicy($db);
    $targetCalls=[];$apps=[];
    foreach(['h04-marketplace','h05-marketplace'] as $i=>$module){
        $issuer='h05-target-'.($i+1);
        $app=$registry->register($operator,$issuer,'Independent H05 target '.$i,'1','web_panel');$apps[]=$app;
        $registry->status($operator,$app,1,'active');$registry->grant($operator,$app,$sector,true);
        $kp=sodium_crypto_sign_keypair();
        $key=$identity->rotate($operator,$app,sodium_crypto_sign_publickey($kp));$sk=sodium_crypto_sign_secretkey($kp);
        $policy->registerTarget($operator,$app,$module,true);
        $policy->selectCategory($operator,$app,$category,true,true);
        $targetCalls[]=static function(string $action,array $args)use($db,$issuer,$key,$sk,$config):array{
            $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
            $claim=['issuer'=>$issuer,'audience'=>'h04-fixture','key_id'=>$key,'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$action==='projection-fetch'?'projection.fetch':'projection.close','payload_hash'=>hash('sha256',json_encode(['h05.target',$action,$args],JSON_THROW_ON_ERROR))];
            return (new HubManagementApi($db,$config))->dispatch($action,['assertion'=>$claim,'signature'=>base64_encode(sodium_crypto_sign_detached(HubServiceIdentity::message($claim),$sk)),'arguments'=>$args]);
        };
    }
    $stock=['sku'=>'fixture-001','source_version'=>3,'offered_quantity'=>5,'category_id'=>$category,'product_type'=>'shipping','country'=>'tr'];
    $call($stockGrant,'stock.write','authority-snapshot',$stock);
    $args=['sku'=>'fixture-001','source_version'=>3,'target_connection_id'=>$first,'expected_revision'=>0,'quantity'=>3,'title'=>'Public H05 product','price_minor'=>12345,'currency'=>'TRY'];
    $stage=static fn(array $a)=>$call($grant,'projection.write','projection-stage',$a);
    $deny(fn()=>$stage($args),409,'missing current tariff blocks projection');
    $deny(fn()=>$policy->approveTariff($operator,$apps[0],$category,0,801,2000,false,true),422,'tariff above approved target cap denied');
    $policy->approveTariff($operator,$apps[0],$category,0,400,2000,false,true);
    $release=(int)$db->one('SELECT release_id FROM global_catalog_categories WHERE id=?',[$category])['release_id'];
    $db->execute("INSERT INTO global_catalog_categories(source,source_key,name,active,selectable,release_id) VALUES('h04-fixture','h05-parent','H05 parent fixture',1,0,?)",[$release]);$parent=$db->id();
    $db->execute('UPDATE global_catalog_categories SET parent_id=? WHERE id=?',[$parent,$category]);
    $policy->selectCategory($operator,$apps[1],$parent,true,true);
    $policy->approveTariff($operator,$apps[1],$parent,0,700,2000,true,true);
    $deny(fn()=>$call($read,'projection.write','projection-stage',$args),403,'read grant cannot hold stock');
    $one=$stage($args);
    $again=$stage($args);
    $check($one['ref']===$again['ref']&&$again['duplicate']===true,'exact projection retry leaves single hold');
    $args2=array_replace($args,['target_connection_id'=>$second,'quantity'=>3,'price_minor'=>20000]);
    $deny(fn()=>$stage($args2),409,'shared source cannot exceed offered quantity across targets');
    $args2['quantity']=2;
    $two=$stage($args2);
    $check($one['ref']!==$two['ref'],'independent target refs');
    $request=static fn(array $p)=>['ref'=>$p['ref'],'revision'=>$p['revision'],'digest'=>$p['digest']];
    $a=$targetCalls[0]('projection-fetch',$request($one))['projection'];
    $b=$targetCalls[1]('projection-fetch',$request($two))['projection'];
    $check($a['quantity']===3&&$b['quantity']===2&&$a['category_id']===$category&&$b['category_id']===$category&&$a['price_minor']===12345&&$b['price_minor']===20000&&$a['policy']['tariff']['commission_bps']===400&&$b['policy']['tariff']['commission_bps']===700&&$b['policy']['tariff']['category_id']===$parent,'two separately signed targets get distinct exact prices and tariff snapshots');
    $deny(fn()=>$targetCalls[1]('projection-close',$request($one)),403,'wrong target cannot release hold');
    $deny(fn()=>$stage(array_replace($args,['expected_revision'=>1,'quantity'=>2])),409,'no allocation reduction without remote acknowledgment');
    $deny(fn()=>$stage(array_replace($args,['expected_revision'=>1,'quantity'=>4])),409,'last stock unavailable');
    $call($stockGrant,'stock.write','authority-snapshot',array_replace($stock,['source_version'=>4]));
    $deny(fn()=>$targetCalls[0]('projection-fetch',$request($one)),409,'older source snapshot cannot be fetched');
    $oneNew=$stage(array_replace($args,['source_version'=>4,'expected_revision'=>1,'price_minor'=>13000]));
    $deny(fn()=>$targetCalls[0]('projection-close',$request($one)),409,'stale target receipt cannot free current hold');
    $policy->approveTariff($operator,$apps[0],$category,1,500,2000,false,true);
    $deny(fn()=>$targetCalls[0]('projection-fetch',$request($oneNew)),409,'changed tariff invalidates cached projection');
    $old=json_decode($db->one('SELECT payload_json FROM hub_projection_versions WHERE projection_ref=? AND revision=1',[$one['ref']])['payload_json'],true,32,JSON_THROW_ON_ERROR);
    $check($old['policy']['tariff']['commission_bps']===400&&$old['price_minor']===12345,'historical tariff and price snapshot immutable');
    $closed=$targetCalls[0]('projection-close',$request($oneNew));
    $check($closed['closed']===true&&$closed['duplicate']===false&&$targetCalls[0]('projection-close',$request($oneNew))['duplicate']===true,'exact signed closure safely releases hold once');
    $oneAgain=$stage(array_replace($args,['source_version'=>4,'expected_revision'=>2,'quantity'=>3]));
    $check($oneAgain['revision']===3,'released capacity can be explicitly reassigned');
    $call($grant,'projection.write','source-cutoff',[]);
    $deny(fn()=>$targetCalls[0]('projection-fetch',$request($oneAgain)),403,'source cutoff blocks fetch');
    $deny(fn()=>$call($stockGrant,'stock.write','authority-snapshot',array_replace($stock,['source_version'=>5])),403,'source cutoff blocks new snapshots');
    $held=$db->one("SELECT SUM(quantity) n FROM hub_stock_projections WHERE tenant_id=? AND state='held'",[$tenant]);
    $check((int)$held['n']===5,'cutoff never frees unacknowledged allocations');
    $check($targetCalls[1]('projection-close',$request($two))['closed']===true,'independent target can confirm closure after cutoff');
    $held=$db->one("SELECT SUM(quantity) n FROM hub_stock_projections WHERE tenant_id=? AND state='held'",[$tenant]);
    $check((int)$held['n']===3,'only acknowledged target allocation released');
}
