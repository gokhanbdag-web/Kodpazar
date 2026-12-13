<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{Config,Database,Mode,PlanLimits};
use KodPazar\Domain\{Catalog,Orders,WarehouseOperations,CarrierDeliveryTimes,CarrierTransitTimes};
use KodPazar\Modules\{PackageManager,Registry,Worker};

function checkSession(bool $ok,string $message): void
{
    if(!$ok)throw new RuntimeException($message);
}
$config=Config::read();$db=new Database($config);$registry=new Registry($db,$config);
$mode=$argv[2]??'';$phase=$argv[1]??'';
checkSession(in_array($mode,['personal','saas','saas-free'],true),'Unexpected test mode');
checkSession(Mode::saas($config)===($mode!=='personal')&&Mode::packages($config)===($mode==='saas'),'Incorrect installation mode');
$email=['personal'=>'owner@example.invalid','saas'=>'tenant@example.invalid','saas-free'=>'free@example.invalid'][$mode];
$owner=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE email=? AND role='owner' AND active=1",[$email]);
checkSession($owner!==null,'Acceptance owner missing');$tenant=(int)$owner['tenant_id'];
$storage=Config::directory();$statePath=$storage.'/sessions-4-7.json';
$manager=new PackageManager($db);

if($phase==='setup'){
    $modules=[
        'accept-market'=>['marketplace',['publish_product','discover_categories','discover_brands','import_questions','answer_question','import_campaigns','import_products','import_orders','import_returns','import_settlements','deliver_invoice','webhook_event','accept_file_echo'],['discover_categories']],
        'accept-invoice'=>['invoice',['create_document','import_documents','dispute_document','document_exchange_status','create_return_document'],['import_documents']],
        'accept-carrier'=>['shipping',['create_shipment','shipment_status','cancel_shipment','create_partial_shipment','partial_shipment_status','cancel_partial_shipment','create_return_shipment','return_shipment_status','cancel_return_shipment','shipping_quote'],[]],
    ];
    $pair=sodium_crypto_sign_keypair();
    // This installation is the disposable CI database and private CI storage only.
    $priorKey=file_get_contents($storage.'/module-public.key');
    file_put_contents($storage.'/module-public.key',base64_encode(sodium_crypto_sign_publickey($pair)),LOCK_EX);
    if(Mode::packages($config)){
        $plan=(int)$db->one('SELECT plan_id FROM subscriptions WHERE tenant_id=?',[$tenant])['plan_id'];
        $db->execute('UPDATE plans SET product_limit=product_limit+10,connection_limit=connection_limit+10 WHERE id=?',[$plan]);
        (new PlanLimits($db))->save($plan,[]);
    }
    $state=['tenant'=>$tenant,'email'=>$email,'modules'=>[]];
    try{
        foreach($modules as $id=>[$type,$caps,$paging]){
            $path=$storage.'/'.$id.'.zip';
            $zip=new ZipArchive();checkSession($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true,'Test archive open failed');
            $zip->addFromString('manifest.json',json_encode(['id'=>$id,'name'=>$id,'type'=>$type,'version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0','entrypoint'=>'adapter.php','capabilities'=>$caps,'fields'=>$type==='marketplace'?['fixture_secret'=>['label'=>'Test secret','type'=>'password','required'=>true]]:[],'auto_pagination'=>$paging,'category_schemas'=>$type==='marketplace','webhook_order_refresh'=>$type==='marketplace','actions'=>$type==='marketplace'?[['operation'=>'accept_file_echo','label'=>'Acceptance file','fields'=>['proof'=>['label'=>'Proof','type'=>'file','mimes'=>['image/png']]],'artifact_mimes'=>['application/zpl']]]:[],'pages'=>$type==='marketplace'?[['id'=>'accept-files','label'=>'Acceptance files','actions'=>['accept_file_echo']]]:[],'reports'=>$type==='shipping'?[['key'=>'accept_billed','label'=>'Acceptance billed','aggregate'=>'sum','format'=>'money'],['key'=>'accept_balance','label'=>'Acceptance balance','aggregate'=>'latest','format'=>'money']]:[]],JSON_THROW_ON_ERROR));
            $zip->addFile(__DIR__.'/fixtures/session-adapter.php','adapter.php');$zip->close();
            $signature=base64_encode(sodium_crypto_sign_detached(file_get_contents($path),sodium_crypto_sign_secretkey($pair)));
            $manager->install($path,$signature);$manager->change($id,'activate');
            if(Mode::packages($config))$db->execute('INSERT INTO plan_modules(plan_id,module_id) VALUES(?,?)',[$plan,$id]);
            $registry->toggle($tenant,$id,true);$registry->addConnection($tenant,$id,$id.' account',$type==='marketplace'?['fixture_secret'=>'ci-only-session11-key']:[]);
            $state['modules'][$id]=(int)$db->one('SELECT id FROM connections WHERE tenant_id=? AND module_id=?',[$tenant,$id])['id'];
            unlink($path);
        }
    }finally{file_put_contents($storage.'/module-public.key',$priorKey,LOCK_EX);}
    $db->execute("INSERT INTO categories(tenant_id,name) VALUES(?,'Acceptance local category')",[$tenant]);$category=$db->id();
    $db->execute("INSERT INTO brands(tenant_id,name) VALUES(?,'Acceptance local brand')",[$tenant]);$brand=$db->id();
    $catalog=new Catalog($db,$config);
    $product=$catalog->create($tenant,['name'=>'Acceptance product','sku'=>'ACCEPT-SKU','cost'=>'10','price'=>'20','category_id'=>$category,'brand_id'=>$brand]);
    $variant=(int)$db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$product])['id'];
    $warehouse=(int)$db->one('SELECT id FROM warehouses WHERE tenant_id=? ORDER BY id LIMIT 1',[$tenant])['id'];
    checkSession($warehouse>0,'Test warehouse missing');
    $warehouses=new WarehouseOperations($db);
    $warehouses->save($tenant,$warehouse,['name'=>'Acceptance warehouse','address'=>'Test return address','city'=>'Izmir','district'=>'Konak','phone'=>'123456']);
    $warehouses->countStock($tenant,$variant,$warehouse,10,(int)$owner['id']);
    $details=['customer_name'=>'Acceptance customer','customer_phone'=>'123456','tax_number'=>'1234567890','billing_address'=>'Test invoice address','shipping_address'=>'Test delivery address','shipping_city'=>'Izmir','shipping_district'=>'Konak','shipping_desi'=>'3'];
    $orders=new Orders($db);
    $line=['variant_id'=>$variant,'warehouse_id'=>$warehouse,'quantity'=>3,'price'=>'20','vat_rate'=>'20'];
    $order=$orders->recordMany($tenant,'connection:'.$state['modules']['accept-market'],'ACCEPT-ORDER',[$line],$details,'paid');
    checkSession($orders->recordMany($tenant,'connection:'.$state['modules']['accept-market'],'ACCEPT-ORDER',[$line],$details,'paid')===$order,'Duplicate order changed ID');
    $fullOrder=$orders->recordMany($tenant,'manual','ACCEPT-FULL-ORDER',[array_replace($line,['quantity'=>1])],$details,'paid');
    $item=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=? AND order_id=?',[$tenant,$order])['id'];
    $state+=compact('category','brand','product','variant','warehouse','order','fullOrder','item');
    checkSession((int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$variant,$warehouse])['quantity']===6,'Paid orders must deduct stock once');
    file_put_contents($statePath,json_encode($state,JSON_THROW_ON_ERROR),LOCK_EX);chmod($statePath,0600);
    echo json_encode($state,JSON_THROW_ON_ERROR);exit;
}

