<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
require_once __DIR__.'/h03-fixtures.php';
use KodPazar\Core\{AccountCredentials,Config,Database,Mfa,Mode,Roles,Totp};
use KodPazar\Domain\{GlobalCatalogMappings,HubServiceIdentity};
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
throw new RuntimeException('Unknown browser phase');
