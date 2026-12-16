<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/fixtures/ConcurrentProcesses.php';

use KodPazar\Core\{ApiTraffic,Config,Database,DatabaseLease,Installer,Mode,PerformanceIndexes};
use KodPazar\Domain\{Attributes,ManualReservations,Orders};
use KodPazar\Modules\Worker;

function check13(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function fixture13(Database $db,string $name): array {
    $db->execute('INSERT INTO tenants(name) VALUES(?)',[$name]);$tenant=$db->id();
    $db->execute("INSERT INTO warehouses(tenant_id,name) VALUES(?,'Load warehouse')",[$tenant]);$warehouse=$db->id();
    $db->execute("INSERT INTO products(tenant_id,sku,name,description,cost,price) VALUES(?,'LOAD','Load product','',5,10)",[$tenant]);$product=$db->id();
    $db->execute("INSERT INTO variants(tenant_id,product_id,sku,attributes,price) VALUES(?,?,'LOAD','[]',10)",[$tenant,$product]);$variant=$db->id();
    $db->execute('INSERT INTO inventory(tenant_id,variant_id,warehouse_id,quantity) VALUES(?,?,?,10)',[$tenant,$variant,$warehouse]);
    return ['tenant'=>$tenant,'variant_id'=>$variant,'warehouse_id'=>$warehouse,'quantity'=>1,'price'=>'10'];
}
$config=Config::read();$main=new Database($config);$storage=Config::directory();
$database='kp_race_'.bin2hex(random_bytes(6));$root=sys_get_temp_dir().'/'.$database;
$main->pdo->exec('CREATE DATABASE '.$database.' CHARACTER SET utf8mb4');
try{
    putenv('KODPAZAR_STORAGE='.$root);
    (new Installer())->install(['mode'=>$config['mode'],'packages_enabled'=>Mode::packages($config)?'1':'0','host'=>$config['host'],'port'=>$config['port']??3306,'database'=>$database,'username'=>$config['username'],'db_password'=>$config['password'],'email'=>'race@example.invalid','admin_password'=>'RaceFixturePassword123!','company'=>'Race initial']);
    $db=new Database(Config::read());$second=new Database(Config::read());
    $a=fixture13($db,'Race tenant A');$b=fixture13($db,'Race tenant B');
    $tenant=$a['tenant'];$line=array_diff_key($a,['tenant'=>true]);$other=$b['tenant'];
    $otherLine=array_diff_key($b,['tenant'=>true]);
    $stock=fn(array $x)=>$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$x['tenant'],$x['variant_id'],$x['warehouse_id']]);
    $orders=new Orders($db);
    $start=microtime(true);
    $tasks=[];for($i=0;$i<16;$i++)$tasks[]=['action'=>'order','tenant'=>$tenant,'reference'=>'RACE-'.$i,'line'=>$line,'status'=>'pending'];
    $results=ConcurrentProcesses::run($tasks);
    check13(count(array_filter($results,fn($r)=>$r['ok']))===10,'Exactly ten reservations must succeed');
    check13(count(array_filter($results,fn($r)=>!$r['ok']&&$r['status']===409))===6,'Oversell attempts must be rejected with 409');
    check13((int)$stock($a)['quantity']===10&&(int)$stock($a)['reserved']===10,'Reservation ledger mismatch');
    check13((int)$stock($b)['quantity']===10&&(int)$stock($b)['reserved']===0,'Other tenant stock changed');
    $ids=array_column(array_filter($results,fn($r)=>$r['ok']),'result');
    $tasks=[];foreach($ids as $id){$tasks[]=['action'=>'transition','tenant'=>$tenant,'id'=>$id,'operation'=>'pay'];$tasks[]=['action'=>'transition','tenant'=>$tenant,'id'=>$id,'operation'=>'pay'];}
    $results=ConcurrentProcesses::run($tasks);
    check13(count(array_filter($results,fn($r)=>$r['ok']))===20,'Duplicate payment must be idempotent');
    check13((int)$stock($a)['quantity']===0&&(int)$stock($a)['reserved']===0,'Payment deducted more or less than once');
    check13((int)$db->one("SELECT COUNT(*) n FROM stock_movements WHERE tenant_id=? AND delta=-1 AND reason LIKE 'order:%'",[$tenant])['n']===10,'Stock movement count differs from paid orders');
    $tasks=array_fill(0,8,['action'=>'order','tenant'=>$other,'reference'=>'DUPLICATE','line'=>$otherLine,'status'=>'pending']);
    $results=ConcurrentProcesses::run($tasks);
    check13(count(array_filter($results,fn($r)=>$r['ok']))===8&&count(array_unique(array_column($results,'result')))===1,'Concurrent duplicate order IDs differ');
    $duplicate=$results[0]['result'];
    $db->execute('INSERT INTO order_reservation_deadlines(tenant_id,order_id,expires_at) VALUES(?,?,DATE_SUB(NOW(),INTERVAL 1 MINUTE))',[$other,$duplicate]);
    $results=ConcurrentProcesses::run([['action'=>'expire','tenant'=>$other,'id'=>$duplicate],['action'=>'transition','tenant'=>$other,'id'=>$duplicate,'operation'=>'pay']]);
    check13((int)$stock($b)['quantity']===10&&(int)$stock($b)['reserved']===0,'Expired reservation payment race changed stock');
    check13($db->one('SELECT status FROM orders WHERE id=?',[$duplicate])['status']==='cancelled','Expired order not cancelled');
    $manual=(new ManualReservations($db))->create($other,$b['variant_id'],$b['warehouse_id'],2,5);
    $results=ConcurrentProcesses::run(array_fill(0,4,['action'=>'release','tenant'=>$other,'id'=>$manual]));
    check13(count(array_filter($results,fn($r)=>$r['ok']&&$r['result']===true))===1&&(int)$stock($b)['reserved']===0,'Duplicate manual release changed ledger');
    $foreign=ConcurrentProcesses::run([['action'=>'order','tenant'=>$tenant,'reference'=>'FOREIGN','line'=>$otherLine,'status'=>'paid']]);
    check13(!$foreign[0]['ok']&&in_array($foreign[0]['status'],[404,409],true),'Cross-tenant order accepted');
    $db->execute('INSERT INTO api_tokens(tenant_id,name,token_hash,scopes) VALUES(?,?,?,?)',[$tenant,'Quota fixture',hash('sha256','fixture'),'["products.read"]']);$token=$db->id();
    $clock=1700000040;
    $results=ConcurrentProcesses::run(array_fill(0,8,['action'=>'quota','token'=>$token,'time'=>$clock,'count'=>20]));
    check13(array_sum(array_column($results,'result'))===120,'Concurrent API quota exceeded or undercounted');
    check13(!(new ApiTraffic($db,fn()=>$clock-60))->allow($token),'Delayed previous minute reset quota');
    check13((new ApiTraffic($db,fn()=>$clock+60))->allow($token),'New minute did not reopen quota');
    (new DatabaseLease($db))->run('worker',function()use($second){
        check13(!(new Worker($second,Config::read()))->runOne(),'Second worker acquired active database lease');
        check13((new Worker($second,Config::read()))->recoverStale()===0,'Stale recovery bypassed lease');
        return true;
    },false);
    foreach(['notification','outbound'] as $purpose)(new DatabaseLease($db))->run($purpose,function()use($second,$purpose){
        $called=false;$result=(new DatabaseLease($second))->run($purpose,function()use(&$called){$called=true;return 1;},0);
        check13($result===0&&!$called,'Concurrent delivery lease bypassed');return true;
    },false);
    for($i=0;$i<215;$i++)$db->execute('INSERT INTO catalog_attributes(tenant_id,name,variation) VALUES(?,?,0)',[$tenant,'Load attribute '.$i]);
    $db->execute('INSERT INTO catalog_attributes(tenant_id,name,variation) VALUES(?,?,0)',[$other,'Foreign attribute']);
    $attributes=new Attributes($db);$first=$attributes->page($tenant,0);$secondPage=$attributes->page($tenant,(int)end($first)['id']);$last=$attributes->page($tenant,(int)end($secondPage)['id']);
    check13(count($first)===100&&count($secondPage)===100&&count($last)===15,'SQL cursor pagination lost or leaked attributes');
    (new PerformanceIndexes($db))->apply(); // repeat on the already migrated installation
    $plan=$db->all('EXPLAIN SELECT id FROM catalog_attributes WHERE tenant_id=? AND id>? ORDER BY id LIMIT 100',[$tenant,0]);
    check13(str_contains((string)$plan[0]['possible_keys'],'kp_attribute_cursor'),'Cursor index not available to optimizer');
    check13((int)$db->one("SELECT COUNT(*) n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME='kp_job_recovery'")['n']===3,'Recovery index missing');
    $operator=$db->one('SELECT id,tenant_id,role FROM account_identities WHERE role=? AND active=1 ORDER BY id LIMIT 1',[Mode::saas($config)?'platform_admin':'owner']);
    if(!$operator)throw new RuntimeException('Core race operator missing');
    if(Mode::saas($config)){
        $owner=(new \KodPazar\Core\AccountCredentials($db))->createOwner($tenant,'core-race@example.invalid','RaceFixturePassword123!');
        if(Mode::packages($config)){
            $db->execute("INSERT INTO plans(name,monthly_price,product_limit,connection_limit) VALUES('Core race plan',100,5,2)");$plan=$db->id();
            $db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status) VALUES(?,?,'active')",[$tenant,$plan]);
        }
    }else $owner=(int)$operator['id'];
    $apps=new \KodPazar\Domain\CoreApplicationRegistry($db);
    $app=$apps->register($operator,'core-race','Core race','1');
    $sector=$apps->sector($operator,'race-sector','1');
    $apps->status($operator,$app,1,'active');$apps->grant($operator,$app,$sector,true);
    $task=['action'=>'core-app-bind','operator'=>$operator,'app'=>$app,'sector'=>$sector,'external'=>'race-business','owner'=>$owner,'request'=>'same-request'];
    $race=ConcurrentProcesses::run([$task,$task]);
    check13(count(array_filter($race,fn($r)=>$r['ok']))===2&&count(array_unique(array_column($race,'result')))===1,'Concurrent binding must return one identity');
    if(Mode::saas($config)&&!Mode::packages($config)){
        $db->execute('UPDATE registration_settings SET enabled=1 WHERE id=1');
        (new \KodPazar\Domain\CoreApplicationProvisioning($db))->approve($operator,$app,true);
        $count=(int)$db->one('SELECT COUNT(*) n FROM tenants')['n'];
        $task=['action'=>'core-app-provision','principal'=>['app_id'=>$app,'external_tenant_id'=>'race-auto','subject'=>'verified-owner','role'=>'owner','active'=>true],'sector'=>$sector,'company'=>'Race auto','request'=>'same-auto-request'];
        $race=ConcurrentProcesses::run([$task,$task]);
        check13(count(array_filter($race,fn($r)=>$r['ok']))===2&&count(array_unique(array_column($race,'result')))===1&&(int)$db->one('SELECT COUNT(*) n FROM tenants')['n']===$count+1,'Concurrent automatic tenant must create exactly one identity');
    }
    $identity=new \KodPazar\Domain\HubServiceIdentity($db,'hub-race');
    $keyPair=sodium_crypto_sign_keypair();
    $kid=$identity->rotate($operator,$app,sodium_crypto_sign_publickey($keyPair));
    $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
    $assertion=['issuer'=>'core-race','audience'=>'hub-race','key_id'=>$kid,'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+60,'operation'=>'connection.read','payload_hash'=>hash('sha256','race-payload')];
    $signed=base64_encode(sodium_crypto_sign_detached(\KodPazar\Domain\HubServiceIdentity::message($assertion),sodium_crypto_sign_secretkey($keyPair)));
    $task=['action'=>'hub-assertion','assertion'=>$assertion,'signature'=>$signed];
    $race=ConcurrentProcesses::run([$task,$task]);
    check13(count(array_filter($race,fn($r)=>$r['ok']&&$r['result']===$app))===1&&count(array_filter($race,fn($r)=>!$r['ok']&&$r['status']===409))===1,'Concurrent signed assertion must have exactly one winner');
    check13((int)$db->one('SELECT COUNT(*) n FROM hub_assertion_replay WHERE app_id=? AND nonce_hash=?',[$app,hash('sha256',$assertion['nonce'])])['n']===1,'Replay ledger must contain one nonce');
    echo "PASS H02 concurrent signed assertion exactly one winner across independent PHP processes\n";
    echo "PASS Core concurrent initial binding and mode-specific provisioning\n";
    echo 'PASS session 13 concurrent orders, reservations, payments, quota, tenant isolation, worker leases and index/cursor acceptance; seconds='.round(microtime(true)-$start,2)."\n";
}finally{
    putenv('KODPAZAR_STORAGE='.$storage);
    $main->pdo->exec('DROP DATABASE IF EXISTS '.$database);
    \KodPazar\Core\BackupFiles::clean($root);
}
