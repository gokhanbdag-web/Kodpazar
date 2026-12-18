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
            $claim=['issuer'=>$issuer,'audience'=>'h04-fixture','key_id'=>$key,'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>str_starts_with($action,'catalog-')?'catalog.read':($action==='projection-fetch'?'projection.fetch':'projection.close'),'payload_hash'=>hash('sha256',json_encode([str_starts_with($action,'catalog-')?'h05.catalog':'h05.target',$action,$args],JSON_THROW_ON_ERROR))];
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
    // Bootstrap is independently authenticated and exposes only selected nodes and their paths.
    $catalogArgs=['after'=>0,'limit'=>1];
    $p0=$targetCalls[0]('catalog-categories',$catalogArgs);
    $p1=$targetCalls[1]('catalog-categories',$catalogArgs);
    $check(count($p0['categories'])===1&&$p0['next_after']===null&&array_column($p0['categories'][0]['path'],'id')===[$parent,$category]&&$p0['categories'][0]['path'][0]['selectable']===false,'catalog leaf export includes structural ancestor without selecting it');
    $check(count($p1['categories'])===1&&$p1['next_after']===$category&&$p1['target_app_id']!==$p0['target_app_id'],'catalog pagination isolated by independently signed target');
    $p2=$targetCalls[1]('catalog-categories',['after'=>$p1['next_after'],'limit'=>1]);
    $check(count($p2['categories'])===1&&$p2['categories'][0]['category_id']===$parent&&$p2['next_after']===null,'catalog keyset cursor reaches second explicit selection exactly once');
    $scopeArgs=['selected_category_id'=>$category,'category_id'=>$parent,'scope_revision'=>$p0['categories'][0]['scope_revision'],'after'=>0,'limit'=>2];
    $check($targetCalls[0]('catalog-attributes',$scopeArgs)['attributes']===[],'structural ancestor schema can be read through selected path');
    $deny(fn()=>$targetCalls[0]('catalog-attributes',array_replace($scopeArgs,['selected_category_id'=>$parent])),403,'structural ancestor alone is not selected scope');
    $deny(fn()=>$targetCalls[0]('catalog-attributes',array_replace($scopeArgs,['scope_revision'=>99])),409,'stale catalog scope revision rejected');
    $deny(fn()=>$targetCalls[0]('catalog-categories',['after'=>0,'limit'=>101]),422,'catalog page size bounded');
    $deny(fn()=>$targetCalls[0]('catalog-categories',['after'=>0,'limit'=>1,'target_app_id'=>$apps[1]]),422,'catalog cannot supply another target identity');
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
    // Central enum/variant definitions have stable IDs and cannot be invented by the seller.
    $db->execute("INSERT INTO global_catalog_attributes(source,source_key,name,data_type,active,release_id) VALUES('h04-fixture','h05-color','H05 color','enum',1,?)",[$release]);$attribute=$db->id();
    $db->execute("INSERT INTO global_catalog_values(attribute_id,source_key,name,active,release_id) VALUES(?,'red','H05 red',1,?)",[$attribute,$release]);$red=$db->id();
    $db->execute("INSERT INTO global_catalog_values(attribute_id,source_key,name,active,release_id) VALUES(?,'blue','H05 blue',1,?)",[$attribute,$release]);$blue=$db->id();
    $db->execute('INSERT INTO global_catalog_category_attributes(category_id,attribute_id,required,variation,active) VALUES(?,?,1,1,1)',[$category,$attribute]);
    $leafArgs=array_replace($scopeArgs,['category_id'=>$category,'limit'=>1]);
    $attrs=$targetCalls[0]('catalog-attributes',$leafArgs);
    $check(count($attrs['attributes'])===1&&$attrs['attributes'][0]['attribute_id']===$attribute&&$attrs['attributes'][0]['required']&&$attrs['attributes'][0]['variation']&&$attrs['next_after']===null,'catalog provides required and variation rule with stable attribute ID');
    $valueArgs=$leafArgs+['attribute_id'=>$attribute];
    $vpage=$targetCalls[0]('catalog-values',$valueArgs);
    $vnext=$targetCalls[0]('catalog-values',array_replace($valueArgs,['after'=>$vpage['next_after']]));
    $check($vpage['values'][0]['id']===$red&&$vpage['next_after']===$red&&$vnext['values'][0]['id']===$blue&&$vnext['next_after']===null,'enum values independently paged in stable ID order');
    $deny(fn()=>$targetCalls[0]('catalog-values',array_replace($valueArgs,['category_id'=>$parent])),403,'attribute cannot be read outside its exact category rule');
    // A large category only approved for the first target. Never grant second target from taxonomy ancestry.
    $db->execute("INSERT INTO global_catalog_categories(source,source_key,parent_id,name,active,selectable,release_id) VALUES('h04-fixture','h05-large',?,'H05 large schema fixture',1,1,?)",[$parent,$release]);$large=$db->id();
    $db->execute("INSERT INTO global_catalog_attributes(source,source_key,name,data_type,active,release_id) VALUES('h04-fixture','h05-large-enum','H05 large enum','enum',1,?)",[$release]);$largeAttr=$db->id();
    $db->execute('INSERT INTO global_catalog_category_attributes(category_id,attribute_id,required,variation,active) VALUES(?,?,1,0,1)',[$large,$largeAttr]);
    $params=[];$values=[];
    for($i=1;$i<=502;$i++){$values[]='(?,?,?,1,?)';array_push($params,$largeAttr,'v-'.$i,'Value '.$i,$release);}
    $db->execute('INSERT INTO global_catalog_values(attribute_id,source_key,name,active,release_id) VALUES'.implode(',',$values),$params);
    $policy->selectCategory($operator,$apps[0],$large,true,true);
    $largeArgs=['selected_category_id'=>$large,'category_id'=>$large,'scope_revision'=>1,'after'=>0,'limit'=>100,'attribute_id'=>$largeAttr];
    $deny(fn()=>$targetCalls[1]('catalog-values',$largeArgs),403,'target with selected ancestor cannot read unselected sibling taxonomy');
    $seenValues=[];
    do{
        $chunk=$targetCalls[0]('catalog-values',$largeArgs);
        foreach($chunk['values'] as $value)$seenValues[]=$value['id'];
        $largeArgs['after']=$chunk['next_after'];
    }while($largeArgs['after']!==null&&count($seenValues)<=502);
    $check(count($seenValues)===502&&count(array_unique($seenValues))===502,'large enum exports all 502 values without truncation or duplication');
    $policy->selectCategory($operator,$apps[0],$large,false,true);
    $deny(fn()=>$targetCalls[0]('catalog-values',array_replace($largeArgs,['after'=>0])),403,'revoked catalog scope denies the next request');
    $policy->selectCategory($operator,$apps[0],$large,true,true);
    $deny(fn()=>$targetCalls[0]('catalog-values',array_replace($largeArgs,['after'=>0])),409,'reselected category invalidates old scope revision');
    $policy->selectCategory($operator,$apps[0],$large,false,true);
    $variantStock=array_replace($stock,['sku'=>'variant-one','source_version'=>1,'offered_quantity'=>1]);
    $call($stockGrant,'stock.write','authority-snapshot',$variantStock);
    $call($stockGrant,'stock.write','authority-snapshot',array_replace($variantStock,['sku'=>'variant-two']));
    $variant=array_replace($args,['sku'=>'variant-one','source_version'=>1,'expected_revision'=>0,'quantity'=>1]);
    $deny(fn()=>$stage($variant),422,'required central variation cannot be omitted');
    $variant['product_ref']='public-model';
    $variant['attributes']=[['attribute_id'=>$attribute,'value_id'=>$red]];
    $v1=$stage($variant);
    $v1response=$targetCalls[0]('projection-fetch',$request($v1))['projection'];
    $check($v1response['product_ref']==='public-model'&&$v1response['attributes']===$variant['attributes']&&$v1response['policy']['variation_values']===$variant['attributes']&&count($v1response['policy']['category_path'][1]['attributes'][0]['values'])===2,'target receives central enum schema and exact product/variant IDs');
    $variant2=array_replace($variant,['sku'=>'variant-two']);
    $deny(fn()=>$stage($variant2),409,'same central variation combination cannot claim another SKU');
    $variant2['attributes']=[['attribute_id'=>$attribute,'value_id'=>$blue]];
    $v2=$stage($variant2);
    $check($v2['ref']!==$v1['ref'],'second valid variation is independently mapped and held');
    $check($targetCalls[0]('projection-close',$request($v1))['closed']===true&&$targetCalls[0]('projection-close',$request($v2))['closed']===true,'variant holds retain independent signed closure');
    $call($grant,'projection.write','source-cutoff',[]);
    $deny(fn()=>$targetCalls[0]('projection-fetch',$request($oneAgain)),403,'source cutoff blocks fetch');
    $deny(fn()=>$call($stockGrant,'stock.write','authority-snapshot',array_replace($stock,['source_version'=>5])),403,'source cutoff blocks new snapshots');
    $held=$db->one("SELECT SUM(quantity) n FROM hub_stock_projections WHERE tenant_id=? AND state='held'",[$tenant]);
    $check((int)$held['n']===5,'cutoff never frees unacknowledged allocations');
    $check($targetCalls[1]('projection-close',$request($two))['closed']===true,'independent target can confirm closure after cutoff');
    $held=$db->one("SELECT SUM(quantity) n FROM hub_stock_projections WHERE tenant_id=? AND state='held'",[$tenant]);
    $check((int)$held['n']===3,'only acknowledged target allocation released');
    $report=$call($grant,'projection.write','source-reconcile',['sku'=>'fixture-001']);
    $check($report['cutoff']===true&&$report['source_version']===4&&$report['held_quantity']===3&&count($report['records'])===2&&$report['records'][1]['state']==='closed'&&$report['records'][1]['closed_at']!==null,'source sees exact current holds and acknowledged closure after cutoff');
    $duplicate=$registry->register($operator,'h05-shared-key-fixture','H05 shared key negative','1','web_panel');
    $registry->status($operator,$duplicate,1,'active');
    $shared=$db->one('SELECT public_key FROM hub_service_keys WHERE app_id=? AND active=1',[$apps[0]])['public_key'];
    $ownKey=sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
    $ownId=$identity->rotate($operator,$duplicate,$ownKey);
    $before=$db->one('SELECT revision FROM hub_applications WHERE id=?',[$duplicate]);
    $deny(fn()=>$identity->rotate($operator,$duplicate,$shared),409,'shared service key rejected at registration, not an unhandled DB error');
    $check($db->one('SELECT revision FROM hub_applications WHERE id=?',[$duplicate])===$before&&$db->one('SELECT public_key FROM hub_service_keys WHERE app_id=? AND key_id=? AND active=1',[$duplicate,$ownId])['public_key']===$ownKey,'duplicate key rotation rolls back revision and preserves independent active key');
    $deny(fn()=>$identity->rotate($operator,$apps[0],$shared),409,'previously published key cannot be reused even within the same application');
    $report=$call($grant,'projection.write','source-reconcile',['sku'=>'fixture-001']);
    $check($report['held_quantity']===3,'shared key denial never releases outstanding hold');
    $check($targetCalls[0]('projection-close',$request($oneAgain))['closed']===true,'original independently authenticated target remains able to close after failed rotation');
}
