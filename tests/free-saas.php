<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Installer,Database,Mode,ApiTokens,HttpError,PlanLimits};
use KodPazar\Domain\{Catalog,Registration,Publishing,NotificationPreferences};
use KodPazar\Modules\{Registry,PackageManager,Worker};

function auditPair(array $change,?string $before,?string $after): bool
{
    return count($change)===2&&array_key_exists('before',$change)&&array_key_exists('after',$change)&&$change['before']===$before&&$change['after']===$after;
}
function check(bool $condition,string $message): void {
    if(!$condition)throw new RuntimeException($message);
    echo "PASS $message\n";
}
$storage=getenv('KODPAZAR_STORAGE')?:sys_get_temp_dir().'/kodpazar-free-'.bin2hex(random_bytes(8));
putenv('KODPAZAR_STORAGE='.$storage);
(new Installer())->install(['mode'=>'saas','packages_enabled'=>'0','host'=>getenv('MYSQL_HOST')?:'127.0.0.1','port'=>getenv('MYSQL_PORT')?:3306,'database'=>getenv('MYSQL_DATABASE')?:'kodpazar_test','username'=>getenv('MYSQL_USER')?:'root','db_password'=>getenv('MYSQL_PASSWORD')?:'root','email'=>'platform@example.invalid','admin_password'=>'PlatformPassword123!']);
$config=Config::read();$db=new Database($config);
check(Mode::saas($config)&&!Mode::packages($config),'fresh free SaaS installation');
check((new \KodPazar\Core\Migrations($db,'saas'))->pending()===[],'all migrations applied');
$installedMigrations=new \KodPazar\Core\Migrations($db,'saas');
check($installedMigrations->pending()===[]&&$installedMigrations->apply()===[],'PHP-backed migrations close installation cleanly and are restartable');
require __DIR__.'/schema-update-fixture.php';schemaUpdateFixture($db,$config);
check($db->one("SELECT COUNT(*) n FROM schema_versions WHERE version IN ('3.69.0-core','3.72.0-core','3.73.0-core')")['n']==3,'all provider migration versions recorded');
(new \KodPazar\Core\ProviderObservationGuards($db))->verifyBackup();
check((int)$db->one('SELECT 1 n')['n']===1,'connection usable after provider trigger and index migrations');