$state=json_decode(file_get_contents($statePath),true,512,JSON_THROW_ON_ERROR);
checkSession($state['tenant']===$tenant,'Fixture tenant mismatch');
$m=$state['modules'];$order=$state['order'];$item=$state['item'];
if($phase==='drain'){
    $worker=new Worker($db,$config);
    $n=0;while($worker->runOne()){if(++$n>1000)throw new RuntimeException('Worker drain limit');}
    // Give the CI adapter a known valid custody interval, without sleeping.
    foreach(['shipments','partial_shipments','return_shipments'] as $table)
        $db->execute("UPDATE $table SET created_at=DATE_SUB(NOW(),INTERVAL 2 MINUTE) WHERE tenant_id=? AND connection_id=? AND status='completed' AND created_at>DATE_SUB(NOW(),INTERVAL 2 MINUTE)",[$tenant,$m['accept-carrier']]);
    echo json_encode(['processed'=>$n],JSON_THROW_ON_ERROR);exit;
}
if($phase==='snapshot'){
    $state['invoice']=$db->one('SELECT id,status,external_id FROM documents WHERE tenant_id=? AND connection_id=? AND order_id=?',[$tenant,$m['accept-invoice'],$order]);
    $state['incoming']=$db->all('SELECT id,document_number FROM incoming_documents WHERE tenant_id=? AND connection_id=? ORDER BY id',[$tenant,$m['accept-invoice']]);
    $state['exchanges']=$db->all('SELECT id,operation,state,provider_reference FROM document_exchanges WHERE tenant_id=? AND connection_id IN (?,?) ORDER BY id',[$tenant,$m['accept-invoice'],$m['accept-market']]);
    $state['partial']=$db->one('SELECT id,status FROM partial_shipments WHERE tenant_id=? AND connection_id=? AND order_id=?',[$tenant,$m['accept-carrier'],$order]);
    $state['full']=$db->one('SELECT id,status FROM shipments WHERE tenant_id=? AND connection_id=? AND order_id=?',[$tenant,$m['accept-carrier'],$state['fullOrder']]);
    $state['request']=$db->one('SELECT id,status,resolution_id FROM return_requests WHERE tenant_id=? AND item_id=? ORDER BY id DESC LIMIT 1',[$tenant,$item]);
    $state['returnShipment']=$db->one('SELECT id,status FROM return_shipments WHERE tenant_id=? AND connection_id=? AND order_id=?',[$tenant,$m['accept-carrier'],$order]);
    $state['refund']=$db->one('SELECT r.id,r.refund_amount,f.invoice_number FROM order_returns r LEFT JOIN return_invoice_refs f ON f.return_id=r.id WHERE r.tenant_id=? AND r.order_id=?',[$tenant,$order]);
    $state['channels']=$db->all('SELECT id,kind,external_id,local_id,payload FROM channel_records WHERE tenant_id=? AND connection_id=? ORDER BY id',[$tenant,$m['accept-market']]);
    $state['inbound']=$db->all('SELECT id,kind,external_id,status,local_id FROM inbound_records WHERE tenant_id=? AND connection_id=? ORDER BY id',[$tenant,$m['accept-market']]);
    $state['labels']=$db->all("SELECT id FROM fulfillment_files WHERE tenant_id=? AND connection_id=? AND record_type='partial_shipment' AND kind='label_zpl'",[$tenant,$m['accept-carrier']]);
    $state['billed']=$db->all("SELECT id,record_kind,record_id FROM shipping_provider_observations WHERE tenant_id=? AND connection_id=? AND charge_kind='billed' ORDER BY id",[$tenant,$m['accept-carrier']]);
    $state['importOrder']=$db->one('SELECT id,status FROM orders WHERE tenant_id=? AND source=? AND external_id=?',[$tenant,'connection:'.$m['accept-market'],'ACCEPT-IMPORT-ORDER']);
    $state['cancelOrder']=$db->one('SELECT id,status FROM orders WHERE tenant_id=? AND source=? AND external_id=?',[$tenant,'connection:'.$m['accept-market'],'ACCEPT-CANCEL-ORDER']);
    $state['importReturn']=$state['importOrder']?$db->one('SELECT id,status FROM return_requests WHERE tenant_id=? AND order_id=?',[$tenant,$state['importOrder']['id']]):null;
    $state['settlement']=$state['importOrder']?$db->one('SELECT id,expected_amount FROM settlement_records WHERE tenant_id=? AND connection_id=? AND order_id=?',[$tenant,$m['accept-market'],$state['importOrder']['id']]):null;
    $state['settlementReceipts']=$state['settlement']?$db->all('SELECT reference,amount FROM settlement_receipts WHERE tenant_id=? AND settlement_id=?',[$tenant,$state['settlement']['id']]):[];
    $state['reserved']=(int)$db->one('SELECT reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$state['variant'],$state['warehouse']])['reserved'];
    $state['stock']=(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$state['variant'],$state['warehouse']])['quantity'];
    $state['badJobs']=$db->all("SELECT operation,status,error FROM jobs WHERE tenant_id=? AND connection_id IN (?,?,?) AND status<>'done'",[$tenant,$m['accept-market'],$m['accept-invoice'],$m['accept-carrier']]);
    echo json_encode($state,JSON_THROW_ON_ERROR);exit;
}
if($phase==='extended-contract'){
    $job=$db->one("SELECT id,status,payload FROM jobs WHERE tenant_id=? AND connection_id=? AND operation='accept_file_echo' ORDER BY id DESC LIMIT 1",[$tenant,$m['accept-market']]);
    checkSession($job&&$job['status']==='done'&&!str_contains($job['payload'],'_core_action_files'),'Successful upload payload not erased');
    $artifact=$db->one('SELECT name,encrypted_content FROM module_action_artifacts WHERE job_id=?',[$job['id']]);
    checkSession($artifact&&$artifact['name']==='test-label'&&!str_contains($artifact['encrypted_content'],'^XA'),'Output must be encrypted');
    $check=$db->one('SELECT state,difference FROM provider_settlement_checks WHERE tenant_id=? AND connection_id=? AND external_id=?',[$tenant,$m['accept-market'],'ACCEPT-SETTLEMENT']);
    checkSession($check&&$check['state']==='review'&&$check['difference']==='-2.00','Settlement difference must remain review');
    echo json_encode(['job'=>(int)$job['id'],'artifact'=>$artifact['name']],JSON_THROW_ON_ERROR);exit;
}
if($phase==='webhook-refresh-check'){
    $receipt=$db->one('SELECT job_id FROM webhook_receipts WHERE tenant_id=? AND connection_id=? AND event_hash=?',[$tenant,$m['accept-market'],hash('sha256','SESSION11-EVENT')]);
    checkSession($receipt!==null,'Receipt missing');
    $key=hash('sha256','webhook-order-refresh|'.$tenant.'|'.$m['accept-market'].'|'.$receipt['job_id']);
    $job=$db->one('SELECT status FROM jobs WHERE tenant_id=? AND dedupe_key=?',[$tenant,$key]);
    checkSession($job&&$job['status']==='done','Verified order refresh missing');
    $count=$db->one("SELECT COUNT(*) n FROM orders WHERE tenant_id=? AND source=? AND external_id='ACCEPT-IMPORT-ORDER'",[$tenant,'connection:'.$m['accept-market']]);
    checkSession((int)$count['n']===1,'Webhook refresh duplicated order');
    echo json_encode(['ok'=>true],JSON_THROW_ON_ERROR);exit;
}
if($phase==='dashboard'){
    $period=\KodPazar\Domain\ReportPeriod::fromQuery(['days'=>30]);
    $sales=(new \KodPazar\Domain\FinancialReports($db))->daily($tenant,$period->start,$period->end);
    $service=new \KodPazar\Domain\Notifications($db);
    echo json_encode(['gross'=>array_sum(array_column($sales,'total')),'unread'=>$service->unreadCount($tenant,$owner)],JSON_THROW_ON_ERROR);exit;
}
if($phase==='verify'){
    $from=date('Y-m-d H:i:s',time()-86400);$to=date('Y-m-d H:i:s',time()+86400);
    $normal=(new CarrierTransitTimes($db))->summary($tenant,$m['accept-carrier'],$from,$to,false);
    $returns=(new CarrierTransitTimes($db))->summary($tenant,$m['accept-carrier'],$from,$to,true);
    checkSession($normal['transit_timed_packages']===2&&$returns['transit_timed_packages']===1,'Normal/return carrier transit not measured separately');
    checkSession((new CarrierDeliveryTimes($db))->summary($tenant,$m['accept-carrier'],$from,$to,false)['carrier_timed_packages']===2,'Carrier delivery timestamp report missing');
    checkSession((int)$db->one('SELECT COUNT(*) n FROM shipping_charge_records WHERE tenant_id=? AND connection_id=?',[$tenant,$m['accept-carrier']])['n']===3,'All three carrier costs must be verified exactly once');
    checkSession((int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=? AND order_id=?',[$tenant,$order])['n']===1,'Document processing duplicated refund');
    checkSession((int)$db->one('SELECT COUNT(*) n FROM document_exchanges WHERE tenant_id=? AND connection_id IN (?,?) AND state="completed"',[$tenant,$m['accept-invoice'],$m['accept-market']])['n']===3,'Document exchange results incomplete');
    checkSession((int)$db->one("SELECT COUNT(*) n FROM jobs WHERE tenant_id=? AND connection_id IN (?,?,?) AND status<>'done'",[$tenant,$m['accept-market'],$m['accept-invoice'],$m['accept-carrier']])['n']===0,'Acceptance jobs did not all complete');
    echo json_encode(['passed'=>true],JSON_THROW_ON_ERROR);exit;
}
if($phase==='partial-fixture'){
    $product=(new Catalog($db,$config))->create($tenant,['name'=>'Partial cancellation fixture','sku'=>'ACCEPT-PARTIAL-SKU','price'=>'20','cost'=>'10','category_id'=>$state['category'],'brand_id'=>$state['brand']]);
    $variant=(int)$db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$product])['id'];
    (new WarehouseOperations($db))->countStock($tenant,$variant,$state['warehouse'],4,(int)$owner['id']);
    echo json_encode(['product'=>$product,'variant'=>$variant],JSON_THROW_ON_ERROR);exit;
}
if($phase==='partial-check'){
    $row=$db->one("SELECT i.id,i.local_id,i.status,s.job_id,s.state FROM inbound_records i JOIN provider_order_snapshots s ON s.tenant_id=i.tenant_id AND s.connection_id=i.connection_id AND s.external_id=i.external_id WHERE i.tenant_id=? AND i.connection_id=? AND i.kind='order' AND i.external_id='ACCEPT-PARTIAL-ORDER'",[$tenant,$m['accept-market']]);
    checkSession($row!==null,'Partial cancellation snapshot missing');
    $variant=(int)$db->one("SELECT id FROM variants WHERE tenant_id=? AND sku='ACCEPT-PARTIAL-SKU'",[$tenant])['id'];
    $stock=(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$variant,$state['warehouse']])['quantity'];
    $returns=(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=? AND order_id=?',[$tenant,$row['local_id']])['n'];
    echo json_encode(['record'=>(int)$row['id'],'job'=>(int)$row['job_id'],'state'=>$row['state'],'stock'=>$stock,'returns'=>$returns],JSON_THROW_ON_ERROR);exit;
}
if($phase==='multi-check'){
    $row=$db->one("SELECT i.id,i.local_id,s.job_id,s.state,o.status,o.total FROM inbound_records i JOIN provider_order_snapshots s ON s.tenant_id=i.tenant_id AND s.connection_id=i.connection_id AND s.external_id=i.external_id JOIN orders o ON o.tenant_id=i.tenant_id AND o.id=i.local_id WHERE i.tenant_id=? AND i.connection_id=? AND i.kind='order' AND i.external_id='ACCEPT-MULTI-ORDER'",[$tenant,$m['accept-market']]);
    checkSession($row!==null,'Multi-line snapshot missing');
    $items=$db->all('SELECT i.id,v.sku,i.quantity,i.unit_price,d.vat_rate FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.order_id=i.order_id AND d.item_id=i.id WHERE i.tenant_id=? AND i.order_id=? ORDER BY i.id',[$tenant,$row['local_id']]);
    $stock=$db->all("SELECT v.sku,i.quantity,i.reserved FROM inventory i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE i.tenant_id=? AND i.warehouse_id=? AND v.sku IN ('ACCEPT-SKU','ACCEPT-PARTIAL-SKU') ORDER BY v.sku",[$tenant,$state['warehouse']]);
    $observations=$db->all("SELECT job_id,payload_hash FROM provider_order_observations WHERE tenant_id=? AND connection_id=? AND external_id='ACCEPT-MULTI-ORDER' ORDER BY job_id",[$tenant,$m['accept-market']]);
    $key=[$tenant,$m['accept-market'],'ACCEPT-MULTI-ORDER',$observations[0]['job_id']];
    foreach(['UPDATE provider_order_observations SET state=state WHERE tenant_id=? AND connection_id=? AND external_id=? AND job_id=?','DELETE FROM provider_order_observations WHERE tenant_id=? AND connection_id=? AND external_id=? AND job_id=?'] as $mutation){
        $blocked=false;
        try{$db->execute($mutation,$key);}catch(PDOException $e){$blocked=$e->getCode()==='45000';}
        checkSession($blocked,'Observation SQL mutation must fail');
    }
    checkSession(count($db->all("SELECT job_id,payload_hash FROM provider_order_observations WHERE tenant_id=? AND connection_id=? AND external_id='ACCEPT-MULTI-ORDER'",[$tenant,$m['accept-market']]))===count($observations),'Observation count unchanged after direct SQL attempts');
    echo json_encode(['record'=>(int)$row['id'],'job'=>(int)$row['job_id'],'state'=>$row['state'],'status'=>$row['status'],'total'=>$row['total'],'items'=>$items,'stock'=>$stock,'observations'=>count($observations)],JSON_THROW_ON_ERROR);exit;
}
if(in_array($phase,['pending-check','expiry-check','expire-revised'],true)){
    $external=$phase==='pending-check'?'ACCEPT-PENDING-ORDER':'ACCEPT-EXPIRY-ORDER';
    $row=$db->one("SELECT i.id,i.local_id,s.job_id,s.state,o.status,o.total FROM inbound_records i JOIN provider_order_snapshots s ON s.tenant_id=i.tenant_id AND s.connection_id=i.connection_id AND s.external_id=i.external_id JOIN orders o ON o.tenant_id=i.tenant_id AND o.id=i.local_id WHERE i.tenant_id=? AND i.connection_id=? AND i.kind='order' AND i.external_id=?",[$tenant,$m['accept-market'],$external]);
    checkSession($row!==null,'Pending revision snapshot missing');
    $orderId=(int)$row['local_id'];
    if($phase==='expire-revised'){
        $db->execute('UPDATE order_reservation_deadlines SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE tenant_id=? AND order_id=?',[$tenant,$orderId]);
        $expiry=new \KodPazar\Domain\ReservationExpiry($db);
        checkSession($expiry->due($tenant,$orderId)&&!$expiry->due($tenant,$orderId),'Expiry must release once');
        try{(new \KodPazar\Domain\Orders($db))->transition($tenant,$orderId,'pay');throw new RuntimeException('Expired order paid');}catch(\KodPazar\Core\HttpError $e){checkSession($e->status===409,'Expired payment rejected');}
        echo json_encode(['ok'=>true],JSON_THROW_ON_ERROR);exit;
    }
    $variant=(int)$db->one("SELECT id FROM variants WHERE tenant_id=? AND sku='ACCEPT-PARTIAL-SKU'",[$tenant])['id'];
    $stock=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$variant,$state['warehouse']]);
    $observations=$db->all('SELECT payload,payload_hash FROM provider_order_observations WHERE tenant_id=? AND connection_id=? AND external_id=? ORDER BY job_id',[$tenant,$m['accept-market'],$external]);
    foreach($observations as $observation)checkSession(hash_equals($observation['payload_hash'],hash('sha256',$observation['payload'])),'Observation hash mismatch');
    $count=(int)$db->one('SELECT COUNT(*) n FROM provider_pending_revisions WHERE tenant_id=? AND connection_id=? AND external_id=?',[$tenant,$m['accept-market'],$external])['n'];
    $units=(int)$db->one('SELECT SUM(quantity) n FROM order_items WHERE tenant_id=? AND order_id=?',[$tenant,$orderId])['n'];
    echo json_encode(['record'=>(int)$row['id'],'job'=>(int)$row['job_id'],'state'=>$row['state'],'status'=>$row['status'],'total'=>$row['total'],'units'=>$units,'stock'=>(int)$stock['quantity'],'reserved'=>(int)$stock['reserved'],'observations'=>count($observations),'revisions'=>$count],JSON_THROW_ON_ERROR);exit;
}
if($phase==='category-payload'){
    $p=(int)$db->one("SELECT id FROM products WHERE tenant_id=? AND sku='ACCEPT-PARTIAL-SKU'",[$tenant])['id'];
    $manifest=json_decode($registry->require($tenant,'accept-market')['manifest'],true,512,JSON_THROW_ON_ERROR);
    $payload=(new \KodPazar\Domain\ProviderProductFields($db,$registry))->payload($tenant,$p,$m['accept-market'],$manifest,['variants'=>$db->all('SELECT id FROM variants WHERE tenant_id=? AND product_id=?',[$tenant,$p])]);
    checkSession($payload['provider_product_fields']['origin']==='de','Category payload incorrect');
    echo json_encode(['ok'=>true],JSON_THROW_ON_ERROR);exit;
}
if($phase==='api-setup'){
    $tokens=new \KodPazar\Core\ApiTokens($db);
    $full=$tokens->issue($tenant,'Session 11 API',\KodPazar\Core\ApiTokens::SCOPES);
    $read=$tokens->issue($tenant,'Session 11 read',['products.read']);
    $readId=(int)$tokens->authenticate('Bearer '.$read,'products.read')['id'];
    $fullItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=? AND order_id=?',[$tenant,$state['fullOrder']])['id'];
    $other=$db->one('SELECT id FROM tenants WHERE id<>? ORDER BY id LIMIT 1',[$tenant]);
    checkSession($other!==null,'Foreign tenant isolation fixture missing');
    $db->execute('INSERT INTO categories(tenant_id,name) VALUES(?,?)',[$other['id'],'Session 11 foreign category']);$foreignCategory=$db->id();
    echo json_encode(compact('full','read','readId','fullItem','foreignCategory'),JSON_THROW_ON_ERROR);exit;
}
if($phase==='api-quota'){
    $token=$db->one("SELECT id FROM api_tokens WHERE tenant_id=? AND name='Session 11 read' AND revoked_at IS NULL",[$tenant]);
    checkSession($token!==null,'Rate token missing');
    $denied=(int)$db->one('SELECT COUNT(*) n FROM api_request_log WHERE token_id=? AND status_code=403',[$token['id']])['n'];
    checkSession($denied>=2,'Scope denials must be logged against the authenticated token');
    $db->execute('INSERT INTO api_rate_buckets(token_id,minute_bucket,requests) VALUES(?,?,120) ON DUPLICATE KEY UPDATE minute_bucket=VALUES(minute_bucket),requests=VALUES(requests)',[$token['id'],intdiv(time(),60)]);
    echo json_encode(['seeded'=>true]);exit;
}
if($phase==='api-revoke'){
    $token=$db->one("SELECT id FROM api_tokens WHERE tenant_id=? AND name='Session 11 read' AND revoked_at IS NULL",[$tenant]);
    if($token)(new \KodPazar\Core\ApiTokens($db))->revoke($tenant,(int)$token['id']);
    echo json_encode(['revoked'=>true]);exit;
}
if($phase==='privacy-setup'){
    $actor=(int)$owner['id'];$book=new \KodPazar\Domain\CustomerBook($db);
    $details=['customer_name'=>'Privacy fixture','customer_email'=>'privacy-fixture@example.invalid','customer_phone'=>'123456','billing_address'=>'Private billing','shipping_address'=>'Private shipping','shipping_city'=>'Izmir','shipping_country'=>'TR','label'=>'Fixture address'];
    $customer=$book->save($tenant,0,$details,$actor);$address=$book->address($tenant,$customer,0,$details,$actor);
    $orders=new Orders($db);$line=[['variant_id'=>$state['variant'],'warehouse_id'=>$state['warehouse'],'quantity'=>1,'price'=>'20','vat_rate'=>'20']];
    $linked=$orders->recordMany($tenant,'manual','SESSION12-LINKED',$line,['customer_address_id'=>$address],'pending',$actor);
    $paid=$orders->recordMany($tenant,'manual','SESSION12-PAID',$line,['customer_address_id'=>$address],'paid',$actor);
    $unlinked=$orders->recordMany($tenant,'manual','SESSION12-UNLINKED',$line,$details,'pending',$actor);
    $orders->transition($tenant,$unlinked,'cancel',$actor);
    $other=$db->one('SELECT id FROM tenants WHERE id<>? AND active=1 ORDER BY id LIMIT 1',[$tenant]);
    checkSession($other!==null,'Foreign tenant required');
    $foreign=$book->save((int)$other['id'],0,['customer_name'=>'Foreign privacy fixture']);
    $credentials=new \KodPazar\Core\AccountCredentials($db);
    $staff=$credentials->createStaff($tenant,'session12-staff@example.invalid','FixturePassword123!',false);
    $viewer=$credentials->createStaff($tenant,'session12-viewer@example.invalid','FixturePassword123!',true);
    $roles=new \KodPazar\Core\Roles($db);
    $roles->assign($tenant,$viewer,$roles->save($tenant,0,'Session 15 read-only catalog',['catalog.read','cost.read','dashboard.read'],$actor),$actor);
    (new \KodPazar\Core\UserProfile($db))->save($staff,'Private staff name','555000');
    (new \KodPazar\Core\SessionStore($db))->issue($staff,hash('sha256',$credentials->hash($staff)),'Fixture device');
    $state['privacy']=compact('customer','address','linked','paid','unlinked','foreign','staff','viewer');
    file_put_contents($statePath,json_encode($state,JSON_THROW_ON_ERROR),LOCK_EX);
    echo json_encode($state['privacy'],JSON_THROW_ON_ERROR);exit;
}
if($phase==='privacy-cancel'){
    (new Orders($db))->transition($tenant,$state['privacy']['linked'],'cancel',(int)$owner['id']);
    echo json_encode(['ok'=>true]);exit;
}
if($phase==='privacy-verify'){
    $p=$state['privacy'];
    checkSession($db->one('SELECT customer_email,active FROM customers WHERE id=?',[$p['customer']])===['customer_email'=>'','active'=>0]||$db->one('SELECT customer_email FROM customers WHERE id=?',[$p['customer']])['customer_email']==='','Customer data remains');
    foreach(['linked','unlinked'] as $kind)checkSession($db->one('SELECT customer_email FROM order_details WHERE order_id=?',[$p[$kind]])['customer_email']==='','Order data remains');
    checkSession($db->one('SELECT customer_email FROM order_details WHERE order_id=?',[$p['paid']])['customer_email']==='privacy-fixture@example.invalid','Paid order snapshot changed');
    checkSession($db->one('SELECT status FROM orders WHERE id=?',[$p['paid']])['status']==='paid','Financial state changed');
    checkSession($db->one('SELECT customer_name FROM customers WHERE id=?',[$p['foreign']])['customer_name']==='Foreign privacy fixture','Foreign record changed');
    checkSession($db->one('SELECT user_id FROM staff_privacy_erasure WHERE user_id=?',[$p['staff']])!==null,'Staff erasure absent');
    checkSession($db->one('SELECT user_id FROM personnel_sessions WHERE user_id=?',[$p['staff']])===null,'Staff session retained');
    checkSession($db->one('SELECT user_id FROM user_profiles WHERE user_id=?',[$p['staff']])===null,'Staff profile retained');
    try{(new \KodPazar\Core\UserProfile($db))->save($p['staff'],'Restored identity','555');throw new RuntimeException('Erased profile recreated');}catch(\KodPazar\Core\HttpError $e){checkSession($e->status===409,'Unexpected erased profile status');}
    try{(new \KodPazar\Domain\CustomerPrivacy($db))->export($tenant,$p['viewer'],$p['customer']);throw new RuntimeException('Staff export allowed');}catch(\KodPazar\Core\HttpError $e){checkSession($e->status===403,'Unexpected staff export status');}
    echo json_encode(['ok'=>true]);exit;
}
if($phase==='catalog-lock-fixture-on'||$phase==='catalog-lock-fixture-off'){
    // Disposable CI database only; never expose a production unlock route.
    if($phase==='catalog-lock-fixture-on'){
        if(!$db->one("SELECT id FROM global_catalog_releases WHERE status='approved' LIMIT 1")){
            $a='gid://shopify/TaxonomyAttribute/fixture-browser';$v='gid://shopify/TaxonomyValue/fixture-browser';
            $c=['version'=>'2026-08','verticals'=>[['categories'=>[['id'=>'gid://shopify/TaxonomyCategory/fixture-browser','name'=>'Tarayıcı katalog kategorisi','parent_id'=>null,'attributes'=>[['id'=>$a]]]]]]];
            $attributes=['version'=>'2026-08','attributes'=>[['id'=>$a,'name'=>'Tarayıcı niteliği','values'=>[['id'=>$v,'name'=>'Tarayıcı değeri']]]]];
            (new \KodPazar\Domain\GlobalCatalogImport($db))->install($c,$attributes,hash('sha256','browser-fixture-only'));
        }
        $category=(int)$db->one('SELECT id FROM global_catalog_categories WHERE active=1 AND selectable=1 ORDER BY id LIMIT 1')['id'];
        $brand=(new \KodPazar\Domain\GlobalCatalogBrands($db))->create('Tarayıcı merkezi marka');
        $product=(int)$state['product'];
        (new \KodPazar\Domain\GlobalProductCatalog($db))->assign($tenant,$product,$category);
        (new \KodPazar\Domain\GlobalCatalogBrands($db))->assign($tenant,$product,$brand);
        $db->execute('UPDATE global_catalog_policy SET legacy_locked=1 WHERE id=1');
        echo json_encode(['category'=>$category,'brand'=>$brand,'sku'=>$db->one('SELECT sku FROM products WHERE tenant_id=? AND id=?',[$tenant,$product])['sku']],JSON_THROW_ON_ERROR);exit;
    }
    $db->execute('UPDATE global_catalog_policy SET legacy_locked=0 WHERE id=1');
    $db->execute('DELETE FROM global_catalog_product_brands WHERE tenant_id=? AND product_id=?',[$tenant,$state['product']]);
    $db->execute('DELETE FROM global_catalog_product_categories WHERE tenant_id=? AND product_id=?',[$tenant,$state['product']]);
    echo json_encode(['ok'=>true]);exit;
}
if($phase==='catalog-rule-fixture-inactive'){
    // Isolated browser fixture: only deactivate the specific unused local test rule.
    checkSession($mode==='personal','Unexpected rule fixture mode');
    $rows=$db->all("SELECT r.category_id,r.attribute_id FROM global_catalog_category_attributes r JOIN global_catalog_categories c ON c.id=r.category_id JOIN global_catalog_attributes a ON a.id=r.attribute_id WHERE c.source='kodpazar' AND c.name='Local browser category' AND a.source='kodpazar' AND a.name='Local browser attribute' AND r.active=1 AND r.required=1 AND r.variation=1");
    checkSession(count($rows)===1,'Active local rule fixture missing');
    $row=$rows[0];
    checkSession(!$db->one('SELECT product_id FROM global_catalog_product_categories WHERE category_id=? LIMIT 1',[$row['category_id']]),'Rule fixture category in use');
    $db->execute('UPDATE global_catalog_category_attributes SET active=0 WHERE category_id=? AND attribute_id=?',[$row['category_id'],$row['attribute_id']]);
    echo json_encode(['ok'=>true]);exit;
}
if($phase==='maintenance-on'||$phase==='maintenance-off'){
    \KodPazar\Core\Maintenance::set($phase==='maintenance-on');
    echo json_encode(['ok'=>true]);exit;
}
if($phase==='worker-race'){
    require __DIR__.'/fixtures/ConcurrentProcesses.php';
    $connection=$m['accept-market'];
    // Deliberately inconsistent CI-only module registration models a lost dependency.
    // No adapter exists for this module and none of these jobs may be dispatched.
    $blocked='session13-blocked';
    $module=$db->one('SELECT manifest FROM modules WHERE id=?',['accept-market']);
    $manifest=json_decode($module['manifest'],true,32,JSON_THROW_ON_ERROR);
    $manifest['id']=$blocked;$manifest['dependencies']=['session13-missing'=>['min'=>'1.0.0']];
    $db->execute("INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,'marketplace','1.0.0',?,1,1)",[$blocked,$blocked,json_encode($manifest,JSON_THROW_ON_ERROR)]);
    $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenant,$blocked]);
    if(Mode::packages($config)){
        $plan=(int)$db->one('SELECT plan_id FROM subscriptions WHERE tenant_id=?',[$tenant])['plan_id'];
        $db->execute('INSERT INTO plan_modules(plan_id,module_id) VALUES(?,?)',[$plan,$blocked]);
    }
    $db->execute('INSERT INTO connections(tenant_id,module_id,name,credentials) VALUES(?,?,?,?)',[$tenant,$blocked,$blocked,\KodPazar\Core\Security::encrypt('{}',$config['key'])]);
    $blockedConnection=$db->id();
    for($i=0;$i<101;$i++)$db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$blockedConnection,'webhook_event','{}',hash('sha256','session13-blocked-'.$i)]);
    $db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,'webhook_event',json_encode(['event_id'=>'SESSION13-RACE','payload'=>['number'=>1]],JSON_THROW_ON_ERROR),hash('sha256','session13-worker-'.$tenant)]);
    $job=$db->id();
    (new \KodPazar\Core\DatabaseLease($db))->run('worker',function()use($config){
        $another=new Database($config);
        checkSession(!(new Worker($another,$config))->runOne(),'Second worker bypassed database lease');
        return true;
    },false);
    $results=ConcurrentProcesses::run(array_fill(0,4,['action'=>'worker']));
    $row=$db->one('SELECT status,attempts FROM jobs WHERE id=?',[$job]);
    checkSession($row['status']==='done'&&(int)$row['attempts']===1,'Concurrent worker did not complete exactly once');
    checkSession(count(array_filter($results,fn($r)=>$r['ok']&&$r['result']===true))>=1,'No worker processed isolated job');
    checkSession((int)$db->one("SELECT COUNT(*) n FROM jobs WHERE tenant_id=? AND connection_id=? AND status='queued' AND attempts=0",[$tenant,$blockedConnection])['n']===101,'Blocked dependencies were dispatched');
    $db->execute('DELETE FROM jobs WHERE tenant_id=? AND connection_id=?',[$tenant,$blockedConnection]);
    $db->execute('DELETE FROM connections WHERE tenant_id=? AND id=?',[$tenant,$blockedConnection]);
    $db->execute('DELETE FROM tenant_modules WHERE tenant_id=? AND module_id=?',[$tenant,$blocked]);
    if(Mode::packages($config))$db->execute('DELETE FROM plan_modules WHERE module_id=?',[$blocked]);
    $db->execute('DELETE FROM modules WHERE id=?',[$blocked]);
    echo json_encode(['ok'=>true],JSON_THROW_ON_ERROR);exit;
}
if($phase==='load-setup'){
    $tokens=new \KodPazar\Core\ApiTokens($db);
    $token=$tokens->issue($tenant,'Session 13 HTTP load',['products.read','attributes.read'],(int)$owner['id']);
    $id=(int)$tokens->authenticate('Bearer '.$token)['id'];
    $audit=$db->one("SELECT a.user_id,c.changes FROM audit_changes c JOIN audit_log a ON a.id=c.audit_id WHERE a.tenant_id=? AND c.entity='api_token' AND c.entity_id=? ORDER BY a.id DESC LIMIT 1",[$tenant,$id]);
    checkSession((int)$audit['user_id']===(int)$owner['id']&&!str_contains($audit['changes'],$token)&&!str_contains($audit['changes'],'Session 13 HTTP load'),'Token audit actor or secrecy failed');
    echo json_encode(['token'=>$token,'tenant'=>$tenant],JSON_THROW_ON_ERROR);exit;
}
if($phase==='remove'){
    foreach(array_keys($m) as $id){$registry->toggle($tenant,$id,false);$manager->change($id,'deactivate');$manager->change($id,'uninstall');}
    echo json_encode(['removed'=>true],JSON_THROW_ON_ERROR);exit;
}
throw new RuntimeException('Unknown acceptance phase.');
