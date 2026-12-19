<?php
declare(strict_types=1);
use KodPazar\Core\{Config,Database,HttpError};
use KodPazar\Domain\{CoreApplicationRegistry,CoreApplicationProvisioning,CoreApplicationConnections,HubCapabilities,HubDelegation,HubServiceIdentity,HubStockAuthority};
use KodPazar\Http\HubManagementApi;

/** The service-owned path creates no new interactive account and uses only reviewed server binding. */
function checkH05ServiceEnrollment(Database $db,array $operator,array $config,int $sector,string $module,int $category,array $policy): void
{
    $check=static function(bool $ok,string $label):void{
        if(!$ok)throw new RuntimeException('H05 '.$label);
        echo "PASS H05 $label\n";
    };
    $deny=static function(callable $action,int $status,string $label)use($check):void{
        try{$action();}catch(HttpError $e){$check($e->status===$status,$label);return;}
        $check(false,$label);
    };
    $registry=new CoreApplicationRegistry($db);
    $issuer='h05-service-owner-fixture';$subject='service-owner-fixture';
    $app=$registry->register($operator,$issuer,'H05 service-owned fixture','1','sector_erp');
    $registry->status($operator,$app,1,'active');
    $registry->grant($operator,$app,$sector,true);
    (new CoreApplicationProvisioning($db))->approve($operator,$app,true);
    $db->execute('UPDATE registration_settings SET enabled=1 WHERE id=1');
    $identity=new HubServiceIdentity($db,'h04-fixture');
    $kp=sodium_crypto_sign_keypair();$key=$identity->rotate($operator,$app,sodium_crypto_sign_publickey($kp));$private=sodium_crypto_sign_secretkey($kp);
    $sign=static function(string $scope,array $payload)use($db,$issuer,$key,$private):array{
        $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
        $claim=['issuer'=>$issuer,'audience'=>'h04-fixture','key_id'=>$key,'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$scope,'payload_hash'=>hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR))];
        return ['assertion'=>$claim,'signature'=>base64_encode(sodium_crypto_sign_detached(HubServiceIdentity::message($claim),$private))];
    };
    $accounts=(int)$db->one('SELECT COUNT(*) n FROM account_identities')['n'];
    $external='h05-service-tenant';$company='H05 service company';$request='h05-service-request';
    $baseApi=new HubManagementApi($db,$config);
    $binding=$baseApi->dispatch('provision',$sign('provision.owner',[$sector,$external,$subject,$company,$request])+['subject'=>$subject,'sector_id'=>$sector,'external_id'=>$external,'company'=>$company,'request_id'=>$request])['binding_id'];
    $tenant=(int)$db->one('SELECT tenant_id FROM hub_service_tenants WHERE binding_id=?',[$binding])['tenant_id'];
    $check($accounts===(int)$db->one('SELECT COUNT(*) n FROM account_identities')['n']&&$tenant>0,'service-owned tenant provisioning creates no interactive account');
    $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenant,$module]);
    $connection=(new CoreApplicationConnections($db))->create($operator,$app,$binding,$sector,$module,'H05 service-owned connection');
    $config['universal_sdk']['grants'][implode(':',[$app,$binding,$tenant,$sector,$connection])]=$policy;
    Config::write($config);$api=new HubManagementApi($db,$config);
    $delegate=static fn(string $scope,string $sub)=>$api->dispatch('delegate',$sign('delegate',[$binding,$sector,$connection,$sub,$scope,300])+['subject'=>$sub,'binding_id'=>$binding,'sector_id'=>$sector,'connection_id'=>$connection,'scope'=>$scope,'ttl'=>300])['grant'];
    $deny(fn()=>$delegate('stock.write','other-service-owner'),403,'service delegation cannot substitute another subject');
    $grant=$delegate('stock.write',$subject);$read=$delegate('connection.read',$subject);$project=$delegate('projection.write',$subject);
    $requestFor=static function(string $g,string $scope,string $action,array $args)use($sign,$subject):array{
        $body=$action==='source-recover'?['h05.stock.recover','1',$args]:($action==='source-enroll'?['h05.stock.enroll','1',$args]:($action==='authority-snapshot'?['h05.stock.snapshot','1',$args]:['h05.projection','1',$action,$args]));
        return $sign($scope,[$g,$subject,hash('sha256',json_encode($body,JSON_THROW_ON_ERROR))])+['subject'=>$subject,'grant'=>$g,'client_version'=>'1','arguments'=>$args];
    };
    $enroll=['pool_ref'=>'service-canonical-pool','confirmed'=>true];
    $enrollCall=static fn(string $g,array $a)=>$api->dispatch('source-enroll',$requestFor($g,'stock.write','source-enroll',$a));
    $unreviewed=$requestFor($grant,'stock.write','source-enroll',$enroll);
    $deny(fn()=>$api->dispatch('source-enroll',$unreviewed),403,'service owner cannot enroll without canonical review');
    $deny(fn()=>$api->dispatch('source-enroll',$unreviewed),409,'denied service enrollment spends signed nonce');
    $authority=new HubStockAuthority($db,new HubCapabilities($db,new HubDelegation($db,$identity)));
    $authority->review($operator,$app,$binding,$sector,$connection,$enroll['pool_ref'],true);
    $deny(fn()=>$enrollCall($read,$enroll),403,'service read grant cannot enroll');
    $deny(fn()=>$enrollCall($grant,array_replace($enroll,['confirmed'=>false])),422,'service enrollment requires explicit signed consent');
    $deny(fn()=>$enrollCall($grant,array_replace($enroll,['pool_ref'=>'other-pool'])),403,'service enrollment cannot replace reviewed pool');
    $first=$enrollCall($grant,$enroll);$again=$enrollCall($grant,$enroll);
    $check($first===['registered'=>true,'duplicate'=>false]&&$again===['registered'=>true,'duplicate'=>true]&&(int)$db->one('SELECT COUNT(*) n FROM hub_stock_authorities WHERE tenant_id=? AND connection_id=?',[$tenant,$connection])['n']===1,'signed service owner registers exactly one reviewed pool idempotently');
    $stock=['sku'=>'service-fixture-sku','source_version'=>1,'offered_quantity'=>3,'category_id'=>$category,'product_type'=>'shipping','country'=>'tr'];
    $stage=$api->dispatch('authority-snapshot',$requestFor($grant,'stock.write','authority-snapshot',$stock));
    $check($stage['staged']===true&&$stage['duplicate']===false,'enrolled service-owned source can stage reviewed stock');
    $check($api->dispatch('source-cutoff',$requestFor($project,'projection.write','source-cutoff',[]))['cutoff']===true,'service-owned source supports existing signed cutoff');
    $deny(fn()=>$enrollCall($grant,$enroll),409,'repeat enrollment cannot reactivate cut-off source');
    $deny(fn()=>$api->dispatch('authority-snapshot',$requestFor($grant,'stock.write','authority-snapshot',array_replace($stock,['source_version'=>2]))),403,'cutoff remains fail-closed after service reenrollment attempt');
    $recovery=static fn(string $g,array $a)=>$api->dispatch('source-recover',$requestFor($g,'stock.write','source-recover',$a));
    $missing=['review_ref'=>str_repeat('0',32),'confirmed'=>true];
    $deny(fn()=>$recovery($grant,$missing),409,'service recovery requires current operator review');
    $deny(fn()=>$authority->reviewRecovery($operator,$app,$binding,$sector,$connection,$enroll['pool_ref'],false),422,'operator recovery requires explicit consent');
    $review=$authority->reviewRecovery($operator,$app,$binding,$sector,$connection,$enroll['pool_ref'],true);
    $active=['review_ref'=>$review,'confirmed'=>true];
    $deny(fn()=>$recovery($read,$active),403,'read grant cannot recover source');
    $deny(fn()=>$recovery($grant,array_replace($active,['confirmed'=>false])),422,'service recovery requires explicit owner consent');
    $newReview=$authority->reviewRecovery($operator,$app,$binding,$sector,$connection,$enroll['pool_ref'],true);
    $deny(fn()=>$recovery($grant,$active),409,'superseded review cannot recover source');
    $args=['review_ref'=>$newReview,'confirmed'=>true];
    $signed=$requestFor($grant,'stock.write','source-recover',$args);
    $result=$api->dispatch('source-recover',$signed);
    $check($result===['recovered'=>true,'fresh_snapshot_required'=>true,'fresh_write_grants_required'=>true]&&$db->one('SELECT completed_at FROM hub_stock_recovery_reviews WHERE review_ref=? AND active=0',[$newReview])['completed_at']!==null,'service recovery consumes current review and preserves version floor');
    $deny(fn()=>$api->dispatch('source-recover',$signed),409,'service recovery nonce replay denied');
    $deny(fn()=>$api->dispatch('authority-snapshot',$requestFor($grant,'stock.write','authority-snapshot',array_replace($stock,['source_version'=>2]))),403,'old write grant revoked during recovery');
    $newGrant=$delegate('stock.write',$subject);
    $deny(fn()=>$recovery($newGrant,$args),409,'completed recovery review cannot be used twice');
    $deny(fn()=>$api->dispatch('authority-snapshot',$requestFor($newGrant,'stock.write','authority-snapshot',$stock)),409,'identical old snapshot cannot be refreshed after recovery');
    $check($api->dispatch('authority-snapshot',$requestFor($newGrant,'stock.write','authority-snapshot',array_replace($stock,['source_version'=>2])))['staged']===true,'new signed grant and newer source snapshot accepted after recovery');
}
