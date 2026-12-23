<?php
declare(strict_types=1);
use KodPazar\Core\{AccountCredentials,Config,Database,HttpError,Mode,SessionStore};
use KodPazar\Domain\{CoreApplicationRegistry,CoreApplicationBindings,CoreApplicationConnections,GlobalCatalogMappings,HubCapabilities,HubDelegation,HubManagement,HubServiceIdentity,HubStockAuthority};
use KodPazar\Http\HubManagementApi;
use KodPazar\Modules\Registry;

require_once __DIR__.'/h03-fixtures.php';

function checkH04Policy(Database $db,array $operator,array $owner): void
{
    $check=static function(bool $ok,string $label):void{
        if(!$ok)throw new RuntimeException('H04 '.$label);
        echo "PASS H04 $label\n";
    };
    $deny=static function(callable $action,int $status,string $label)use($check):void{
        try{$action();}catch(HttpError $e){$check($e->status===$status,$label);return;}
        $check(false,$label);
    };
    $original=Config::read();$session=$_SESSION??[];
    $tenant=(int)$owner['tenant_id'];$oid=(int)$owner['id'];
    $mode=Mode::packages($original)?'saas':(Mode::saas($original)?'saas-free':'personal');
    $db->pdo->exec('SAVEPOINT h04_fixture');
    try{
        $stamp=hash('sha256',(new AccountCredentials($db))->hash($oid));
        $_SESSION=['uid'=>$oid,'account_role'=>'owner','credential_stamp'=>$stamp,'session_token'=>(new SessionStore($db))->issue($oid,$stamp,'H04 fixture')];
        $m=h03Module('marketplace');$m['id']='h04-marketplace';$m['capabilities']=['category_map','sync_stock','publish_product','sync_price'];
        $db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,1,1)',[$m['id'],$m['name'],$m['type'],$m['version'],json_encode($m,JSON_THROW_ON_ERROR)]);
        $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenant,$m['id']]);
        $m2=$m;$m2['id']='h05-marketplace';$m2['name']='H05 independent marketplace fixture';
        $db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,1,1)',[$m2['id'],$m2['name'],$m2['type'],$m2['version'],json_encode($m2,JSON_THROW_ON_ERROR)]);
        $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenant,$m2['id']]);
        if($mode==='saas'){
            $plan=(int)$db->one('SELECT plan_id FROM subscriptions WHERE tenant_id=?',[$tenant])['plan_id'];
            $db->execute('INSERT INTO plan_modules(plan_id,module_id) VALUES(?,?)',[$plan,$m['id']]);
            $db->execute('INSERT INTO plan_modules(plan_id,module_id) VALUES(?,?)',[$plan,$m2['id']]);
            $db->execute('UPDATE plans SET connection_limit=NULL WHERE id=?',[$plan]);
        }
        $db->execute("INSERT INTO global_catalog_releases(source,source_version,locale,content_sha256,status) VALUES('h04-fixture','1','tr',?,'approved')",[hash('sha256','fixture')]);$release=$db->id();
        $maps=new GlobalCatalogMappings($db);$ids=[];$mappings=[];
        foreach(['one','two'] as $name){
            $db->execute("INSERT INTO global_catalog_categories(source,source_key,name,active,selectable,release_id) VALUES('h04-fixture',?,?,1,1,?)",[$name,'Fixture '.$name,$release]);
            $ids[]=$id=$db->id();
            $mappings[]=$mid=$maps->candidate($id,$m['id'],'remote-'.$name,'H04 disposable test');
            $maps->approve($mid,[],[],hash('sha256',$name));
        }
        $registry=new CoreApplicationRegistry($db);
        $sector=$registry->sector($operator,'retail','1');
        $app=$registry->register($operator,'h04-fixture','H04 fixture','1');
        $registry->status($operator,$app,1,'active');$registry->grant($operator,$app,$sector,true);
        $binding=(new CoreApplicationBindings($db))->bind($operator,$app,$sector,'h04-business',$oid,'h04-request');
        $connection=(new CoreApplicationConnections($db))->create($operator,$app,$binding,$sector,$m['id'],'H04 connection');
        $second=(new CoreApplicationConnections($db))->create($operator,$app,$binding,$sector,$m['id'],'H05 second connection');
        $third=(new CoreApplicationConnections($db))->create($operator,$app,$binding,$sector,$m2['id'],'H05 third connection');
        $identity=new HubServiceIdentity($db,'h04-fixture');$kp=sodium_crypto_sign_keypair();
        $key=$identity->rotate($operator,$app,sodium_crypto_sign_publickey($kp));$sk=sodium_crypto_sign_secretkey($kp);
        $delegation=new HubDelegation($db,$identity);$hub=new HubManagement($db,new HubCapabilities($db,$delegation));$subject='h04-owner-fixture';
        $read=$delegation->approve($app,$binding,$sector,$connection,$subject,'connection.read');
        $write=$delegation->approve($app,$binding,$sector,$connection,$subject,'category.manage');
        $stockGrant=$delegation->approve($app,$binding,$sector,$connection,$subject,'stock.write');
        $secondGrant=$delegation->approve($app,$binding,$sector,$second,$subject,'stock.write');
        $projectionGrant=$delegation->approve($app,$binding,$sector,$connection,$subject,'projection.write');
        $defs=h03Registry();$defs['types']['marketplace']['1'][]='category_map';$defs['types']['marketplace']['1'][]='sync_stock';$defs['types']['marketplace']['1'][]='publish_product';$defs['types']['marketplace']['1'][]='sync_price';
        $profile=$defs['profiles']['h03-marketplace']['1.0.0'];
        $profile['operations']=['category_map'=>h03Operation(false),'sync_stock'=>h03Operation(false),'publish_product'=>h03Operation(false),'sync_price'=>h03Operation(false)];$profile['categories']=['category-'.$ids[0],'category-'.$ids[1]];
        $defs['profiles'][$m['id']]['1.0.0']=$profile;$defs['profiles'][$m2['id']]['1.0.0']=$profile;$config=$original;$config['hub_audience']='h04-fixture';$config['hub_source_snapshot_ttl']=300;$config['hub_projection_currency_scales']=['TRY'=>2];$config['hub_projection_commission_caps']=['h05-target-1'=>800,'h05-target-2'=>800];
        $policy=['module'=>$m['id'],'module_version'=>'1.0.0','application'=>['category_map','sync_stock','publish_product','sync_price'],'sector'=>['category_map','sync_stock','publish_product','sync_price'],'tenant'=>['category_map','sync_stock','publish_product','sync_price'],'role'=>['category_map','sync_stock','publish_product','sync_price'],'provider'=>['category_map','sync_stock','publish_product','sync_price'],'countries'=>['tr'],'products'=>['shipping'],'categories'=>['category-'.$ids[0]],'mode'=>$mode,'quota'=>20];
        $policyKey=implode(':',[$app,$binding,$tenant,$sector,$connection]);
        $config['universal_sdk']=['registry'=>$defs,'grants'=>[$policyKey=>$policy,implode(':',[$app,$binding,$tenant,$sector,$second])=>$policy,implode(':',[$app,$binding,$tenant,$sector,$third])=>array_replace($policy,['module'=>$m2['id']])]];
        $deny(fn()=>$hub->local($connection,'targets',['after'=>0]),403,'unconfigured policy denies');
        Config::write($config);
        $call=static function(string $grant,string $scope,string $action,array $args)use($db,$subject,$key,$sk,$config):array{
            $body=json_encode(in_array($action,['authority-snapshot','source-enroll','source-recover'],true)?[match($action){'authority-snapshot'=>'h05.stock.snapshot','source-enroll'=>'h05.stock.enroll',default=>'h05.stock.recover'},'1',$args]:(in_array($action,['projection-stage','source-cutoff','source-reconcile','source-order-list','source-order-confirm','source-order-event'],true)?['h05.projection','1',$action,$args]:['h04.management','1',$action,$args]),JSON_THROW_ON_ERROR);
            $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
            $claim=['issuer'=>'h04-fixture','audience'=>'h04-fixture','key_id'=>$key,'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$scope,'payload_hash'=>hash('sha256',json_encode([$grant,$subject,hash('sha256',$body)],JSON_THROW_ON_ERROR))];
            return (new HubManagementApi($db,$config))->dispatch($action,['assertion'=>$claim,'signature'=>base64_encode(sodium_crypto_sign_detached(HubServiceIdentity::message($claim),$sk)),'subject'=>$subject,'grant'=>$grant,'client_version'=>'1','arguments'=>$args]);
        };
        $choices=$hub->local($connection,'targets',['after'=>0])['targets'];
        $check(count($choices)===1&&(int)$choices[0]['id']===$mappings[0],'verified scoped central catalog choice');
        $check(!in_array($connection,array_map('intval',array_column((new Registry($db,$config))->connections($tenant),'id')),true),'legacy connection dispatch excluded');
        $deny(fn()=>$hub->local($connection,'preview',['mapping_id'=>$mappings[1]]),403,'ungranted category denied');
        $preview=$hub->local($connection,'preview',['mapping_id'=>$mappings[0]]);
        $check($preview===$call($read,'connection.read','preview',['mapping_id'=>$mappings[0]]),'signed API and owner preview identical');
        $args=['mapping_id'=>$mappings[0],'digest'=>$preview['digest'],'confirmed'=>true];
        $deny(fn()=>$hub->local($connection,'approve',array_replace($args,['confirmed'=>false])),422,'explicit confirmation required');
        $deny(fn()=>$call($read,'category.manage','approve',$args),403,'read grant cannot mutate');
        $result=$call($write,'category.manage','approve',$args);
        $saved=$db->one('SELECT tenant_id,mapping_id,revision,active,approval_digest FROM hub_category_targets WHERE connection_id=? AND category_id=?',[$connection,$ids[0]]);
        $check($result['selected']&&$saved&&(int)$saved['tenant_id']===$tenant&&(int)$saved['mapping_id']===$mappings[0]&&$saved['approval_digest']===$preview['digest'],'signed approval stored and visible');
        $deny(fn()=>$hub->local($connection,'approve',$args),409,'obsolete preview denied');
        $rev=(int)$saved['revision'];
        $check($hub->local($connection,'revoke',['category_id'=>$ids[0],'revision'=>$rev,'confirmed'=>true])===['revoked'=>true],'owner revocation');
        $check(!$hub->local($connection,'preview',['mapping_id'=>$mappings[0]])['selected'],'revoked target not effective');
        require_once __DIR__.'/h05-authority.php';
        checkH05Authority($db,new HubStockAuthority($db,new HubCapabilities($db,$delegation)),$call,$operator,$app,$binding,$sector,$tenant,$connection,$second,$ids,$read,$stockGrant,$secondGrant);
        require_once __DIR__.'/h05-projection.php';
        checkH05Projection($db,$operator,$identity,$call,$config,$sector,$tenant,$second,$third,$ids[0],$stockGrant,$projectionGrant,$read,static fn(string $scope)=>$delegation->approve($app,$binding,$sector,$connection,$subject,$scope));
        if($mode==='saas-free'){
            require_once __DIR__.'/h05-service-enrollment.php';
            checkH05ServiceEnrollment($db,$operator,$config,$sector,$m['id'],$ids[0],$policy);
            Config::write($config);
        }
        $other=$db->one("SELECT id FROM account_identities WHERE tenant_id<>? AND role='owner' AND active=1 LIMIT 1",[$tenant]);
        if($other){
            $otherId=(int)$other['id'];$otherStamp=hash('sha256',(new AccountCredentials($db))->hash($otherId));
            $_SESSION=['uid'=>$otherId,'account_role'=>'owner','credential_stamp'=>$otherStamp,'session_token'=>(new SessionStore($db))->issue($otherId,$otherStamp,'H04 other owner')];
            $deny(fn()=>$hub->local($connection,'preview',['mapping_id'=>$mappings[0]]),403,'other tenant denied');
        }
        $_SESSION=[];
        $deny(fn()=>$hub->local($connection,'targets',['after'=>0]),403,'anonymous owner route denied');
        $bad=$config;$bad['universal_sdk']['grants'][$policyKey]['categories']=[];Config::write($bad);
        $deny(fn()=>$call($read,'connection.read','targets',['after'=>0]),403,'live H03 policy removal denies');
    }finally{
        Config::write($original);$_SESSION=$session;
        $db->pdo->exec('ROLLBACK TO SAVEPOINT h04_fixture');
        $db->pdo->exec('RELEASE SAVEPOINT h04_fixture');
    }
}
