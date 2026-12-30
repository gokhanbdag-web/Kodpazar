<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
require_once __DIR__.'/h03-fixtures.php';
require_once __DIR__.'/h05-target-db.php';
use KodPazar\Core\{AccountCredentials,Config,Database,Mfa,Mode,Roles,Totp,SessionStore};
use KodPazar\Domain\{GlobalCatalogMappings,HubServiceIdentity,CoreApplicationRegistry,CoreApplicationConnections,HubCapabilities,HubDelegation,HubProjectionPolicy,HubStockAuthority};
use KodPazar\Http\AdminLoginPath;
$config=Config::read();$db=new Database($config);
$mode=Mode::packages($config)?'saas':(Mode::saas($config)?'saas-free':'personal');
$path=Config::directory().'/h04-browser-fixture.json';
$phase=$argv[1]??'';
if($phase==='setup'){
    $tag='h04-ui-'.bin2hex(random_bytes(5));$password='H04BrowserFixture123!';
    $db->execute('INSERT INTO tenants(name) VALUES(?)',[$tag]);$tenant=$db->id();
    $accounts=new AccountCredentials($db);
    $owner=$accounts->createOwner($tenant,$tag.'-owner@example.invalid',$password);
    $staff=$accounts->createStaff($tenant,$tag.'-staff@example.invalid',$password);
    $roles=new Roles($db);$roles->assign($tenant,$staff,$roles->save($tenant,0,$tag.' viewer',['dashboard.read'],$owner),$owner);
    $db->execute('INSERT INTO tenants(name) VALUES(?)',[$tag.' other']);$other=$db->id();
    $accounts->createOwner($other,$tag.'-other@example.invalid',$password);
    $m=h03Module('marketplace');$m['id']=$tag;$m['name']='H04 fixture marketplace';$m['capabilities']=['category_map'];
    $db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,1,1)',[$tag,$m['name'],'marketplace','1.0.0',json_encode($m,JSON_THROW_ON_ERROR)]);
    $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenant,$tag]);
    if($mode==='saas'){
        $db->execute('INSERT INTO plans(name,monthly_price,product_limit,connection_limit) VALUES(?,100,100,10)',[$tag]);$plan=$db->id();
        foreach([$tenant,$other] as $t)$db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status) VALUES(?,?,'active')",[$t,$plan]);
        $db->execute('INSERT INTO plan_modules(plan_id,module_id) VALUES(?,?)',[$plan,$tag]);
    }
    $db->execute("INSERT INTO global_catalog_releases(source,source_version,locale,content_sha256,status) VALUES(?,'1','tr',?,'approved')",[$tag,hash('sha256',$tag)]);$release=$db->id();
    $db->execute("INSERT INTO global_catalog_categories(source,source_key,name,active,selectable,release_id) VALUES(?,'test','H04 verified category',1,1,?)",[$tag,$release]);$category=$db->id();
    $maps=new GlobalCatalogMappings($db);$mapping=$maps->candidate($category,$tag,'remote-h04','Disposable browser fixture');$maps->approve($mapping,[],[],hash('sha256',$tag));
    $kp=sodium_crypto_sign_keypair();$pub=base64_encode(sodium_crypto_sign_publickey($kp));$priv=base64_encode(sodium_crypto_sign_secretkey($kp));
    $fixture=compact('tag','password','tenant','owner','staff','category','mapping','pub','mode');
    $fixture+=['ownerEmail'=>$tag.'-owner@example.invalid','staffEmail'=>$tag.'-staff@example.invalid','otherEmail'=>$tag.'-other@example.invalid'];
    if($mode!=='personal'){
        $email=$tag.'-admin@example.invalid';
        $db->execute("INSERT INTO account_identities(tenant_id,email,role,active) VALUES(NULL,?,'platform_admin',1)",[$email]);$admin=$db->id();
        $db->execute('INSERT INTO platform_admins(user_id,password_hash) VALUES(?,?)',[$admin,password_hash($password,PASSWORD_DEFAULT)]);
        $secret=Totp::generate();$codes=(new Mfa($db,$config['key']))->enable($admin,$password,$secret,Totp::code($secret,intdiv(time(),30)));
        $fixture+=['adminEmail'=>$email,'adminPath'=>AdminLoginPath::url($config),'code'=>$codes[0]];
    }
    file_put_contents($path,json_encode($fixture+['private'=>$priv],JSON_THROW_ON_ERROR),LOCK_EX);chmod($path,0600);
    echo json_encode($fixture,JSON_THROW_ON_ERROR);exit;
}
$f=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
$app=$db->one('SELECT id,revision,status FROM hub_applications WHERE app_key=?',[$f['tag']]);
$sector=$db->one("SELECT id FROM hub_sector_profiles WHERE namespace='retail'");
$binding=$app?$db->one('SELECT id FROM hub_tenant_bindings WHERE app_id=? AND tenant_id=?',[$app['id'],$f['tenant']]):null;
$connection=$binding?$db->one('SELECT connection_id id FROM hub_connection_bindings WHERE binding_id=?',[$binding['id']]):null;
$key=$app?$db->one('SELECT key_id FROM hub_service_keys WHERE app_id=? AND active=1',[$app['id']]):null;
if($phase==='inspect'){
    echo json_encode(['app'=>$app,'sector'=>$sector,'binding'=>$binding,'connection'=>$connection,'key'=>$key,'target'=>$connection?$db->one('SELECT category_id,mapping_id,active,revision FROM hub_category_targets WHERE connection_id=?',[$connection['id']]):null],JSON_THROW_ON_ERROR);exit;
}
if($phase==='policy'){
    if(!$app||!$sector||!$binding||!$connection||!$key)throw new RuntimeException('Browser registration incomplete');
    $defs=h03Registry();$defs['types']['marketplace']['1'][]='category_map';
    $profile=$defs['profiles']['h03-marketplace']['1.0.0'];$profile['operations']=['category_map'=>h03Operation(false)];$profile['categories']=['category-'.$f['category']];
    $defs['profiles'][$f['tag']]['1.0.0']=$profile;
    $policy=['module'=>$f['tag'],'module_version'=>'1.0.0','application'=>['category_map'],'sector'=>['category_map'],'tenant'=>['category_map'],'role'=>['category_map'],'provider'=>['category_map'],'countries'=>['tr'],'products'=>['shipping'],'categories'=>$profile['categories'],'mode'=>$mode,'quota'=>20];
    $config['universal_sdk']=['registry'=>$defs,'grants'=>[implode(':',[$app['id'],$binding['id'],$f['tenant'],$sector['id'],$connection['id']])=>$policy]];
    $config['hub_audience']='h04-browser';Config::write($config);echo '{}';exit;
}
if($phase==='sign'){
    $grant=$argv[2]??'';$subject='h04-browser-subject';$args=['after'=>0];$now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
    $body=json_encode(['h04.management','1','targets',$args],JSON_THROW_ON_ERROR);
    $claim=['issuer'=>$f['tag'],'audience'=>'h04-browser','key_id'=>$key['key_id'],'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>'connection.read','payload_hash'=>hash('sha256',json_encode([$grant,$subject,hash('sha256',$body)],JSON_THROW_ON_ERROR))];
    echo json_encode(['assertion'=>$claim,'signature'=>base64_encode(sodium_crypto_sign_detached(HubServiceIdentity::message($claim),base64_decode($f['private'],true))),'grant'=>$grant,'subject'=>$subject,'client_version'=>'1','arguments'=>$args],JSON_THROW_ON_ERROR);exit;
}
if($phase==='h05-setup'){
    if(!$app||!$sector||!$binding||!$connection||!$key)throw new RuntimeException('H05 source fixture unavailable');
    $tenant=(int)$f['tenant'];$owner=(int)$f['owner'];$appId=(int)$app['id'];$bindingId=(int)$binding['id'];$sectorId=(int)$sector['id'];$source=(int)$connection['id'];
    $actor=$mode==='personal'?$db->one('SELECT id,tenant_id,role FROM account_identities WHERE id=?',[$owner]):$db->one('SELECT id,tenant_id,role FROM account_identities WHERE email=?',[$f['adminEmail']]);
    $ops=['category_map','sync_stock','sync_price','publish_product'];
    $newModule=$f['tag'].'-target';$m=h03Module('marketplace');$m['id']=$f['tag'];$m['name']='H05 HTTP fixture';$m['capabilities']=$ops;
    $db->execute('UPDATE modules SET manifest=? WHERE id=?',[json_encode($m,JSON_THROW_ON_ERROR),$m['id']]);
    $m['id']=$newModule;
    $db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,1,1)',[$newModule,$m['name'],'marketplace','1.0.0',json_encode($m,JSON_THROW_ON_ERROR)]);
    $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenant,$newModule]);
    if($mode==='saas'){
        $plan=(int)$db->one('SELECT plan_id FROM subscriptions WHERE tenant_id=?',[$tenant])['plan_id'];
        $db->execute('INSERT INTO plan_modules(plan_id,module_id) VALUES(?,?)',[$plan,$newModule]);
    }
    $connections=new CoreApplicationConnections($db);
    $targets=[$connections->create($actor,$appId,$bindingId,$sectorId,$f['tag'],'H05 HTTP target one'),$connections->create($actor,$appId,$bindingId,$sectorId,$newModule,'H05 HTTP target two')];
    $defs=h03Registry();foreach($ops as $op)$defs['types']['marketplace']['1'][]=$op;
    $profile=$defs['profiles']['h03-marketplace']['1.0.0'];$profile['operations']=array_fill_keys($ops,h03Operation(false));$profile['categories']=['category-'.$f['category']];
    foreach([$f['tag'],$newModule] as $module)$defs['profiles'][$module]['1.0.0']=$profile;
    $grants=[];
    foreach([$source=>$f['tag'],$targets[0]=>$f['tag'],$targets[1]=>$newModule] as $id=>$module){
        $grants[implode(':',[$appId,$bindingId,$tenant,$sectorId,$id])]=['module'=>$module,'module_version'=>'1.0.0','application'=>$ops,'sector'=>$ops,'tenant'=>$ops,'role'=>$ops,'provider'=>$ops,'countries'=>['tr'],'products'=>['shipping'],'categories'=>$profile['categories'],'mode'=>$mode,'quota'=>20];
    }
    $config['universal_sdk']=['registry'=>$defs,'grants'=>$grants];$config['hub_source_snapshot_ttl']=300;$config['hub_projection_currency_scales']=['TRY'=>2];$config['hub_projection_commission_caps']=[$f['tag'].'-independent-1'=>800,$f['tag'].'-independent-2'=>800];Config::write($config);
    $registry=new CoreApplicationRegistry($db);$identity=new HubServiceIdentity($db,'h04-browser');$policy=new HubProjectionPolicy($db);
    // Independent target bootstrap uses actual selected/structural categories and enum values.
    $release=(int)$db->one('SELECT release_id FROM global_catalog_categories WHERE id=?',[$f['category']])['release_id'];
    $db->execute("INSERT INTO global_catalog_categories(source,source_key,name,active,selectable,release_id) VALUES(?,'h05-parent','H05 structural parent',1,0,?)",[$f['tag'],$release]);$parent=$db->id();
    $db->execute('UPDATE global_catalog_categories SET parent_id=? WHERE id=?',[$parent,$f['category']]);
    $db->execute("INSERT INTO global_catalog_categories(source,source_key,parent_id,name,active,selectable,release_id) VALUES(?,'h05-sibling',?,'H05 first target only',1,1,?)",[$f['tag'],$parent,$release]);$sibling=$db->id();
    $db->execute("INSERT INTO global_catalog_attributes(source,source_key,name,data_type,active,release_id) VALUES(?,'h05-attr','H05 optional color','enum',1,?)",[$f['tag'],$release]);$attribute=$db->id();
    foreach(['red','blue'] as $value)$db->execute('INSERT INTO global_catalog_values(attribute_id,source_key,name,active,release_id) VALUES(?,?,?,1,?)',[$attribute,$value,$value,$release]);
    $db->execute('INSERT INTO global_catalog_category_attributes(category_id,attribute_id,required,variation,active) VALUES(?,?,0,0,1)',[$f['category'],$attribute]);
    $principals=[];$targetApps=[];$targetDbs=[];
    foreach([$f['tag'],$newModule] as $i=>$module){
        $issuer=$f['tag'].'-independent-'.($i+1);
        $id=$registry->register($actor,$issuer,'H05 HTTP independent target','1','web_panel');$targetApps[]=$id;
        $registry->status($actor,$id,1,'active');$registry->grant($actor,$id,$sectorId,true);
        $pair=sodium_crypto_sign_keypair();
        $targetKey=$identity->rotate($actor,$id,sodium_crypto_sign_publickey($pair));
        $policy->registerTarget($actor,$id,$module,true);
        $policy->selectCategory($actor,$id,(int)$f['category'],true,true);
        if($i===0)$policy->selectCategory($actor,$id,$sibling,true,true);
        $policy->approveTariff($actor,$id,(int)$f['category'],0,($i+1)*300,2000,false,true);
        $principals[]=['issuer'=>$issuer,'key'=>$targetKey,'private'=>base64_encode(sodium_crypto_sign_secretkey($pair))];
        $targetDbs[]=h05TargetDbCreate($db,$config,$id);
    }
    $stamp=hash('sha256',(new AccountCredentials($db))->hash($owner));
    $_SESSION=['uid'=>$owner,'account_role'=>'owner','credential_stamp'=>$stamp,'session_token'=>(new SessionStore($db))->issue($owner,$stamp,'H05 disposable HTTP fixture')];
    $d=new HubDelegation($db,$identity);$hub=new HubCapabilities($db,$d);
    $authority=new HubStockAuthority($db,$hub);$authority->review($actor,$appId,$bindingId,$sectorId,$source,'h05-http-pool',true);$authority->registerLocal($source,'1','h05-http-pool');
    $subject='h05-http-fixture';
    $stock=$d->approve($appId,$bindingId,$sectorId,$source,$subject,'stock.write');
    $project=$d->approve($appId,$bindingId,$sectorId,$source,$subject,'projection.write');
    $f['h05']=['stock'=>$stock,'project'=>$project,'subject'=>$subject,'targets'=>$targets,'principals'=>$principals,'targetDbs'=>$targetDbs];
    file_put_contents($path,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX);chmod($path,0600);
    echo json_encode(['targets'=>$targets,'category'=>(int)$f['category'],'app'=>$appId,'binding'=>$bindingId,'sector'=>$sectorId,'source'=>$source,'modules'=>[$f['tag'],$newModule],'targetApps'=>$targetApps,'parent'=>$parent,'sibling'=>$sibling,'attribute'=>$attribute],JSON_THROW_ON_ERROR);exit;
}
if($phase==='h05-target-snapshot'){
    $index=(int)($argv[2]??0);$cert=$argv[3]??'';$fault=($argv[4]??'')==='truncate';
    $h=$f['h05'];$p=$h['principals'][$index];$target=$h['targetDbs'][$index];
    if(!is_file($cert))throw new RuntimeException('H05 TLS fixture CA missing');
    $call=static function(string $action,array $args)use($db,$p,$cert,$fault):array{
        $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
        $claim=['issuer'=>$p['issuer'],'audience'=>'h04-browser','key_id'=>$p['key'],'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$action==='catalog-ack'?'catalog.ack':'catalog.read','payload_hash'=>hash('sha256',json_encode(['h05.catalog',$action,$args],JSON_THROW_ON_ERROR))];
        $body=json_encode(['assertion'=>$claim,'signature'=>base64_encode(sodium_crypto_sign_detached(HubServiceIdentity::message($claim),base64_decode($p['private'],true))),'arguments'=>$args],JSON_THROW_ON_ERROR);
        $proc=proc_open(['curl','--silent','--show-error','--fail','--cacert',$cert,'--connect-timeout','5','--max-time','30','-H','Content-Type: application/json','--data-binary','@-','https://127.0.0.1:8143/index.php?r=api/hub/v1/'.$action],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('H05 TLS fixture curl start failed');
        fwrite($pipes[0],$body);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
        if(proc_close($proc)!==0)throw new RuntimeException('H05 TLS fixture curl failed: '.$err);
        $result=json_decode($out,true,32,JSON_THROW_ON_ERROR);
        // Deliberately truncate an actual valid TLS page in the receiver, not a fabricated server success.
        if($fault&&$action==='catalog-values'&&$result['values']){$result['values']=[];$result['next_after']=null;}
        return $result;
    };
    echo json_encode(h05TargetDbCatalogSnapshot($target,$call,$fault),JSON_THROW_ON_ERROR);exit;
}
if($phase==='h05-recovery-grant'){
    $grant=$argv[2]??'';$scope=$argv[3]??'stock.write';
    if(!in_array($scope,['stock.write','projection.write'],true))throw new RuntimeException('H05 fixture grant scope');
    $row=$db->one("SELECT id FROM hub_delegations WHERE id=? AND tenant_id=? AND connection_id=? AND scope_name=? AND subject_hash=? AND revoked=0 AND expires_at>UTC_TIMESTAMP()",[$grant,$f['tenant'],$db->one("SELECT connection_id FROM hub_stock_authorities WHERE tenant_id=? AND pool_ref='h05-http-pool'",[$f['tenant']])['connection_id'],$scope,hash('sha256',$f['h05']['subject'])]);
    if(!$row)throw new RuntimeException('H05 fresh owner grant not persisted');
    $f['h05'][$scope==='stock.write'?'stock':'project']=$grant;
    file_put_contents($path,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX);chmod($path,0600);
    echo '{}';exit;
}
if($phase==='h05-target-key-pair'||$phase==='h05-target-key-accept'){
    $i=(int)($argv[2]??-1);
    if(!isset($f['h05']['principals'][$i]))throw new RuntimeException('H05 target principal missing');
    $principal=$f['h05']['principals'][$i];
    if($phase==='h05-target-key-pair'){
        $pair=sodium_crypto_sign_keypair();
        $f['h05']['pending_key'][$i]=['public'=>base64_encode(sodium_crypto_sign_publickey($pair)),'private'=>base64_encode(sodium_crypto_sign_secretkey($pair))];
        $output=['public'=>$f['h05']['pending_key'][$i]['public']];
    }else{
        $pending=$f['h05']['pending_key'][$i]??null;
        $key=$pending?$db->one('SELECT k.key_id,a.revision FROM hub_service_keys k JOIN hub_applications a ON a.id=k.app_id WHERE a.app_key=? AND k.public_key=? AND k.active=1 AND k.expires_at>UTC_TIMESTAMP()',[$principal['issuer'],base64_decode($pending['public'],true)]):null;
        if(!$key)throw new RuntimeException('H05 GUI rotated key not persisted');
        $f['h05']['principals'][$i]=['issuer'=>$principal['issuer'],'key'=>$key['key_id'],'private'=>$pending['private']];
        unset($f['h05']['pending_key'][$i]);
        $output=['revision'=>(int)$key['revision']];
    }
    file_put_contents($path,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX);chmod($path,0600);
    echo json_encode($output,JSON_THROW_ON_ERROR);exit;
}
if($phase==='h05-sign'){
    $action=$argv[2]??'';$args=json_decode($argv[3]??'',true,32,JSON_THROW_ON_ERROR);$index=(int)($argv[4]??0);$h=$f['h05'];
    $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
    if(in_array($action,['projection-fetch','projection-close','order-request','order-status','order-event','catalog-categories','catalog-attributes','catalog-values','catalog-snapshot','catalog-ack','catalog-receipt'],true)){
        $p=$h['principals'][$index];
        $claim=['issuer'=>$p['issuer'],'audience'=>'h04-browser','key_id'=>$p['key'],'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>str_starts_with($action,'catalog-')?($action==='catalog-ack'?'catalog.ack':'catalog.read'):(match($action){'projection-fetch'=>'projection.fetch','order-request'=>'order.request','order-status','order-event'=>'order.read',default=>'projection.close'}),'payload_hash'=>hash('sha256',json_encode([str_starts_with($action,'catalog-')?'h05.catalog':'h05.target',$action,$args],JSON_THROW_ON_ERROR))];
        $extra=[];$private=base64_decode($p['private'],true);
    }else{
        $stockAction=in_array($action,['authority-snapshot','source-enroll'],true);
        $grant=$stockAction?$h['stock']:$h['project'];
        $body=json_encode($stockAction?[$action==='source-enroll'?'h05.stock.enroll':'h05.stock.snapshot','1',$args]:['h05.projection','1',$action,$args],JSON_THROW_ON_ERROR);
        $claim=['issuer'=>$f['tag'],'audience'=>'h04-browser','key_id'=>$key['key_id'],'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$stockAction?'stock.write':'projection.write','payload_hash'=>hash('sha256',json_encode([$grant,$h['subject'],hash('sha256',$body)],JSON_THROW_ON_ERROR))];
        $extra=['grant'=>$grant,'subject'=>$h['subject'],'client_version'=>'1'];$private=base64_decode($f['private'],true);
    }
    echo json_encode(['assertion'=>$claim,'signature'=>base64_encode(sodium_crypto_sign_detached(HubServiceIdentity::message($claim),$private)),'arguments'=>$args]+$extra,JSON_THROW_ON_ERROR);exit;
}
if(in_array($phase,['h05-target-catalog','h05-target-local-title'],true)){
    $target=$f['h05']['targetDbs'][(int)($argv[2]??0)];
    $payload=json_decode($argv[3]??'',true,32,JSON_THROW_ON_ERROR);
    echo json_encode($phase==='h05-target-catalog'?h05TargetDbCatalogApply($target,$payload):h05TargetDbCatalogLocalTitle($target,$payload),JSON_THROW_ON_ERROR);exit;
}
if(in_array($phase,['h05-target-apply','h05-target-close'],true)){
    $target=$f['h05']['targetDbs'][(int)($argv[2]??0)];
    $payload=json_decode($argv[3]??'',true,32,JSON_THROW_ON_ERROR);
    echo json_encode($phase==='h05-target-apply'?h05TargetDbApply($target,$payload):h05TargetDbClose($target,$payload),JSON_THROW_ON_ERROR);exit;
}
if(in_array($phase,['h05-target-order-request','h05-target-order-read'],true)){
    $i=(int)($argv[2]??-1);$input=json_decode($argv[3]??'',true,32,JSON_THROW_ON_ERROR);$cert=$argv[4]??'';$fault=($argv[5]??'')==='after-request';
    if(!isset($f['h05']['principals'][$i])||!is_file($cert))throw new RuntimeException('H05 target order fixture arguments');
    $p=$f['h05']['principals'][$i];$target=$f['h05']['targetDbs'][$i];
    $call=static function(string $action,array $args)use($db,$p,$cert,$fault):array{
        $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
        $claim=['issuer'=>$p['issuer'],'audience'=>'h04-browser','key_id'=>$p['key'],'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$action==='order-request'?'order.request':'order.read','payload_hash'=>hash('sha256',json_encode(['h05.target',$action,$args],JSON_THROW_ON_ERROR))];
        $body=json_encode(['assertion'=>$claim,'signature'=>base64_encode(sodium_crypto_sign_detached(HubServiceIdentity::message($claim),base64_decode($p['private'],true))),'arguments'=>$args],JSON_THROW_ON_ERROR);
        $proc=proc_open(['curl','--silent','--show-error','--fail','--cacert',$cert,'--connect-timeout','5','--max-time','30','-H','Content-Type: application/json','--data-binary','@-','https://127.0.0.1:8143/index.php?r=api/hub/v1/'.$action],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('H05 target order SDK curl start failed');
        fwrite($pipes[0],$body);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
        if(proc_close($proc)!==0)throw new RuntimeException('H05 target order SDK TLS curl failed: '.$err);
        if($fault&&$action==='order-request')throw new RuntimeException('H05 simulated lost target request response');
        return json_decode($out,true,32,JSON_THROW_ON_ERROR);
    };
    try{
        $result=$phase==='h05-target-order-request'?h05TargetDbOrderRequest($target,$call,$input):h05TargetDbOrderRead($target,$call,$input['order_ref'],$input['order_revision']);
        echo json_encode($result,JSON_THROW_ON_ERROR);
    }catch(RuntimeException $e){
        if(!$fault||$e->getMessage()!=='H05 simulated lost target request response')throw $e;
        $local=new Database($target['db']);$intent=$local->one('SELECT request_json,event_json FROM order_intent WHERE order_ref=? AND revision=?',[$input['order_ref'],$input['order_revision']+1]);
        if(!$intent||json_decode($intent['request_json'],true,32,JSON_THROW_ON_ERROR)!==$input||$intent['event_json']!==null)throw new RuntimeException('H05 local intent not committed before lost response');
        echo json_encode(['interrupted'=>true,'intent_committed'=>true],JSON_THROW_ON_ERROR);
    }exit;
}
if($phase==='h05-order-source-sync'){
    $event=json_decode($argv[2]??'',true,32,JSON_THROW_ON_ERROR);$cert=$argv[3]??'';$fault=$argv[4]??'';
    if(!is_file($cert)||!in_array($fault,['','before-ack','after-ack'],true))throw new RuntimeException('H05 source SDK TLS fixture arguments');
    if(!isset($f['h05']['orderSource'])){
        $f['h05']['orderSource']=h05OrderSourceCreate($db,$config);
        file_put_contents($path,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX);chmod($path,0600);
    }
    $h=$f['h05'];$grant=$h['project'];$local=null;$commits=0;
    $transport=static function(string $action,array $args)use($db,$f,$h,$grant,$key,$cert,$fault):array{
        if($action==='source-order-confirm'&&$fault==='before-ack')throw new RuntimeException('H05 simulated loss of connection before acknowledgment');
        $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
        $payload=json_encode(['h05.projection','1',$action,$args],JSON_THROW_ON_ERROR);
        $claim=['issuer'=>$f['tag'],'audience'=>'h04-browser','key_id'=>$key['key_id'],'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>'projection.write','payload_hash'=>hash('sha256',json_encode([$grant,$h['subject'],hash('sha256',$payload)],JSON_THROW_ON_ERROR))];
        $body=json_encode(['assertion'=>$claim,'signature'=>base64_encode(sodium_crypto_sign_detached(HubServiceIdentity::message($claim),base64_decode($f['private'],true))),'grant'=>$grant,'subject'=>$h['subject'],'client_version'=>'1','arguments'=>$args],JSON_THROW_ON_ERROR);
        $proc=proc_open(['curl','--silent','--show-error','--fail','--cacert',$cert,'--connect-timeout','5','--max-time','30','-H','Content-Type: application/json','--data-binary','@-','https://127.0.0.1:8143/index.php?r=api/hub/v1/'.$action],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('H05 order SDK curl start failed');
        fwrite($pipes[0],$body);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
        if(proc_close($proc)!==0)throw new RuntimeException('H05 order SDK TLS curl failed: '.$err);
        if($action==='source-order-confirm'&&$fault==='after-ack')throw new RuntimeException('H05 simulated lost acknowledgment response after real TLS commit');
        return json_decode($out,true,32,JSON_THROW_ON_ERROR);
    };
    $commit=static function(array $fresh)use($h,&$local,&$commits):array{
        $commits++;$local=h05OrderSourceCommit($h['orderSource'],$fresh);
        return array_intersect_key($fresh,array_flip(['order_id','order_revision','event_digest','terms_digest']))+array_intersect_key($local,array_flip(['receipt_ref','accepted']));
    };
    try{
        $result=\KodPazar\Modules\HubOrderSync::settle($transport,$commit,$event,$event['sku']);
        if($fault!=='')throw new RuntimeException('H05 requested network fault not reached');
        echo json_encode(['result'=>$result,'local'=>$local,'commit_calls'=>$commits],JSON_THROW_ON_ERROR);
    }catch(RuntimeException $e){
        if($fault===''||!str_starts_with($e->getMessage(),'H05 simulated ')||$commits!==1||!$local)throw $e;
        echo json_encode(['interrupted'=>true,'local'=>$local,'commit_calls'=>$commits],JSON_THROW_ON_ERROR);
    }
    exit;
}
if($phase==='h05-order-source-commit'){
    if(!isset($f['h05']['orderSource'])){
        $f['h05']['orderSource']=h05OrderSourceCreate($db,$config);
        file_put_contents($path,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX);chmod($path,0600);
    }
    $event=json_decode($argv[2]??'',true,32,JSON_THROW_ON_ERROR);
    echo json_encode(h05OrderSourceCommit($f['h05']['orderSource'],$event),JSON_THROW_ON_ERROR);exit;
}
if($phase==='h05-clean'){
    if(isset($f['h05']['orderSource']))h05TargetDbClean($db,$f['h05']['orderSource']);
    $profileScope=$mode==='personal'?(int)$f['tenant']:0;
    $profileKey=$f['tag'].'-profile';
    // Fixture-only cleanup: delete dependent audit events before the version row.
    $db->execute('DELETE FROM hub_catalog_selection_profile_events WHERE owner_scope=? AND profile_key=?',[$profileScope,$profileKey]);
    $db->execute('DELETE FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key=?',[$profileScope,$profileKey]);
    foreach($f['h05']['targetDbs']??[] as $target)h05TargetDbClean($db,$target);
    echo '{}';exit;
}
if($phase==='h05-page-fixture'){
    $release=(int)$db->one('SELECT release_id FROM global_catalog_categories WHERE id=?',[(int)$f['category']])['release_id'];
    $db->execute("INSERT INTO global_catalog_categories(source,source_key,name,active,selectable,release_id) VALUES(?,'h05-page-root','H05 paging fixture root',1,0,?)",[$f['tag'],$release]);$pageRoot=$db->id();
    $rows=[];$params=[];
    for($i=1;$i<=105;$i++){$rows[]='(?,?,?,?,1,1,?)';array_push($params,$f['tag'],'h05-page-'.$i,$pageRoot,'H05 paging fixture child '.$i,$release);}
    $db->execute('INSERT INTO global_catalog_categories(source,source_key,parent_id,name,active,selectable,release_id) VALUES'.implode(',',$rows),$params);
    $first=(int)$db->one("SELECT id FROM global_catalog_categories WHERE source=? AND source_key='h05-page-1'",[$f['tag']])['id'];
    $last=(int)$db->one("SELECT id FROM global_catalog_categories WHERE source=? AND source_key='h05-page-105'",[$f['tag']])['id'];
    echo json_encode(['root'=>$pageRoot,'first'=>$first,'last'=>$last],JSON_THROW_ON_ERROR);exit;
}
if($phase==='h05-large-schema'){
    $attribute=(int)($argv[2]??0);
    $row=$db->one("SELECT a.id,a.release_id FROM global_catalog_attributes a JOIN global_catalog_category_attributes r ON r.attribute_id=a.id WHERE a.id=? AND a.source=? AND r.category_id=? AND r.active=1 FOR SHARE",[$attribute,$f['tag'],(int)$f['category']]);
    if(!$row)throw new RuntimeException('H05 large schema fixture identity mismatch');
    $params=[];$rows=[];
    for($i=1;$i<=500;$i++){$rows[]='(?,?,?,1,?)';array_push($params,$attribute,'large-'.$i,'Large value '.$i,(int)$row['release_id']);}
    $db->execute('INSERT INTO global_catalog_values(attribute_id,source_key,name,active,release_id) VALUES'.implode(',',$rows),$params);
    $id=(int)$db->one("SELECT id FROM global_catalog_values WHERE attribute_id=? AND source_key='large-500'",[$attribute])['id'];
    echo json_encode(['value_id'=>$id],JSON_THROW_ON_ERROR);exit;
}
if($phase==='h05-race-lock'){
    $db->pdo->beginTransaction();
    try{
        if(!$db->one("SELECT tenant_id FROM hub_stock_authorities WHERE tenant_id=? AND pool_ref='h05-http-pool' FOR UPDATE",[$f['tenant']]))throw new RuntimeException('H05 race lock unavailable');
        echo "LOCKED\n";flush();usleep(1500000);
        $db->pdo->commit();
    }finally{if($db->pdo->inTransaction())$db->pdo->rollBack();}
    exit;
}
if($phase==='h05-race-dispatch'){
    $payload=json_decode($argv[2]??'',true,32,JSON_THROW_ON_ERROR);
    $action=$argv[3]??'projection-stage';if(!in_array($action,['projection-stage','order-request'],true))throw new RuntimeException('H05 fixture race action');
    try{$result=(new \KodPazar\Http\HubManagementApi($db,$config))->dispatch($action,$payload);echo json_encode(['status'=>200,'result'=>$result],JSON_THROW_ON_ERROR);}
    catch(\KodPazar\Core\HttpError $e){echo json_encode(['status'=>$e->status],JSON_THROW_ON_ERROR);}
    exit;
}
throw new RuntimeException('Unknown browser phase');