$registration=new Registration($db);
check($registration->enabled(),'free registration without plan');
$token=$registration->request('Free firm','free@example.invalid','FreePassword123!','127.0.0.1');
$registration->verify('free@example.invalid',$token,'FreePassword123!','127.0.0.1');
$registration->approve((int)$registration->rows()[0]['id']);
$user=$db->one("SELECT * FROM account_identities WHERE email='free@example.invalid'");
$tenant=(int)$user['tenant_id'];
check($tenant>0&&!$db->one('SELECT * FROM subscriptions WHERE tenant_id=?',[$tenant]),'approved free membership has no subscription');
$registration->configure(false,null,0);check(!$registration->enabled(),'registration may still be closed');
$registration->configure(true,null,0);
check($registration->enabled(),'free registration reopens without plan');
$catalog=new Catalog($db,$config);
$catalogRequests=new \KodPazar\Domain\GlobalCatalogRequests($db);
$platformActor=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE role='platform_admin' AND active=1");
$request=$catalogRequests->submit($user,'brand','Central request fixture','General brand');
check($catalogRequests->submit($user,'brand','Central request fixture','General brand')===$request,'catalog request pending replay idempotent');
check(count($catalogRequests->rows($user)['rows'])===1&&count($catalogRequests->rows($platformActor)['rows'])===1,'catalog request owner and platform listing');
try{$catalogRequests->review($user,$request,'reviewed','Denied');$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'tenant cannot review central catalog request');
try{$catalogRequests->rows(array_replace($user,['role'=>'staff']));$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'staff cannot read owner catalog request');
try{$catalogRequests->rows(array_replace($user,['tenant_id'=>$tenant+10000]));$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'catalog request substituted tenant rejected');
$catalogRequests->review($platformActor,$request,'reviewed','Reviewed only');
check($catalogRequests->rows($user)['rows'][0]['status']==='reviewed'&&!$db->one("SELECT id FROM global_catalog_brands WHERE name='Central request fixture'"),'catalog request review does not create brand or grant publication');
try{$catalogRequests->review($platformActor,$request,'rejected','Changed');$denied=false;}catch(HttpError $e){$denied=$e->status===409;}
check($denied,'terminal catalog request review immutable');
$product=$catalog->create($tenant,['name'=>'Free fixture','sku'=>'FREE-1','price'=>'20','cost'=>'10']);
$api=(new ApiTokens($db))->issue($tenant,'Free fixture',['products.read','products.write']);
check((int)$db->one('SELECT COUNT(*) n FROM products WHERE tenant_id=?',[$tenant])['n']===1,'catalog works without subscription');
$db->transaction(fn()=>(new PlanLimits($db))->enforce($tenant,'warehouses'));
check(!in_array('subscription.expiring',(new NotificationPreferences($db))->allowed($user),true),'subscription notices hidden');
$hooks=new \KodPazar\Domain\OutboundWebhooks($db,$config);
check($hooks->eligible($tenant),'free SaaS outbound webhook eligibility without subscription');
$hookSecret=$hooks->create($tenant,'Free mode webhook fixture','https://hooks.example.com/events',['stock.low']);
$hook=$hooks->rows($tenant)[0];
check(strlen($hookSecret)===64&&!isset($hook['secret']),'free SaaS webhook secret one-time display');
$hooks->disable($tenant,(int)$hook['id']);
$pair=sodium_crypto_sign_keypair();
file_put_contents($storage.'/module-public.key',base64_encode(sodium_crypto_sign_publickey($pair)));
$archive=$storage.'/free-fixture.zip';
$zip=new ZipArchive();$zip->open($archive,ZipArchive::CREATE);
$zip->addFromString('manifest.json',json_encode(['id'=>'free-fixture','name'=>'Free fixture module','type'=>'marketplace','version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0','entrypoint'=>'adapter.php','capabilities'=>['publish_product','sync_stock','sync_price','test_connection'],'fields'=>[]]));
$zip->addFromString('adapter.php','<?php return new class implements \\KodPazar\\Modules\\Adapter { public function execute(string $operation,array $credentials,array $payload,string $idempotencyKey):array { return ["status"=>"published","external_id"=>"fixture-free"]; }};');
$zip->close();
$manager=new PackageManager($db);
$registry=new Registry($db,$config);
check($registry->available($tenant,false)===[],'uninstalled modules unavailable');
$manager->install($archive,base64_encode(sodium_crypto_sign_detached(file_get_contents($archive),sodium_crypto_sign_secretkey($pair))));
check($registry->available($tenant,false)===[],'globally inactive modules unavailable');
$manager->change('free-fixture','activate');
check(count($registry->available($tenant,false))===1,'active installed module available without grant');
$registry->toggle($tenant,'free-fixture',true);
$registry->addConnection($tenant,'free-fixture','Free account',[]);
$connection=(int)$registry->connections($tenant)[0]['id'];
$db->pdo->beginTransaction();
try{
    $db->execute('UPDATE global_catalog_policy SET legacy_locked=1 WHERE id=1');
    $resourceApi=new \KodPazar\Http\ApiResources($db,$config);
    foreach(['categories','brands','attributes'] as $resource){
        foreach(['POST','PATCH','DELETE'] as $method){
            try{$resourceApi->mutate($tenant,$resource,$method,['id'=>1,'name'=>'Forbidden free fixture']);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
            check($denied,'free SaaS locked catalog rejects '.$resource.' '.$method);
        }
    }
    try{(new \KodPazar\Domain\Mappings($db,$registry))->save($tenant,'free-fixture',$connection,'brand',1,'forbidden');$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
    check($denied,'free SaaS locked catalog rejects tenant mapping');
    try{$catalog->create($tenant,['name'=>'Unclassified free fixture','sku'=>'FREE-LOCKED','price'=>'2','cost'=>'1']);$denied=false;}catch(HttpError $e){$denied=$e->status===422;}
    check($denied&&!$db->one('SELECT id FROM products WHERE tenant_id=? AND sku=?',[$tenant,'FREE-LOCKED']),'free SaaS locked catalog requires central classification');
}finally{$db->pdo->rollBack();}
check((new Publishing($db,$registry))->queue($tenant,$product,[$connection])===1,'free member can queue integration');
check((new Worker($db,$config))->runOne(),'worker processes free member job');
$healthRows=(new \KodPazar\Modules\ConnectionHealth($db,$registry))->rows($tenant,'free-fixture');
check(count($healthRows)===1&&$healthRows[0]['completed']>=1&&$healthRows[0]['connection_id']===$connection,'free SaaS connection health available');
$healthAlerts=new \KodPazar\Modules\ConnectionHealthAlerts($db,$registry);
check($healthAlerts->inspect($tenant)===0,'healthy connection emits no warning');
$healthPrefs=new NotificationPreferences($db);
check(in_array('connection.health',$healthPrefs->allowed($user),true),'owner can opt into health notices');
$healthPrefs->save($tenant,$user,['connection.health'],['connection.health']);
$db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key,status) VALUES(?,?,'test_connection','{}',?,'review')",[$tenant,$connection,hash('sha256','free-health-episode')]);
$healthJob=$db->id();
check($healthAlerts->inspect($tenant)===1&&$healthAlerts->inspect($tenant)===0,'free SaaS health episode notified once');
$healthNotice=$db->one("SELECT id,payload FROM domain_events WHERE tenant_id=? AND event_type='connection.health' ORDER BY id DESC LIMIT 1",[$tenant]);
check((bool)$db->one('SELECT id FROM notification_deliveries WHERE event_id=? AND user_id=?',[$healthNotice['id'],$user['id']]),'health email queued by opt-in');
$healthMailCount=(new \KodPazar\Domain\NotificationMail($db))->tick(static fn($email,$subject,$body)=>$email==='free@example.invalid'&&str_contains($body,'Bağlantı işlem sağlığı uyarısı'));
check($healthMailCount===1,'health notice accepted by fixture mail transport');
$db->execute("UPDATE jobs SET status='done' WHERE tenant_id=? AND id=?",[$tenant,$healthJob]);
check($healthAlerts->inspect($tenant)===0,'healthy observation resets warning episode');
$db->execute("UPDATE jobs SET status='review' WHERE tenant_id=? AND id=?",[$tenant,$healthJob]);
check($healthAlerts->inspect($tenant)===1,'new warning episode creates new notice');
$db->execute("UPDATE jobs SET status='done' WHERE tenant_id=? AND id=?",[$tenant,$healthJob]);
$healthAlerts->inspect($tenant);
$registry->toggle($tenant,'free-fixture',false);
check(!(new \KodPazar\Domain\NotificationEvents($db))->visible($tenant,'connection.health',json_decode($healthNotice['payload'],true)),'disabled module health notification hidden');
check($healthAlerts->inspect($tenant)===0,'disabled free module emits no alert');
$registry->toggle($tenant,'free-fixture',true);
check($db->one('SELECT status FROM listings WHERE tenant_id=? AND product_id=?',[$tenant,$product])['status']==='published','free listing confirmed by test adapter');
$versionNotices=new \KodPazar\Modules\ModuleVersionNotices($db,$registry);
check($versionNotices->inspect($tenant)===0,'free module first observation is baseline');
$healthPrefs->save($tenant,$user,['connection.health','module.version_changed'],['module.version_changed']);
$sourceZip=new ZipArchive();check($sourceZip->open($archive)===true,'original signed fixture readable');
$versionManifest=json_decode($sourceZip->getFromName('manifest.json'),true);$versionManifest['version']='1.1.0';
$versionAdapter=$sourceZip->getFromName('adapter.php');$sourceZip->close();
$versionArchive=$storage.'/free-fixture-v2.zip';
$versionZip=new ZipArchive();check($versionZip->open($versionArchive,ZipArchive::CREATE)===true,'new signed fixture archive');
$versionZip->addFromString('manifest.json',json_encode($versionManifest));$versionZip->addFromString('adapter.php',$versionAdapter);$versionZip->close();
$manager->change('free-fixture','deactivate');
$manager->install($versionArchive,base64_encode(sodium_crypto_sign_detached(file_get_contents($versionArchive),sodium_crypto_sign_secretkey($pair))));
check($versionNotices->inspect($tenant)===0,'free inactive upgrade hidden');
$manager->change('free-fixture','activate');
check($versionNotices->inspect($tenant)===1&&$versionNotices->inspect($tenant)===0,'free version change notified once');
$versionNotice=$db->one("SELECT id,payload FROM domain_events WHERE tenant_id=? AND event_type='module.version_changed' ORDER BY id DESC LIMIT 1",[$tenant]);
check((bool)$db->one('SELECT id FROM notification_deliveries WHERE event_id=? AND user_id=?',[$versionNotice['id'],$user['id']]),'version mail opt-in queued');
check((new \KodPazar\Domain\NotificationMail($db))->tick(static fn($email,$subject,$body)=>$email==='free@example.invalid'&&str_contains($body,'Modül sürümü değişti'))===1,'version notice fixture mail accepted');

$db->execute("INSERT INTO tenants(name) VALUES('Other firm')");
$other=$db->id();
check($registry->connections($other)===[],'firm connection isolation');
$shipping=(new \KodPazar\Domain\ShippingReport($db,$registry))->read($tenant,'2000-01-01','2099-01-01');
check($shipping['accounts']===[]&&$shipping['return_accounts']===[],'free SaaS without shipping module has no provider report');
check((new \KodPazar\Domain\ShippingTariffs($db,$registry))->compare($tenant,'1')===[],'free SaaS uninstalled shipping tariffs hidden');
check((new \KodPazar\Domain\ShippingCharges($db,$registry))->summary($tenant,'2000-01-01','2099-01-01')===[],'free SaaS uninstalled shipping charges hidden');
$emptyTiming=(new \KodPazar\Domain\DeliveryObservations($db))->summary($tenant,$connection,'2000-01-01','2099-01-01',false);
check($emptyTiming['timed_packages']===0&&$emptyTiming['average_hours']===null,'free SaaS empty delivery timing is unknown, not zero');
$db->execute("INSERT INTO plans(name,monthly_price,product_limit,connection_limit) VALUES('Preserved plan',99,0,0)");
$plan=$db->id();
$freeStaff=(new \KodPazar\Core\AccountCredentials($db))->createStaff($tenant,'free-staff@example.invalid','FreeStaffPassword123!');
$staffRoles=new \KodPazar\Core\Roles($db);
$staffRoles->assign($tenant,$freeStaff,$staffRoles->save($tenant,0,'Fixture catalog',['dashboard.read','catalog.read','catalog.write']));
$manifest=json_decode($db->one("SELECT manifest FROM modules WHERE id='free-fixture'")['manifest'],true);
$manifest['capabilities'][]='lookup_remote';
$manifest['actions']=[['operation'=>'lookup_remote','label'=>'Lookup','fields'=>[]]];
$manifest['pages']=[['id'=>'lookup','label'=>'Lookup page','actions'=>['lookup_remote'],'reports'=>[]],['id'=>'private','label'=>'Private fixture page','actions'=>['lookup_remote'],'reports'=>[]]];
$db->execute("UPDATE modules SET manifest=? WHERE id='free-fixture'",[json_encode(\KodPazar\Modules\Manifest::validate($manifest))]);
$registry->addConnection($tenant,'free-fixture','Second free account',[]);
$pageGrant=new \KodPazar\Core\StaffModulePages($db,$registry);
$pageGrant->save($user,$freeStaff,'free-fixture','execute');
$scope=new \KodPazar\Core\ModulePageScope($db,$registry);
$scope->save($user,$freeStaff,'free-fixture',true,[$connection],['lookup_remote'],['lookup']);
$view=(new \KodPazar\Modules\Pages($db,$registry))->page($tenant,'free-fixture','lookup',$scope->read($tenant,$freeStaff,'free-fixture'));
$storeRestricted=(new \KodPazar\Modules\Pages($db,$registry))->page($tenant,'free-fixture','lookup',$scope->read($tenant,$freeStaff,'free-fixture'),[]);
check($storeRestricted['connections']===[],'empty store scope cannot expose module connections');
check(count($view['connections'])===1&&count($view['actions'])===1,'free SaaS scoped module page');

$db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status,ends_at) VALUES(?,?,'suspended','2020-01-01')",[$other,$plan]);
$before=$db->one('SELECT * FROM subscriptions WHERE tenant_id=?',[$other]);
$paid=$config;$paid['packages_enabled']=true;Config::write($paid);
check((new Registry($db,$paid))->available($tenant,false)===[],'restored package mode enforces grants');
try{(new Catalog($db,$paid))->create($tenant,['name'=>'Denied','sku'=>'DENIED','price'=>'1','cost'=>'1']);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'free tenant requires assignment after reactivation');
Config::write($config);
check($db->one('SELECT * FROM subscriptions WHERE tenant_id=?',[$other])===$before,'old subscription preserved unchanged');
check((int)$db->one('SELECT COUNT(*) n FROM subscription_payments')['n']===0,'mode change creates no charges');
$auditWarehouse=$db->one('SELECT id FROM warehouses WHERE tenant_id=? ORDER BY id LIMIT 1',[$tenant]);
if(!$auditWarehouse){$db->execute('INSERT INTO warehouses(tenant_id,name) VALUES(?,?)',[$tenant,'Audit fixture warehouse']);$auditWarehouse=['id'=>$db->id()];}
$auditVariant=$db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? ORDER BY id LIMIT 1',[$tenant,$product]);
(new \KodPazar\Domain\WarehouseOperations($db))->policy($tenant,(int)$auditVariant['id'],(int)$auditWarehouse['id'],0,1,(int)$user['id']);
(new \KodPazar\Domain\WarehouseOperations($db))->countStock($tenant,(int)$auditVariant['id'],(int)$auditWarehouse['id'],3,(int)$user['id']);
$freeCountAudit=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.stock_count']);
check(count($freeCountAudit)===1&&auditPair(json_decode($freeCountAudit[0]['changes'],true)['quantity'],'0','3'),'free physical count audited');
$freeInventory=new \KodPazar\Domain\Inventory($db);
$freeInventory->adjust($tenant,(int)$auditVariant['id'],(int)$auditWarehouse['id'],1,'manual',(int)$user['id']);
$freeAdjust=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.stock_adjustment']);
check(count($freeAdjust)===1&&auditPair(json_decode($freeAdjust[0]['changes'],true)['quantity'],'3','4'),'free adjustment audited');
$freeReserve=new \KodPazar\Domain\Reservations($db);
$freeReserve->adjust($tenant,(int)$auditVariant['id'],(int)$auditWarehouse['id'],1,(int)$user['id']);
$freeReserve->adjust($tenant,(int)$auditVariant['id'],(int)$auditWarehouse['id'],-1,(int)$user['id']);
$freeReserveAudit=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.stock_reservation']);
check(count($freeReserveAudit)===2&&auditPair(json_decode($freeReserveAudit[0]['changes'],true)['reserved'],'1','0'),'free reservation and release audited');
$freeTimed=new \KodPazar\Domain\ManualReservations($db);
$freeTimedId=$freeTimed->create($tenant,(int)$auditVariant['id'],(int)$auditWarehouse['id'],1,5,(int)$user['id']);
check($freeTimed->release($tenant,$freeTimedId,false,(int)$user['id']),'free timed reservation released');
$freeTimedAudits=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.timed_reservation']);
check(count($freeTimedAudits)===2&&auditPair(json_decode($freeTimedAudits[0]['changes'],true)['active'],'1','0'),'free timed reservation audit');
$freeDamage=new \KodPazar\Domain\DamagedInventory($db);
$freeDamage->move($tenant,(int)$auditVariant['id'],(int)$auditWarehouse['id'],1,'quarantine',(int)$user['id']);
$freeDamage->move($tenant,(int)$auditVariant['id'],(int)$auditWarehouse['id'],1,'recover',(int)$user['id']);
$freeDamageAudit=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.damage_recover']);
check(count($freeDamageAudit)===1&&auditPair(json_decode($freeDamageAudit[0]['changes'],true)['damaged_quantity'],'1','0'),'free damage audit');
$freePaymentOrders=new \KodPazar\Domain\Orders($db);
$freePaymentOrder=$freePaymentOrders->recordMany($tenant,'manual','FREE-PAYMENT-AUDIT',[['variant_id'=>(int)$auditVariant['id'],'warehouse_id'=>(int)$auditWarehouse['id'],'quantity'=>1,'price'=>'2']],[],'pending',(int)$user['id']);
$freePaymentOrders->transition($tenant,$freePaymentOrder,'pay',(int)$user['id']);
$freePaymentOrders->transition($tenant,$freePaymentOrder,'cancel',(int)$user['id']);
$freePaymentOrders->transition($tenant,$freePaymentOrder,'cancel',(int)$user['id']);
$freePaymentHistory=array_values(array_filter(\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.order_payment']),static fn($row)=>(int)$row['entity_id']===$freePaymentOrder));
check(count($freePaymentHistory)===3&&auditPair(json_decode($freePaymentHistory[0]['changes'],true)['status'],'paid','cancelled'),'free payment lifecycle audited once');
$freeReturnOrder=(new \KodPazar\Domain\Orders($db))->recordMany($tenant,'manual','FREE-RETURN-AUDIT',[['variant_id'=>(int)$auditVariant['id'],'warehouse_id'=>(int)$auditWarehouse['id'],'quantity'=>1,'price'=>'2']],[],'paid');
$freeOrderOps=new \KodPazar\Domain\OrderOperations($db);
$freeOrderOps->stage($tenant,$freeReturnOrder,(int)$user['id'],'preparing');
$freeOrderOps->stage($tenant,$freeReturnOrder,(int)$user['id'],'preparing');
$freeOrderStageHistory=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.order_stage']);
check(count($freeOrderStageHistory)===1&&auditPair(json_decode($freeOrderStageHistory[0]['changes'],true)['stage'],'new','preparing'),'free order stage audited once');
check(\KodPazar\Core\Audit::search($db,$other,['action_filter'=>'change.order_stage'])===[],'free stage audit isolated');
$freeReturnItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=? AND order_id=?',[$tenant,$freeReturnOrder])['id'];
$freeReturnRequests=new \KodPazar\Domain\ReturnRequests($db);
$freeReturnId=$freeReturnRequests->create($tenant,$freeReturnItem,1,'withdrawal','Private fixture note',(int)$user['id']);
$freeReturnRequests->advance($tenant,$freeReturnId,(int)$user['id'],'approve',false);
$freeReturnRequests->advance($tenant,$freeReturnId,(int)$user['id'],'receive',true);
$freeReturnRequests->advance($tenant,$freeReturnId,(int)$user['id'],'complete',true,'FREE-RETURN-REFERENCE');
$freeReturnHistory=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.return_request']);
check(count($freeReturnHistory)===4&&!str_contains(json_encode($freeReturnHistory),'Private fixture note'),'free return workflow audited with privacy');
$freeRefundHistory=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.order_refund']);
check(count($freeRefundHistory)===1&&auditPair(json_decode($freeRefundHistory[0]['changes'],true)['refund_amount'],null,'2.00'),'free recorded refund audited');
$freeRestockHistory=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.return_restock']);
check(count($freeRestockHistory)===1&&auditPair(json_decode($freeRestockHistory[0]['changes'],true)['quantity'],'3','4'),'free return restock audited');
check(\KodPazar\Core\Audit::search($db,$other,['action_filter'=>'change.order_refund'])===[],'free refund audit tenant isolated');
check(\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.stock%'])===[],'free audit search treats percent literally');
$freePolicyAudits=\KodPazar\Core\Audit::search($db,$tenant,['action_filter'=>'change.inventory_policy']);
check(count($freePolicyAudits)===1&&auditPair(json_decode($freePolicyAudits[0]['changes'],true)['safety_stock'],'0','1'),'free SaaS threshold audit');
check(\KodPazar\Core\Audit::search($db,$other,['action_filter'=>'change.inventory_policy'])===[],'free threshold audit isolated');
$combinedStaff=(new \KodPazar\Core\AccountCredentials($db))->createStaff($tenant,'combined-staff@example.invalid','CombinedPassword123!');
$staffRoles->assign($tenant,$combinedStaff,$staffRoles->save($tenant,0,'Fixture operations',['dashboard.read','catalog.read','inventory.read','inventory.write','orders.read','orders.write','reports.read']));
$combinedService=new \KodPazar\Core\StaffResourceScope($db,$registry);
$combinedService->save($user,$combinedStaff,'combined',[(int)$auditWarehouse['id']],['adjust'],[$connection]);
$combinedUser=$combinedService->apply(['role'=>'staff','tenant_id'=>$tenant,'id'=>$combinedStaff]);
$combinedScope=$combinedUser['resource_scope'];
$allowedOrder=$freePaymentOrders->recordMany($tenant,'connection:'.$connection,'SCOPE-ALLOWED',[['variant_id'=>(int)$auditVariant['id'],'warehouse_id'=>(int)$auditWarehouse['id'],'quantity'=>1,'price'=>'2']],[],'paid');
$hiddenOrder=$freePaymentOrders->recordMany($tenant,'manual','SCOPE-HIDDEN',[['variant_id'=>(int)$auditVariant['id'],'warehouse_id'=>(int)$auditWarehouse['id'],'quantity'=>1,'price'=>'2']],[],'paid');
$scopedOrders=new \KodPazar\Domain\ScopedOrders($db);
check(array_map('intval',array_column($scopedOrders->search($tenant,$combinedScope,[]),'id'))===[$allowedOrder],'combined order scope intersects store and warehouse');
try{$scopedOrders->requireOrder($tenant,$combinedScope,$hiddenOrder);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'combined order detail denies unassigned order');
check(count($scopedOrders->daily($tenant,$combinedScope,\KodPazar\Domain\ReportPeriod::fromQuery([])))===1,'combined scoped sales report');
$allowedItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=? AND order_id=?',[$tenant,$allowedOrder])['id'];
$hiddenItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=? AND order_id=?',[$tenant,$hiddenOrder])['id'];
$scopedOrders->requireRelated($tenant,$combinedScope,'order_items',$allowedItem);
try{$scopedOrders->requireRelated($tenant,$combinedScope,'order_items',$hiddenItem);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'foreign scope return line denied');
check(array_map('intval',array_column((new \KodPazar\Domain\OrderReturns($db))->lines($tenant,$combinedScope),'id'))===[$allowedItem],'return options scoped in SQL');
$financeRows=(new \KodPazar\Domain\ScopedFinancialReport($db))->rows($tenant,$combinedScope,\KodPazar\Domain\ReportPeriod::fromQuery([]));
check(count($financeRows)===1&&(float)$financeRows[0]['gross']===2.0,'scoped financial aggregate excludes hidden order');
$beforeImport=$db->one('SELECT quantity FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$auditVariant['id'],$auditWarehouse['id']]);
$importFile=$storage.'/scoped-import.xlsx';
\KodPazar\Domain\Xlsx::write($importFile,[['sku','warehouse_id','quantity'],['FREE-1',(int)$auditWarehouse['id'],8],['FREE-1',2147483647,9]]);
try{(new \KodPazar\Domain\StockTransfer($db))->import($tenant,$importFile,$combinedStaff,[(int)$auditWarehouse['id']]);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied&&$beforeImport===$db->one('SELECT quantity FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$auditVariant['id'],$auditWarehouse['id']]),'forbidden Excel row rolls back entire import');
foreach(['0','0'.(string)$auditWarehouse['id'],(string)$auditWarehouse['id'].'.0',(string)PHP_INT_MAX.'0'] as $invalidWarehouse){
    \KodPazar\Domain\Xlsx::write($importFile,[['sku','warehouse_id','quantity'],['FREE-1',(int)$auditWarehouse['id'],8],['FREE-1',$invalidWarehouse,9]]);
    try{(new \KodPazar\Domain\StockTransfer($db))->import($tenant,$importFile,$combinedStaff,[(int)$auditWarehouse['id']]);$denied=false;}catch(HttpError $e){$denied=$e->status===422;}
    check($denied&&$beforeImport===$db->one('SELECT quantity FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$auditVariant['id'],$auditWarehouse['id']]),'malformed XLSX warehouse rejects entire scoped import');
}
unlink($importFile);
$previousPost=$_POST;
$inventoryController=new \KodPazar\Http\InventoryController($db,$config,$combinedUser,[],$registry);
try{
    $_POST=['action'=>'adjust','variant_id'=>(string)$auditVariant['id'],'warehouse_id'=>(string)$auditWarehouse['id'],'delta'=>'2.7'];
    try{$inventoryController->mutate('inventory');$denied=false;}catch(HttpError $e){$denied=$e->status===422;}
    check($denied&&$beforeImport===$db->one('SELECT quantity FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$auditVariant['id'],$auditWarehouse['id']]),'free SaaS malformed quantity cannot change stock');
}finally{$_POST=$previousPost;}
// Exercise the no-cost mutation without changing inherited or explicit costs.
$catalog->update($tenant,$product,['name'=>'Free fixture','description'=>'','price'=>'20'],(int)$user['id'],true);
check((float)$db->one('SELECT cost FROM products WHERE tenant_id=? AND id=?',[$tenant,$product])['cost']===10.0,'cost-preserving product update');
$manifest=json_decode($db->one("SELECT manifest FROM modules WHERE id='free-fixture'")['manifest'],true);
$manifest['capabilities'][]='warehouse_lookup';
$manifest['actions'][]=['operation'=>'warehouse_lookup','label'=>'Warehouse lookup','resource_scope'=>'warehouse','fields'=>['warehouse_id'=>['label'=>'Depo','type'=>'number','required'=>true]]];
$manifest['pages'][0]['actions'][]='warehouse_lookup';
$db->execute("UPDATE modules SET manifest=? WHERE id='free-fixture'",[json_encode(\KodPazar\Modules\Manifest::validate($manifest))]);
$pageGrant->save($user,$combinedStaff,'free-fixture','execute');
$scope->save($user,$combinedStaff,'free-fixture',true,[$connection],['warehouse_lookup'],['lookup']);
$def=$manifest['actions'][count($manifest['actions'])-1];
\KodPazar\Modules\WarehouseActionScope::enforce($db,$tenant,$def,['warehouse_id'=>(string)$auditWarehouse['id']],$combinedScope);
try{\KodPazar\Modules\WarehouseActionScope::enforce($db,$tenant,$def,['warehouse_id'=>'2147483647'],$combinedScope);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'warehouse module action denies forged warehouse');
$actionService=new \KodPazar\Modules\Actions($db,$registry);
$jobId=$actionService->queue($tenant,'free-fixture',$connection,'warehouse_lookup',['warehouse_id'=>(string)$auditWarehouse['id']],$combinedScope,$combinedUser,'lookup');
$queuedJob=$db->one('SELECT * FROM jobs WHERE id=?',[$jobId]);
$dispatchConnection=$db->one('SELECT * FROM connections WHERE id=?',[$connection]);
$dispatchPayload=json_decode($queuedJob['payload'],true);
$otherDispatchDb=new Database($config);$otherDispatchDb->pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
$otherRegistry=new Registry($otherDispatchDb,$config);
// Mirror Worker::runLocked: the dispatch snapshot precedes the atomic claim increment.
$db->execute("UPDATE jobs SET status='running',attempts=attempts+1,claimed_at=NOW() WHERE id=? AND status='queued' AND attempts=?",[$jobId,$queuedJob['attempts']]);
$called=0;
check(\KodPazar\Modules\AuthorizedDispatch::sameManifest($manifest,json_decode($db->one("SELECT manifest FROM modules WHERE id='free-fixture'")['manifest'],true)),'JSON object key order is not a manifest change');
$changedManifest=$manifest;$changedManifest['version']='99.0.0';
try{(new \KodPazar\Modules\AuthorizedDispatch($db,$registry))->run($queuedJob,$dispatchConnection,$changedManifest,$dispatchPayload,function()use(&$called){$called++;return [];});$denied=false;}catch(\KodPazar\Modules\DispatchDenied $e){$denied=true;}
check($denied&&$called===0,'changed manifest rejected before adapter');
$staleDispatchJob=$queuedJob;
$staleDispatchJob['attempts']=(int)$queuedJob['attempts']-1;
try{(new \KodPazar\Modules\AuthorizedDispatch($db,$registry))->run($staleDispatchJob,$dispatchConnection,$manifest,$dispatchPayload,function()use(&$called){$called++;return [];});$denied=false;}catch(\KodPazar\Modules\DispatchDenied $e){$denied=true;}
check($denied&&$called===0,'stale claim rejected in free SaaS before adapter');
(new \KodPazar\Modules\AuthorizedDispatch($db,$registry))->run($queuedJob,$dispatchConnection,$manifest,$dispatchPayload,function()use($otherDispatchDb,$otherRegistry,$user,$combinedStaff,&$called){
    $called++;
    try{(new \KodPazar\Core\StaffModulePages($otherDispatchDb,$otherRegistry))->save($user,$combinedStaff,'free-fixture','read');$blocked=false;}
    catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}
    check($blocked,'concurrent permission revocation waits for authorized dispatch');
    return ['status'=>'completed'];
});
check($called===1,'authorized dispatch callback executed once');
$pageGrant->save($user,$combinedStaff,'free-fixture','read');
try{(new \KodPazar\Modules\JobAuthorization($db,$registry))->enforce($queuedJob,'free-fixture',$manifest,json_decode($queuedJob['payload'],true));$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'queued job loses authority after grant revoked');
$pageGrant->save($user,$combinedStaff,'free-fixture','execute');
try{(new \KodPazar\Modules\AuthorizedDispatch($db,$registry))->run($queuedJob,$dispatchConnection,$manifest,$dispatchPayload,function()use(&$called){$called++;return ['status'=>'completed'];});$denied=false;}
catch(\KodPazar\Modules\DispatchDenied $e){$denied=true;}
check($denied&&$called===1,'regranted permission does not revive stale queued action');
$db->execute("UPDATE jobs SET status='queued',claimed_at=NULL WHERE id=?",[$jobId]);
$legacyKey=hash('sha256','legacy-fixture-action');
$db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)",[$tenant,$connection,'warehouse_lookup',json_encode($dispatchPayload),$legacyKey]);
$legacyJob=$db->id();
$dispatchWorker=new Worker($db,$config);
for($attempt=0;$attempt<100;$attempt++){
    $states=$db->all('SELECT status FROM jobs WHERE id IN (?,?)',[$jobId,$legacyJob]);
    if(count(array_filter($states,fn($r)=>$r['status']==='review'))===2)break;
    if(!$dispatchWorker->runOne())break;
}
foreach([$jobId,$legacyJob] as $deniedJob){
    $state=$db->one('SELECT status,error FROM jobs WHERE id=?',[$deniedJob]);
    check($state['status']==='review'&&str_contains($state['error'],'uzak işlem başlatılmadı'),'worker blocks stale or legacy interactive job before adapter');
    check($db->one('SELECT job_id FROM job_results WHERE job_id=?',[$deniedJob])===null,'blocked job has no adapter result');
}
$draft=$catalog->create($tenant,['name'=>'Cost draft fixture','sku'=>'FREE-DRAFT','price'=>'25'],true);
check(!(bool)$db->one('SELECT active FROM products WHERE tenant_id=? AND id=?',[$tenant,$draft])['active'],'no-cost creation is inactive');
try{(new \KodPazar\Domain\CatalogOperations($db))->active($tenant,$draft,true,(int)$user['id']);$denied=false;}catch(HttpError $e){$denied=$e->status===409;}
check($denied,'unverified cost draft cannot activate');
check(!in_array($draft,array_map('intval',array_column((new \KodPazar\Domain\CatalogOperations($db))->search($tenant,[],$combinedScope),'id')),true),'unassigned draft not in scoped catalog');
$resolvedReturn=(int)$db->one('SELECT resolution_id FROM return_requests WHERE tenant_id=? AND id=?',[$tenant,$freeReturnId])['resolution_id'];
try{$scopedOrders->requireRelated($tenant,$combinedScope,'order_returns',$resolvedReturn);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'hidden refund reference denied');
$localScope=$combinedScope;$localScope['local_orders']=true;
$db->transaction(function()use($scopedOrders,$tenant,$localScope,$auditWarehouse,$auditVariant){
    $scopedOrders->validateLocalCreation($tenant,$localScope,['external_id'=>'MULTI-CHECK','lines'=>[['warehouse_id'=>$auditWarehouse['id'],'variant_id'=>$auditVariant['id']],['warehouse_id'=>$auditWarehouse['id'],'variant_id'=>$auditVariant['id']]]]);
});
file_put_contents($storage.'/combined-browser-fixture',json_encode(['allowed'=>$allowedOrder,'hidden'=>$hiddenOrder,'allowedItem'=>$allowedItem,'hiddenItem'=>$hiddenItem,'product'=>$product,'warehouse'=>$auditWarehouse['id'],'return'=>$resolvedReturn]),LOCK_EX);
file_put_contents($storage.'/free-browser-token',$api,LOCK_EX);chmod($storage.'/free-browser-token',0600);
$invites=new \KodPazar\Core\StaffInvitations($db);
$adminActor=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE role='platform_admin'");
$limits=new \KodPazar\Core\PersonnelLimits($db);
$limits->save($adminActor,$tenant, '2');
try{$invites->invite($user,'quota-blocked@example.invalid');$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'free SaaS personnel quota enforced');
$limits->save($adminActor,$tenant,'4');
$inviteCode=$invites->invite($user,'invite-fixture@example.invalid');
$inviteUser=$db->one("SELECT id,active FROM account_identities WHERE email='invite-fixture@example.invalid'");
check(!(bool)$inviteUser['active']&&$db->one('SELECT user_id FROM users WHERE user_id=?',[$inviteUser['id']])===null&&!str_contains(json_encode($db->one('SELECT * FROM staff_invitations WHERE user_id=?',[$inviteUser['id']])),$inviteCode),'pending invitation is inactive and hashed');
$rotated=$invites->invite($user,'invite-fixture@example.invalid');
try{$invites->activate('invite-fixture@example.invalid',$inviteCode,'InvitePassword123!','fixture');$denied=false;}catch(HttpError $e){$denied=$e->status===422;}
check($denied,'reissued invitation invalidates earlier token');
$invites->activate('invite-fixture@example.invalid',$rotated,'InvitePassword123!','fixture');
check(password_verify('InvitePassword123!',(new \KodPazar\Core\AccountCredentials($db))->hash((int)$inviteUser['id']))&&(bool)$db->one('SELECT active FROM account_identities WHERE id=?',[$inviteUser['id']])['active'],'invitation activates isolated credential');
try{$invites->activate('invite-fixture@example.invalid',$rotated,'InvitePassword123!','fixture');$denied=false;}catch(HttpError $e){$denied=$e->status===422;}
check($denied,'activation token cannot be reused');
check(!\KodPazar\Core\Permissions::allows(['role'=>'staff'],'orders',true),'new staff denied by default');
check((new \KodPazar\Core\PasswordReset($db))->issue('platform@example.invalid','fixture')===null,'public recovery excludes platform admin');
// A second connection must wait for the tenant's quota lock; it cannot reserve a parallel slot.
$competingDb=new Database($config);
$competingDb->pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
$db->pdo->beginTransaction();
try{
    $db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
    try{(new \KodPazar\Core\StaffInvitations($competingDb))->invite($user,'browser-invite@example.invalid');$blocked=false;}
    catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}
    check($blocked,'parallel invite respects tenant quota lock');
}finally{$db->pdo->rollBack();}
$browserInvite=$invites->invite($user,'browser-invite@example.invalid');
$browserInviteId=(int)$db->one("SELECT id FROM account_identities WHERE email='browser-invite@example.invalid'")['id'];
$invites->revoke($user,$browserInviteId);
try{$invites->activate('browser-invite@example.invalid',$browserInvite,'InvitePassword123!','fixture');$denied=false;}catch(HttpError $e){$denied=$e->status===422;}
check($denied,'revoked invite cannot activate');
$browserInvite=$invites->invite($user,'browser-invite@example.invalid');
try{$invites->invite($user,'over-quota@example.invalid');$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'pending accounts count against personnel quota');
if(getenv('KP_BROWSER_FIXTURE')==='1'){
    file_put_contents($storage.'/pending-browser-invite',$browserInvite,LOCK_EX);chmod($storage.'/pending-browser-invite',0600);
    $adminId=(int)$db->one("SELECT id FROM account_identities WHERE role='platform_admin'")['id'];
    $adminSecret=\KodPazar\Core\Totp::generate();
    $codes=(new \KodPazar\Core\Mfa($db,$config['key']))->enable($adminId,'PlatformPassword123!',$adminSecret,\KodPazar\Core\Totp::code($adminSecret,intdiv(time(),30)));
    check($db->one('SELECT user_id FROM admin_mfa WHERE user_id=?',[$adminId])!==null&&$db->one('SELECT user_id FROM user_mfa WHERE user_id=?',[$adminId])===null,'platform MFA physically isolated');
    file_put_contents($storage.'/admin-browser-code',json_encode(array_slice($codes,0,3)),LOCK_EX);chmod($storage.'/admin-browser-code',0600);
}
// Independent stock fixture; do not alter the existing browser permissions fixture.
$allocationProduct=$catalog->create($tenant,['name'=>'Exclusive stock fixture','sku'=>'EXCLUSIVE-1','price'=>'20','cost'=>'10']);
$allocationVariant=(int)$db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$allocationProduct])['id'];
$allocationWarehouse=(int)$auditWarehouse['id'];
$db->execute('INSERT INTO warehouses(tenant_id,name) VALUES(?,?)',[$tenant,'Allocation destination']);$allocationDestination=$db->id();
$registry->addConnection($tenant,'free-fixture','Allocation second store',[]);
$secondStore=(int)$db->one("SELECT id FROM connections WHERE tenant_id=? AND name='Allocation second store'",[$tenant])['id'];
$allocationInventory=new \KodPazar\Domain\Inventory($db);
$allocationInventory->adjust($tenant,$allocationVariant,$allocationWarehouse,10,'fixture');
$allocationService=new \KodPazar\Domain\StockAllocations($db);
$allocationService->save($tenant,$allocationVariant,$allocationWarehouse,$connection,6,$user,$registry);
$allocationService->save($tenant,$allocationVariant,$allocationWarehouse,$secondStore,3,$user,$registry);
check($allocationService->published($tenant,$allocationVariant,$connection,10)===6&&$allocationService->published($tenant,$allocationVariant,$secondStore,10)===3&&$allocationService->available($tenant,$allocationVariant,$allocationWarehouse,null)===1,'exclusive publication and local stock partition');
$expectConflict=static function(callable $action,string $label):void{try{$action();$denied=false;}catch(HttpError $e){$denied=$e->status===409;}check($denied,$label);};
$expectConflict(fn()=>$allocationService->save($tenant,$allocationVariant,$allocationWarehouse,$secondStore,5,$user,$registry),'allocation cannot exceed physical stock');
$expectConflict(fn()=>$allocationInventory->transfer($tenant,$allocationVariant,$allocationWarehouse,$allocationDestination,2),'normal transfer cannot consume allocation');
$expectConflict(fn()=>(new \KodPazar\Domain\WarehouseOperations($db))->countStock($tenant,$allocationVariant,$allocationWarehouse,8),'stock count protects allocations');
$expectConflict(fn()=>(new \KodPazar\Domain\Reservations($db))->adjust($tenant,$allocationVariant,$allocationWarehouse,2),'local reservation cannot consume allocation');
$allocationOrders=new \KodPazar\Domain\Orders($db);
$orderLine=['variant_id'=>$allocationVariant,'warehouse_id'=>0,'quantity'=>4,'price'=>'20'];
$allocationOrder=$allocationOrders->recordMany($tenant,'connection:'.$connection,'EXCLUSIVE-PENDING',[$orderLine],[],'pending');
check($allocationService->published($tenant,$allocationVariant,$connection,10)===2,'pending store order reserves allocation');
$expectConflict(fn()=>$allocationOrders->record($tenant,'connection:'.$connection,'EXCLUSIVE-OVER',$allocationVariant,$allocationWarehouse,3,'20'),'store cannot oversell own allocation');
$expectConflict(fn()=>$allocationOrders->record($tenant,'connection:'.$secondStore,'EXCLUSIVE-OTHER',$allocationVariant,$allocationWarehouse,4,'20'),'store cannot consume other store allocation');
$expectConflict(fn()=>$allocationService->save($tenant,$allocationVariant,$allocationWarehouse,$connection,3,$user,$registry),'allocation cannot fall below reserved quantity');
$expectConflict(fn()=>$allocationService->transfer($tenant,$allocationVariant,$allocationWarehouse,$allocationDestination,$connection,3,$user,$registry),'reserved allocated units cannot transfer');
$allocationOrders->transition($tenant,$allocationOrder,'pay');
check($allocationService->available($tenant,$allocationVariant,$allocationWarehouse,$connection)===2&&(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$allocationVariant,$allocationWarehouse])['quantity']===6,'payment consumes reservation and physical stock once');
$allocationOrders->transition($tenant,$allocationOrder,'cancel');
check($allocationService->available($tenant,$allocationVariant,$allocationWarehouse,$connection)===6,'paid cancellation restores original store allocation');
$allocationService->transfer($tenant,$allocationVariant,$allocationWarehouse,$allocationDestination,$connection,2,$user,$registry);
check($allocationService->available($tenant,$allocationVariant,$allocationDestination,$connection)===2&&$allocationService->available($tenant,$allocationVariant,$allocationWarehouse,$connection)===4,'allocated transfer preserves store ownership');
$competingStock=new Database($config);$competingStock->pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
$db->pdo->beginTransaction();
try{
    $allocationService->lock($tenant);
    try{(new \KodPazar\Domain\Orders($competingStock))->record($tenant,'connection:'.$connection,'EXCLUSIVE-RACE',$allocationVariant,$allocationWarehouse,4,'20');$blocked=false;}catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}
    check($blocked,'concurrent sale cannot bypass stock transaction lock');
}finally{$db->pdo->rollBack();}
$paidAllocation=$allocationOrders->record($tenant,'connection:'.$connection,'EXCLUSIVE-PAID',$allocationVariant,$allocationWarehouse,4,'20');
$expectConflict(fn()=>(new \KodPazar\Domain\Orders($competingStock))->record($tenant,'connection:'.$connection,'EXCLUSIVE-RACE',$allocationVariant,$allocationWarehouse,1,'20'),'second connection observes depleted allocation');
$allocationItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=? AND order_id=?',[$tenant,$paidAllocation])['id'];
(new \KodPazar\Domain\OrderReturns($db))->record($tenant,$paidAllocation,$allocationItem,1,true,'exclusive-return');
check($allocationService->available($tenant,$allocationVariant,$allocationWarehouse,$connection)===1,'physical refund restores original store allocation');
try{$allocationService->save($tenant,$allocationVariant,$allocationWarehouse,$connection,1,$combinedUser,$registry);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'personnel cannot assign store stock');
file_put_contents($storage.'/allocation-browser-fixture',json_encode(['variant'=>$allocationVariant,'warehouse'=>$allocationWarehouse,'connection'=>$connection]),LOCK_EX);
// Session 3: scoped catalog and safe import/duplicate fixtures, after prior worker tests.
$catalogScope=new \KodPazar\Domain\ScopedCatalog($db);
$detail=$catalogScope->detail($tenant,$product,$combinedScope);
check($detail['product']['id']===$product&&!array_key_exists('cost',$detail['product']),'scoped product detail contains no cost');
$catalog->addVariant($tenant,$product,['sku'=>'HIDDEN-DEPOT-VARIANT','barcode'=>'HIDDEN-BARCODE-947','price'=>'22','attributes'=>'{"fixture":"hidden"}']);
$hiddenVariant=(int)$db->one("SELECT id FROM variants WHERE tenant_id=? AND sku='HIDDEN-DEPOT-VARIANT'",[$tenant])['id'];
(new \KodPazar\Domain\Inventory($db))->adjust($tenant,$hiddenVariant,$allocationDestination,2,'fixture');
$detail=$catalogScope->detail($tenant,$product,$combinedScope);
check(!in_array($hiddenVariant,array_map('intval',array_column($detail['variants'],'id')),true),'scope omits other depot variant');
check((new \KodPazar\Domain\CatalogOperations($db))->search($tenant,['q'=>'HIDDEN-BARCODE-947'],$combinedScope)===[],'hidden barcode cannot disclose product membership');
try{$catalogScope->detail($tenant,$draft,$combinedScope);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
check($denied,'direct unassigned product detail denied');
$draftCopy=(new \KodPazar\Domain\BulkCatalog($db,$config))->duplicate($tenant,$draft,'FREE-DRAFT-COPY');
check((bool)$db->one('SELECT product_id FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$tenant,$draftCopy]),'duplicating unapproved product preserves cost draft');
$catalogFile=tempnam($storage,'catalog-safe-');
$writeRows=static function(string $path,array $rows):void{$out=fopen($path,'wb');foreach($rows as $row)fputcsv($out,$row,';','"','');fclose($out);};
$transfer=new \KodPazar\Domain\CatalogTransfer($db,$config);
try{
    $writeRows($catalogFile,[['sku','name','barcode','price','description'],['SAFE-IMPORT','Safe import fixture','','19','Description']]);
    $import=$transfer->import($tenant,$catalogFile,'csv',false,false,true);
    check($import['created']===1&&!$import['errors'],'cost-free CSV import creates draft');
    $safeProduct=$db->one("SELECT id,active,cost FROM products WHERE tenant_id=? AND sku='SAFE-IMPORT'",[$tenant]);
    check(!$safeProduct['active']&&(bool)$db->one('SELECT product_id FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$tenant,$safeProduct['id']]),'imported draft cannot sell before cost approval');
    $costBefore=$db->one('SELECT cost FROM products WHERE tenant_id=? AND id=?',[$tenant,$product])['cost'];
    $writeRows($catalogFile,[['sku','name','barcode','price','description'],['FREE-1','Free fixture','','24','Updated']]);
    $import=$transfer->import($tenant,$catalogFile,'csv',true,false,true);
    check($import['updated']===1&&$db->one('SELECT cost FROM products WHERE tenant_id=? AND id=?',[$tenant,$product])['cost']===$costBefore,'cost-free import update preserves cost');
    $writeRows($catalogFile,[['sku','name','barcode','cost','price','description'],['FREE-1','Forged','','0','24','']]);
    try{$transfer->import($tenant,$catalogFile,'csv',true,false,true);$denied=false;}catch(InvalidArgumentException $e){$denied=true;}
    check($denied,'cost-bearing workbook denied on cost-free import');
    $attrs=new \KodPazar\Domain\Attributes($db);
    $attribute=$attrs->create($tenant,'Session 3 size',true);$value=$attrs->value($tenant,$attribute,'Large');
    $writeRows($catalogFile,[['product_sku','sku','barcode','price','attribute_values'],['SAFE-IMPORT','SAFE-IMPORT-L','','19',json_encode([$attribute=>$value])],['SAFE-IMPORT','SAFE-IMPORT-BAD','','19',json_encode([$attribute=>2147483647])]]);
    $import=$transfer->import($tenant,$catalogFile,'csv',false,true,true,true);
    check($import['created']===1&&count($import['errors'])===1,'central variant import validates attribute ID and rejects invalid row');
    $variantId=(int)$db->one("SELECT id FROM variants WHERE tenant_id=? AND sku='SAFE-IMPORT-L'",[$tenant])['id'];
    check((int)$attrs->selected($tenant,$variantId,true)[$attribute]===$value,'central ID persisted on imported variant');
    $writeRows($catalogFile,[['product_sku','sku','barcode','price','attribute_values'],['SAFE-IMPORT','SAFE-IMPORT-DUP','','19',json_encode([$attribute=>$value])]]);
    $import=$transfer->import($tenant,$catalogFile,'csv',false,true,true,true);
    check($import['created']===0&&count($import['errors'])===1,'duplicate managed combination rejected');
}finally{unlink($catalogFile);}
file_put_contents($storage.'/scoped-catalog-browser-fixture',json_encode(['visible'=>$product,'hidden'=>$draft]),LOCK_EX);
$scopeVariants=$scopedOrders->localVariants($tenant,$localScope);
check($scopeVariants&&!(new \KodPazar\Domain\ScopedOrders($db))->localVariants($tenant,$combinedScope),'local variant selector requires explicit local order scope');
try{$db->transaction(fn()=>$scopedOrders->validateLocalCreation($tenant,$localScope,['external_id'=>'FORGED-WAREHOUSE','lines'=>[['warehouse_id'=>(string)$auditWarehouse['id'].'x','variant_id'=>$auditVariant['id']]]]));$denied=false;}catch(HttpError $e){$denied=$e->status===422;}
check($denied,'noncanonical warehouse ID rejected');
$db->pdo->beginTransaction();
try{
    $db->execute("INSERT INTO tenants(name) VALUES('Catalog request isolation fixture')");
    $otherTenant=$db->id();
    $otherId=(new \KodPazar\Core\AccountCredentials($db))->createOwner($otherTenant,'catalog-request-isolation@example.invalid','FixturePassword123!');
    $other=['id'=>$otherId,'tenant_id'=>$otherTenant,'role'=>'owner'];
    check($catalogRequests->rows($other)['rows']===[],'valid second owner cannot read first tenant requests');
    $otherRequest=$catalogRequests->submit($other,'brand','Central request fixture','General brand');
    check($otherRequest!==$request&&count($catalogRequests->rows($other)['rows'])===1,'identical requests stay tenant isolated');
    check(!in_array($otherRequest,array_map('intval',array_column($catalogRequests->rows($user)['rows'],'id')),true),'first owner cannot read second tenant request');
    for($i=0;$i<19;$i++)$catalogRequests->submit($other,'category','Rate fixture '.$i,'General category');
    try{$catalogRequests->submit($other,'category','Rate overflow','General category');$denied=false;}catch(HttpError $e){$denied=$e->status===429;}
    check($denied&&$catalogRequests->submit($other,'brand','Central request fixture','General brand')===$otherRequest,'catalog request limit and pending replay');
    $db->execute('UPDATE account_identities SET active=0 WHERE id=?',[$otherId]);
    try{$catalogRequests->submit($other,'brand','Disabled actor','General brand');$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
    check($denied,'revoked owner cannot submit catalog request');
}finally{$db->pdo->rollBack();}
require __DIR__.'/core-app-schema.php';
checkCoreApplicationSchema($db);
require __DIR__.'/h06-events-db.php';h06EventsDatabaseFixture($db,$config);
echo "Free SaaS integration suite passed\n";
