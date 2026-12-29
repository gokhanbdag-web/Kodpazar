<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Installer,Database};use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing};use KodPazar\Modules\{Registry,PackageManager,Worker};
if(!extension_loaded('pdo_mysql')||!extension_loaded('zip')){fwrite(STDERR,"MySQL/ZIP extensions unavailable; integration suite not run.\n");exit(2);}

function auditPair(array $change,?string $before,?string $after): bool
{
    return count($change)===2&&array_key_exists('before',$change)&&array_key_exists('after',$change)&&$change['before']===$before&&$change['after']===$after;
}
// Keep CLI progress out of the response stream used by the real download handlers.
function check(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);fwrite(STDOUT,"PASS $m\n");}
$mode=$argv[1]??'personal';$storage=getenv('KODPAZAR_STORAGE')?:sys_get_temp_dir().'/kodpazar-test-'.bin2hex(random_bytes(8));putenv('KODPAZAR_STORAGE='.$storage);
$base=['mode'=>$mode,'host'=>getenv('MYSQL_HOST')?:'127.0.0.1','port'=>getenv('MYSQL_PORT')?:3306,'database'=>getenv('MYSQL_DATABASE')?:'kodpazar_test','username'=>getenv('MYSQL_USER')?:'root','db_password'=>getenv('MYSQL_PASSWORD')?:'root','email'=>'owner@example.invalid','admin_password'=>'TestPassword123!','company'=>'Test company'];
(new Installer())->install($base);$config=Config::read();$db=new Database($config);$tables=array_map(fn($r)=>array_values($r)[0],$db->all('SHOW TABLES'));check(in_array('plans',$tables,true)===($mode==='saas'),'mode-specific tables');

$installedMigrations=new \KodPazar\Core\Migrations($db,$mode);
check($installedMigrations->pending()===[]&&$installedMigrations->apply()===[],'PHP-backed migrations close installation cleanly and are restartable');
require __DIR__.'/schema-update-fixture.php';schemaUpdateFixture($db,$config);
check($db->one("SELECT COUNT(*) n FROM schema_versions WHERE version IN ('3.69.0-core','3.72.0-core','3.73.0-core')")['n']==3,'all provider migration versions recorded');
foreach(['global_catalog_releases','global_catalog_categories','global_catalog_attributes','global_catalog_values','global_catalog_category_attributes','global_catalog_provider_categories','global_catalog_provider_attributes','global_catalog_provider_values'] as $globalTable)check(in_array($globalTable,$tables,true),'shared catalog migration: '.$globalTable);
check((int)$db->one("SELECT COUNT(*) n FROM schema_versions WHERE version='3.76.0-core'")['n']===1,'global catalog migration recorded');
check((int)$db->one('SELECT COUNT(*) n FROM global_catalog_categories')['n']===0,'global catalog does not invent provider or taxonomy records');

$taxRoot='gid://shopify/TaxonomyCategory/test-root';$taxLeaf='gid://shopify/TaxonomyCategory/test-leaf';$taxAttr='gid://shopify/TaxonomyAttribute/999999';$taxValue='gid://shopify/TaxonomyValue/999999';
$taxLeafRow=['id'=>$taxLeaf,'name'=>'Tişört','parent_id'=>$taxRoot,'attributes'=>[['id'=>$taxAttr]]];
$taxRootRow=['id'=>$taxRoot,'name'=>'Giyim','parent_id'=>null,'attributes'=>[]];
$taxCategories=['version'=>'2026-08','verticals'=>[['categories'=>[$taxLeafRow,$taxRootRow]]]];
$taxAttributeRow=['id'=>$taxAttr,'name'=>'Renk','values'=>[['id'=>$taxValue,'name'=>'Siyah']]];
$taxAttributes=['version'=>'2026-08','attributes'=>[$taxAttributeRow]];
$taxImport=new \KodPazar\Domain\GlobalCatalogImport($db);
$taxDigest=hash('sha256','fixture-only');
$taxResult=$taxImport->install($taxCategories,$taxAttributes,$taxDigest);
check($taxResult['categories']===2&&$taxResult['attributes']===1&&$taxResult['values']===1,'central taxonomy imports parent/child and values');
check((int)$db->one('SELECT selectable FROM global_catalog_categories WHERE source_key=?',[$taxRoot])['selectable']===0&&(int)$db->one('SELECT selectable FROM global_catalog_categories WHERE source_key=?',[$taxLeaf])['selectable']===1,'only taxonomy leaves selectable');
check($taxImport->install($taxCategories,$taxAttributes,$taxDigest)['already_installed'],'central taxonomy import idempotent');
try{$taxImport->install($taxCategories,$taxAttributes,hash('sha256','changed'));$denied=false;}catch(\RuntimeException $e){$denied=true;}check($denied,'same release with different digest rejected');
$taxBad=$taxCategories;$taxBad['verticals'][0]['categories'][1]['parent_id']=$taxLeaf;
try{\KodPazar\Domain\GlobalCatalogImport::normalize($taxBad,$taxAttributes);$denied=false;}catch(\InvalidArgumentException $e){$denied=true;}check($denied,'taxonomy cycle rejected');
check((int)$db->one('SELECT COUNT(*) n FROM global_catalog_provider_categories')['n']===0,'taxonomy never manufactures provider mapping IDs');
$foreignCategories=$taxCategories;$foreignAttributes=$taxAttributes;
$foreignCategories['version']=$foreignAttributes['version']='2026-09';
try{$taxImport->install($foreignCategories,$foreignAttributes,hash('sha256','foreign-release'));$denied=false;}catch(\InvalidArgumentException $e){$denied=true;}
check($denied&&(int)$db->one('SELECT COUNT(*) n FROM global_catalog_releases')['n']===1&&(int)$db->one('SELECT COUNT(*) n FROM global_catalog_categories')['n']===2,'initial taxonomy rejects another source version without mutation');
check(!in_array('global_catalog_label_history',$tables,true),'fresh installation has no external taxonomy upgrade history table');
$cleanCutover=new \KodPazar\Domain\GlobalCatalogCutover($db);
try{$cleanCutover->activate();$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied&&!(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'catalog activation requires maintenance');
\KodPazar\Core\Maintenance::set(true);
$catalogLock=\KodPazar\Core\Maintenance::exclusive();
$db->pdo->beginTransaction();
try{
    $activation=$cleanCutover->activate();
    check($activation['activated']&&$activation['products_checked']===0&&(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'clean disposable catalog activates under exclusive maintenance');
    check($cleanCutover->activate()['already_locked'],'catalog activation replay is idempotent');
}finally{
    $db->pdo->rollBack();
    fclose($catalogLock);
    \KodPazar\Core\Maintenance::set(false);
}
check(!(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked(),'disposable activation fixture rolls back policy');

$db->pdo->beginTransaction();
try{
    $defs=new \KodPazar\Domain\GlobalCatalogDefinitions($db);
    $root=$defs->category('Yerel test üst');$leaf=$defs->category('Yerel test alt',$root);
    $attr=$defs->attribute('Yerel test nitelik','enum');$value=$defs->value($attr,'Yerel test değer');
    $defs->attach($leaf,$attr);$defs->attach($leaf,$attr);
    check((int)$db->one('SELECT selectable FROM global_catalog_categories WHERE id=?',[$root])['selectable']===0&&$db->one('SELECT source FROM global_catalog_categories WHERE id=?',[$leaf])['source']==='kodpazar','local central categories preserve own identity and leaf hierarchy');
    check((int)$db->one('SELECT COUNT(*) n FROM global_catalog_category_attributes WHERE category_id=? AND attribute_id=?',[$leaf,$attr])['n']===1&&(int)$db->one('SELECT attribute_id FROM global_catalog_values WHERE id=?',[$value])['attribute_id']===$attr,'local attribute and value creation plus idempotent category attachment');
    try{$defs->category('Yerel test alt',$root);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'duplicate local category rejected');
    try{$defs->attribute('Yerel test nitelik','enum');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'duplicate local attribute rejected');
    try{$defs->value($attr,'Yerel test değer');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'duplicate local value rejected');
    try{$defs->attach($root,$attr);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}check($denied,'local attribute attachment rejects non-leaf category');
    $db->execute('UPDATE global_catalog_category_attributes SET active=0 WHERE category_id=? AND attribute_id=?',[$leaf,$attr]);
    try{$defs->attach($leaf,$attr);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
    check($denied&&(int)$db->one('SELECT active FROM global_catalog_category_attributes WHERE category_id=? AND attribute_id=?',[$leaf,$attr])['active']===0,'inactive local category attachment denied without reactivation');
    $rules=new \KodPazar\Domain\GlobalCatalogRules($db);
    try{$rules->save($leaf,$attr,true,true);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
    $inactiveRule=$db->one('SELECT active,required,variation FROM global_catalog_category_attributes WHERE category_id=? AND attribute_id=?',[$leaf,$attr]);
    check($denied&&(int)$inactiveRule['active']===0&&(int)$inactiveRule['required']===0&&(int)$inactiveRule['variation']===0,'inactive local category rule cannot be edited');
    $db->execute('UPDATE global_catalog_category_attributes SET active=1 WHERE category_id=? AND attribute_id=?',[$leaf,$attr]);
    $rules->save($leaf,$attr,true,true);
    $db->execute('UPDATE global_catalog_categories SET active=0 WHERE id=?',[$leaf]);
    try{$rules->save($leaf,$attr,false,false);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
    check($denied,'inactive category rule edit rejected');
    $db->execute('UPDATE global_catalog_categories SET active=1 WHERE id=?',[$leaf]);
    $db->execute('UPDATE global_catalog_attributes SET active=0 WHERE id=?',[$attr]);
    try{$rules->save($leaf,$attr,false,false);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
    check($denied,'inactive attribute rule edit rejected');
    $db->execute('UPDATE global_catalog_attributes SET active=1 WHERE id=?',[$attr]);
    $defs->category('Yerel test torun',$leaf);
    try{$rules->save($leaf,$attr,false,false);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
    $historical=$db->one('SELECT required,variation FROM global_catalog_category_attributes WHERE category_id=? AND attribute_id=?',[$leaf,$attr]);
    check($denied&&(int)$historical['required']===1&&(int)$historical['variation']===1,'non-leaf historical rule rejects writes without losing flags');
    $textAttr=$defs->attribute('Yerel test metin','text');
    try{$defs->value($textAttr,'Invalid');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}check($denied,'text attribute rejects enum value');
}finally{$db->pdo->rollBack();}

(new \KodPazar\Core\ProviderObservationGuards($db))->verifyBackup();
check((int)$db->one('SELECT 1 n')['n']===1,'connection usable after provider trigger and index migrations');
if($mode==='saas'){$db->execute("INSERT INTO tenants(name) VALUES('Company A'),('Company B')");$db->execute("INSERT INTO plans(name,monthly_price,product_limit,connection_limit) VALUES('Test',100,5,2)");$db->execute("INSERT INTO subscriptions(tenant_id,plan_id,status) VALUES(1,1,'active'),(2,1,'active')");}else{$db->execute("INSERT INTO tenants(name) VALUES('Isolation test only')");}
check(in_array('subscription_payments',$tables,true)===($mode==='saas'),'billing tables are SaaS only');
check(in_array('support_tickets',$tables,true)===($mode==='saas'),'support tables are SaaS only');
foreach(['plan_yearly_prices','payment_terms','support_priorities','saas_announcements'] as $table)check(in_array($table,$tables,true)===($mode==='saas'),'SaaS isolation: '.$table);
check(in_array('registration_requests',$tables,true)===($mode==='saas'),'registration tables are SaaS only');
if($mode==='saas'){
    $registration=new \KodPazar\Domain\Registration($db);
    check(!$registration->enabled(),'paid SaaS never permits free registration');
    try{$registration->configure(true,1,14);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
    check($denied,'paid registration configuration forbidden');
    $db->execute("INSERT INTO plans(name,monthly_price) VALUES('Purchase fixture',100)");
    $purchasePlan=$db->id();
    $purchase=new \KodPazar\Domain\PurchaseIntents($db);
    $intent=$purchase->create('New tenant','signup@example.invalid',$purchasePlan,1,'127.0.0.1');
    check(!$db->one("SELECT id FROM account_identities WHERE email='signup@example.invalid'")&&(int)$db->one('SELECT COUNT(*) n FROM tenants')['n']===2,'purchase intent creates no account or firm');
    try{$purchase->activate($intent,str_repeat('a',64),'SignupPassword123!','127.0.0.1');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
    check($denied,'activation before payment forbidden');
    $purchaseKey=bin2hex(random_bytes(32));$activation=null;
    $purchaseGateway=new \KodPazar\Domain\BillingWebhook($db,$purchaseKey,function($value)use(&$activation){$activation=$value;});
    $paymentEvent=['intent_id'=>$intent,'event_id'=>'purchase-fixture','plan_id'=>$purchasePlan,'months'=>1,'reference'=>'purchase-fixture','currency'=>'TRY','status'=>'paid','amount'=>'100.00'];
    $signed=function(array $data)use($purchaseGateway,$purchaseKey){$stamp=(string)time();$body=json_encode($data,JSON_THROW_ON_ERROR);$purchaseGateway->receive($stamp,hash_hmac('sha256',$stamp.'.'.$body,hex2bin($purchaseKey)),$body);};
    try{$signed(array_replace($paymentEvent,['amount'=>'0.01']));$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
    check($denied&&$activation===null,'wrong purchase amount rejected');
    $db->execute('UPDATE plans SET monthly_price=120 WHERE id=?',[$purchasePlan]);
    $signed($paymentEvent);
    check($activation!==null&&!$db->one("SELECT id FROM account_identities WHERE email='signup@example.invalid'"),'verified payment alone does not create identity');
    $first=$activation;$signed($paymentEvent);check($first===$activation,'payment replay does not rotate activation');
    $signupTenant=$purchase->activate($intent,$activation['code'],'SignupPassword123!','127.0.0.1');
    $signup=$db->one("SELECT i.tenant_id,u.password_hash FROM account_identities i JOIN users u ON u.user_id=i.id WHERE i.email='signup@example.invalid'");
    check(password_verify('SignupPassword123!',$signup['password_hash'])&&(int)$signup['tenant_id']===$signupTenant,'paid activation creates owner atomically');
    check($db->one('SELECT status FROM subscriptions WHERE tenant_id=?',[$signupTenant])['status']==='active','paid activation creates active subscription, no trial');
    try{$purchase->activate($intent,$activation['code'],'SignupPassword123!','127.0.0.1');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
    check($denied,'activation single use');
    $billing=new \KodPazar\Domain\SubscriptionBilling($db);
    $payment=$billing->request(1,1);
    try{$billing->request(1,1);$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'only one pending subscription payment');
    $billing->cancel(2,$payment);
    check($billing->rows(1)[0]['status']==='pending'&&$billing->rows(2)===[],'payment tenant isolation');
    $billing->confirm($payment,'fixture-receipt');
    $end=$db->one('SELECT ends_at FROM subscriptions WHERE tenant_id=1')['ends_at'];
    $billing->confirm($payment,'fixture-receipt');
    check($end===$db->one('SELECT ends_at FROM subscriptions WHERE tenant_id=1')['ends_at'],'payment confirmation renews only once');
    $support=new \KodPazar\Domain\SupportTickets($db);
    $ticket=$support->open(1,'Test','Initial message');
    try{$support->reply(2,$ticket,'Forbidden');$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'support thread tenant isolation');
    $support->reply(null,$ticket,'Platform response');
    $support->prioritize($ticket,3);check((int)$support->detail(1,$ticket)['ticket']['priority']===3,'support priority persisted');
    $ann=new \KodPazar\Domain\Announcements($db);$aid=$ann->publish('Test','Announcement');check(count($ann->rows(false))===1,'announcement published');$ann->toggle($aid);check($ann->rows(false)===[]&&count($ann->rows(true))===1,'inactive announcement hidden');
    check(count($support->detail(1,$ticket)['messages'])===2,'support reply persisted');
    $support->close(1,$ticket);
    try{$support->reply(1,$ticket,'Closed');$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'closed ticket rejects replies');
}
$cat=new Catalog($db,$config);$product=$cat->create(1,['name'=>'Fixture item','sku'=>'X1','cost'=>'10','price'=>'20']);
$globalProduct=new \KodPazar\Domain\GlobalProductCatalog($db);
$globalLeaf=(int)$db->one('SELECT id FROM global_catalog_categories WHERE source_key=?',[$taxLeaf])['id'];
$globalRoot=(int)$db->one('SELECT id FROM global_catalog_categories WHERE source_key=?',[$taxRoot])['id'];
$globalAttr=(int)$db->one('SELECT id FROM global_catalog_attributes WHERE source_key=?',[$taxAttr])['id'];
$globalValue=(int)$db->one('SELECT id FROM global_catalog_values WHERE source_key=?',[$taxValue])['id'];
try{$globalProduct->assign(1,$product,$globalRoot);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}check($denied,'central parent cannot classify product');
try{$globalProduct->assign(2,$product,$globalLeaf);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}check($denied,'central classification tenant isolation');
$globalProduct->assign(1,$product,$globalLeaf);
$globalProduct->saveValue(1,$product,$globalAttr,(string)$globalValue);
// C15-B/B01: exercise a real database page boundary with an unresolved final row.
// Fixture rows deliberately bypass subscription quotas, not the catalog reconciliation checks.
$db->pdo->beginTransaction();
try{
    $cutoverProbe=new \KodPazar\Domain\GlobalCatalogCutover($db);
    $before=$cutoverProbe->readiness();
    $policyBefore=(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked();
    $pageIds=[];
    for($i=1;$i<=101;$i++){
        $sku='C15-B01-PAGE-'.$i;
        $db->execute('INSERT INTO products(tenant_id,sku,name,description,cost,price) VALUES(?,?,?,?,?,?)',[1,$sku,'C15 B01 page fixture','','1.00','2.00']);
        $id=$db->id();$pageIds[]=$id;
        $db->execute('INSERT INTO variants(tenant_id,product_id,sku,attributes,price) VALUES(?,?,?,?,?)',[1,$id,$sku,'{}','2.00']);
        if($i<=100){
            $globalProduct->assign(1,$id,$globalLeaf);
            $globalProduct->saveValue(1,$id,$globalAttr,(string)$globalValue);
        }
    }
    $probe=new \KodPazar\Domain\GlobalCatalogLegacyValues($db);
    $first=$probe->batch(1,$product,false);
    $second=$probe->batch(1,(int)$first['next_after'],false);
    check(array_column($first['products'],'product_id')===array_slice($pageIds,0,100)&&$first['next_after']===$pageIds[99],'C15 B01 first legacy page exact IDs and cursor');
    check(array_column($second['products'],'product_id')===[$pageIds[100]]&&$second['next_after']===null,'C15 B01 final legacy page exact ID without duplication');
    check(count(array_filter($first['products'],static fn($row)=>$row['ready']))===100&&!$second['products'][0]['ready'],'C15 B01 unresolved last product is not treated as ready');
    $after=$cutoverProbe->readiness();
    check($after['products_checked']===$before['products_checked']+101&&$after['products_blocked']===$before['products_blocked']+1&&!$after['ready'],'C15 B01 cutover scans all pages and counts late blocker');
    check(!$db->one('SELECT product_id FROM global_catalog_product_categories WHERE tenant_id=? AND product_id=?',[1,$pageIds[100]])&&(new \KodPazar\Domain\GlobalCatalogPolicy($db))->locked()===$policyBefore,'C15 B01 readiness preview does not classify or activate');
}finally{$db->pdo->rollBack();}
check(!$db->one("SELECT id FROM products WHERE tenant_id=1 AND sku='C15-B01-PAGE-101'"),'C15 B01 isolated pagination fixture rolls back');
$centralRead=$globalProduct->read(1,$product,'Tişört');
check($centralRead['current']['path']==='Giyim / Tişört'&&(int)$centralRead['attributes'][0]['value_id']===$globalValue&&count($centralRead['choices'])===1,'central leaf and value selected with hierarchy');
$matcher=new \KodPazar\Domain\GlobalCatalogMatcher($db);
$matchResult=$matcher->provider('fixture-module',[['external_id'=>'remote-test','path'=>['Giyim','Tişört']],['external_id'=>'wrong-test','path'=>['Farklı','Tişört']]],'fixture',false);
check($matchResult['matched']===1&&$matchResult['unmatched']===1&&$matchResult['candidates'][0]['category_id']===$globalLeaf,'exact full path mapping candidates without invented IDs');
check(!$db->one('SELECT id FROM global_catalog_provider_categories LIMIT 1'),'mapping preview does not publish or write');

check(count($globalProduct->search($taxLeaf))===1&&$globalProduct->search('şğüçöı')===[],'Unicode search and ASCII source identifier coexist');
try{$cat->create(1,['name'=>'Invalid central fixture','sku'=>'INVALID-CENTRAL','cost'=>'1','price'=>'2','global_category_id'=>$globalRoot]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
check($denied&&!$db->one("SELECT id FROM products WHERE tenant_id=1 AND sku='INVALID-CENTRAL'"),'invalid central category rolls back entire create');

check($db->one('SELECT category_id FROM products WHERE tenant_id=1 AND id=?',[$product])['category_id']===null,'central assignment preserves legacy category');
try{$globalProduct->saveValue(1,$product,$globalAttr,'999999999');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}check($denied,'unlisted central enum rejected');
$legacyValues=new \KodPazar\Domain\GlobalCatalogLegacyValues($db);
$db->pdo->beginTransaction();
try{
    $browse=new \KodPazar\Domain\GlobalCatalogBrowse($db);
    check($browse->page('categories','Tişört')['rows'][0]['id']===$globalLeaf|| (int)$browse->page('categories','Tişört')['rows'][0]['id']===$globalLeaf,'shared category browse resolves central leaf');
    check((int)$browse->page('attributes','',0,$globalAttr)['rows'][0]['id']===$globalValue,'shared attribute browse lists defined central values');
    $db->execute('UPDATE global_catalog_values SET active=0 WHERE id=?',[$globalValue]);
    check(!$legacyValues->reconcile(1,$product,false)['ready'],'cutover denies inactive optional product value');
    check($browse->page('attributes','',0,$globalAttr)['rows']===[],'shared browse excludes retired value');
    check((int)$db->one('SELECT value_id FROM global_catalog_product_values WHERE tenant_id=1 AND product_id=?',[$product])['value_id']===$globalValue,'cutover preview preserves retired evidence');
}finally{$db->pdo->rollBack();}
$legacyAttrs=new \KodPazar\Domain\Attributes($db);
$legacyAttr=$legacyAttrs->create(1,'Renk',false);
$legacyValue=$legacyAttrs->value(1,$legacyAttr,'Siyah');
$legacyAttrs->saveProduct(1,$product,[$legacyAttr=>$legacyValue]);
$legacyPreview=$legacyValues->reconcile(1,$product,false);
check($legacyPreview['ready']&&$legacyPreview['product_values']===1,'legacy product value exact reconciliation preview');
check($legacyValues->reconcile(1,$product,true)['ready']&&isset($legacyAttrs->selected(1,$product)[$legacyAttr]),'legacy value reconciliation retains original IDs');
$legacyAttrs->saveProduct(1,$product,[]);
$legacyAttrs->remove(1,'attribute_value',$legacyValue);
$legacyAttrs->remove(1,'attribute',$legacyAttr);
$globalProduct->saveValue(1,$product,$globalAttr,'');
check(!$db->one('SELECT attribute_id FROM global_catalog_product_values WHERE tenant_id=1 AND product_id=?',[$product]),'central value selection cleared without deleting definition');
$globalRules=new \KodPazar\Domain\GlobalCatalogRules($db);
$globalRules->save($globalLeaf,$globalAttr,false,true);
$globalVariantId=(int)$db->one('SELECT id FROM variants WHERE tenant_id=1 AND product_id=?',[$product])['id'];
$globalVariants=new \KodPazar\Domain\GlobalVariantCatalog($db);
$globalVariants->save(1,$product,$globalVariantId,[$globalAttr=>$globalValue]);
check($globalVariants->selections(1,$product)[$globalVariantId][$globalAttr]===$globalValue,'central variant enum selection saved');
$transferProbe=new \KodPazar\Domain\CatalogTransfer($db,$config);
$centralRows=$transferProbe->centralRows(1);
check(count($centralRows)===2&&(int)json_decode($centralRows[1][4],true,32,JSON_THROW_ON_ERROR)[$globalAttr]===$globalValue,'central variant export uses shared IDs');
$db->pdo->beginTransaction();
try{
    $globalVariants->save(1,$product,$globalVariantId,[]);
    $legacyTransferAttribute=$legacyAttrs->create(1,'Legacy transfer axis',true);
    $legacyTransferValue=$legacyAttrs->value(1,$legacyTransferAttribute,'Legacy transfer value');
    $legacyAttrs->replace(1,$globalVariantId,[$legacyTransferAttribute=>$legacyTransferValue],true);
    try{$transferProbe->centralRows(1);$denied=false;}catch(\InvalidArgumentException $e){$denied=true;}
    check($denied&&$legacyAttrs->selected(1,$globalVariantId,true)!==[],'central export rejects unresolved legacy IDs without deleting them');
}finally{$db->pdo->rollBack();}
try{$globalVariants->save(2,$product,$globalVariantId,[$globalAttr=>$globalValue]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}check($denied,'central variant tenant isolation');
try{$globalRules->save($globalLeaf,$globalAttr,false,false);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'central rule change preserves existing variant values');
$globalVariants->save(1,$product,$globalVariantId,[]);
$globalGenerator=new \KodPazar\Domain\GlobalVariantGenerator($db,$cat);
check($globalGenerator->generate(1,$product,[$globalAttr=>[$globalValue]])===1,'central variant generator uses safe base');
check($globalGenerator->generate(1,$product,[$globalAttr=>[$globalValue]])===0,'central variant generator replay is idempotent');
$globalVariants->save(1,$product,$globalVariantId,[]);
$globalRules->save($globalLeaf,$globalAttr,false,false);
$db->transaction(function()use($db,$cat,$globalLeaf){
    $db->execute('UPDATE global_catalog_policy SET legacy_locked=1 WHERE id=1');
    try{(new \KodPazar\Domain\Categories($db))->save(1,null,'Blocked central cutover',null);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}check($denied,'locked central policy rejects tenant category definition');
    try{(new \KodPazar\Domain\Attributes($db))->create(1,'Blocked central cutover',false);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}check($denied,'locked central policy rejects tenant attribute definition');
    try{$cat->create(1,['name'=>'No central category','sku'=>'NO-CENTRAL','cost'=>'1','price'=>'2']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}check($denied,'locked central policy requires product category');
    (new \KodPazar\Domain\GlobalCatalogPolicy($db))->assertCreate($globalLeaf,null);
    try{(new \KodPazar\Domain\GlobalCatalogPolicy($db))->mapping('category');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}check($denied,'locked central policy rejects tenant category mapping');
    (new \KodPazar\Domain\GlobalCatalogPolicy($db))->mapping('warehouse');
    try{(new \KodPazar\Domain\GlobalCatalogPolicy($db))->assertVariantWrite(['attributes'=>'{"Renk":"Serbest"}'],['Renk'=>'Serbest']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}check($denied,'locked catalog rejects arbitrary variant definitions');
    $db->execute('UPDATE global_catalog_policy SET legacy_locked=0 WHERE id=1');
});


$v=(int)$db->one('SELECT id FROM variants WHERE tenant_id=1')['id'];$db->execute("INSERT INTO warehouses(tenant_id,name) VALUES(1,'A'),(1,'B'),(2,'Other')");$inv=new Inventory($db);$inv->adjust(1,$v,1,10,'test');$inv->transfer(1,$v,1,2,3);$orders=new Orders($db);$a=$orders->record(1,'manual','O1',$v,1,2,'20');$b=$orders->record(1,'manual','O1',$v,1,2,'20');check($a===$b&&(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['quantity']===5,'duplicate order does not double decrement');
try{$inv->adjust(1,$v,3,1,'wrong');$denied=false;}catch(Throwable $e){$denied=true;}check($denied,'cross-tenant warehouse rejected by FK');
// B02: round-trip the actual download bytes, not a workbook built by the test.
$roundTripFile=tempnam($storage,'transfer-');
if($roundTripFile===false)throw new RuntimeException('Cannot create transfer fixture');
$captureTransfer=static function(callable $download)use($roundTripFile):void{
    ob_start();
    try{$download();$bytes=ob_get_contents();}finally{ob_end_clean();}
    if(!$bytes||file_put_contents($roundTripFile,$bytes)!==strlen($bytes))throw new RuntimeException('Incomplete transfer download');
    clearstatcache(true,$roundTripFile);
};
$db->pdo->beginTransaction();
try{
    $db->execute("UPDATE products SET name=?,description=?,cost=12.05,price=23.90 WHERE id=?",['Ürün; "İpek"','<p>Ölçü &amp; renk</p>',$product]);
    $db->execute("UPDATE variants SET barcode='001230',price=23.90 WHERE id=?",[$globalVariantId]);
    $productSnapshot=static fn()=>$db->one('SELECT p.sku,p.name,p.description,p.cost,p.price,v.barcode FROM products p JOIN variants v ON v.tenant_id=p.tenant_id AND v.product_id=p.id AND v.sku=p.sku WHERE p.tenant_id=1 AND p.id=?',[$product]);
    $expectedProduct=$productSnapshot();
    $globalRules->save($globalLeaf,$globalAttr,false,true);
    $globalVariants->save(1,$product,$globalVariantId,[$globalAttr=>$globalValue]);
    $db->execute('UPDATE global_catalog_policy SET legacy_locked=1 WHERE id=1');
    foreach(['csv','xlsx'] as $format){
        $captureTransfer(static fn()=>$transferProbe->export(1,$format));
        $db->execute("UPDATE products SET name='Changed',description='',cost=0,price=1 WHERE id=?",[$product]);
        $db->execute('UPDATE variants SET barcode=NULL WHERE id=?',[$globalVariantId]);
        $result=$transferProbe->import(1,$roundTripFile,$format,true);
        check($result===['created'=>0,'updated'=>1,'errors'=>[]]&&$productSnapshot()===$expectedProduct,
            "B02 $format product round-trip restores quoted Turkish text, decimal prices and leading zeros (1/1)");
        foreach(['plain'=>false,'central'=>true] as $kind=>$central){
            $captureTransfer(static fn()=>$transferProbe->export(1,$format,true,$central));
            if($central)$globalVariants->save(1,$product,$globalVariantId,[]);
            $db->execute('UPDATE variants SET price=1,barcode=NULL WHERE id=?',[$globalVariantId]);
            $result=$transferProbe->import(1,$roundTripFile,$format,true,true,false,$central);
            $variantState=$db->one('SELECT price,barcode FROM variants WHERE tenant_id=1 AND id=?',[$globalVariantId]);
            check($result===['created'=>0,'updated'=>1,'errors'=>[]]&&$variantState===['price'=>'23.90','barcode'=>'001230']
                &&$globalVariants->selections(1,$product)===[$globalVariantId=>[$globalAttr=>$globalValue]],
                "B02 $format $kind variant round-trip preserves exact selection and restores price (1/1)");
        }
    }
    file_put_contents($roundTripFile,"sku;name;barcode;cost;price;description\nX1;Wrong decimal;000;1.00;2.001;Bad\n");
    $result=$transferProbe->import(1,$roundTripFile,'csv',true);
    check($result['updated']===0&&count($result['errors'])===1&&$result['errors'][0]['line']===2&&$productSnapshot()===$expectedProduct,
        'B02 CSV rejects excess decimal precision and preserves the product (0/1)');
    $stockProbe=new \KodPazar\Domain\StockTransfer($db);
    $captureTransfer(static fn()=>$stockProbe->export(1,[1]));
    check(\KodPazar\Domain\Xlsx::read($roundTripFile)===[['sku','warehouse_id','quantity'],['X1','1','5']],
        'B02 stock download contains only the permitted warehouse (1/1)');
    $inv->adjust(1,$v,1,1,'fixture');
    check($stockProbe->import(1,$roundTripFile,null,[1])===1
        &&array_map('intval',array_column($db->all('SELECT quantity FROM inventory WHERE tenant_id=1 AND variant_id=? ORDER BY warehouse_id',[$v]),'quantity'))===[5,3],
        'B02 XLSX count round-trip restores scoped stock and preserves excluded stock (1/1)');
    \KodPazar\Domain\Xlsx::write($roundTripFile,[['sku','warehouse_id','quantity'],['X1',1,7],['X1',1,9]]);
    try{$stockProbe->import(1,$roundTripFile,null,[1]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
    check($denied&&(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])['quantity']===5,
        'B02 XLSX duplicate count leaves both conflicting rows unapplied (0/2)');
}finally{
    $db->pdo->rollBack();
    unlink($roundTripFile);
}
$pair=sodium_crypto_sign_keypair();file_put_contents($storage.'/module-public.key',base64_encode(sodium_crypto_sign_publickey($pair)));$archive=$storage.'/fixture.zip';$z=new ZipArchive();$z->open($archive,ZipArchive::CREATE);$z->addFromString('manifest.json',json_encode(['id'=>'fixture-module','name'=>'Fixture only','type'=>'marketplace','version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0','entrypoint'=>'adapter.php','capabilities'=>['publish_product','sync_stock','sync_price','test_connection','lookup_remote'],'actions'=>[['operation'=>'lookup_remote','label'=>'Sorgula','fields'=>['query'=>['label'=>'Kimlik','type'=>'text']]]],'reports'=>[['key'=>'published_count','label'=>'Yayınlanan','aggregate'=>'sum','format'=>'number']],'fields'=>['token'=>['label'=>'Token']]]));$z->addFromString('adapter.php','<?php return new class implements \\KodPazar\\Modules\\Adapter { public function execute(string $operation,array $credentials,array $payload,string $idempotencyKey):array {if(($payload["product"]["sku"]??"")==="CENTRAL-IMPORT-FIXTURE"&&in_array($operation,["publish_product","sync_stock","sync_price"],true)){if(array_key_exists("category_id",$payload["product"])||array_key_exists("brand_id",$payload["product"])||array_key_exists("cost",$payload["product"])||array_key_exists("product_attributes",$payload))throw new RuntimeException("Historical catalog leaked");foreach($payload["variants"] as $variant)if(array_key_exists("attributes",$variant)||array_key_exists("attribute_values",$variant))throw new RuntimeException("Historical variant leaked");foreach($payload["mappings"] as $mapping)if(!in_array($mapping["kind"],["warehouse","carrier"],true))throw new RuntimeException("Historical mapping leaked");if($operation==="publish_product"){if(($payload["central_catalog"]["category_external_id"]??"")!=="fixture-central-category"||($payload["central_catalog"]["brand_external_id"]??"")!=="fixture-brand"||($payload["central_catalog"]["product_attributes"][0]["value_external_id"]??"")!=="fixture-black")throw new RuntimeException("Reviewed publication contract missing");return ["status"=>"published","external_id"=>"central-publish-fixture","metrics"=>["published_count"=>1]];}if(isset($payload["central_catalog"])||isset($payload["provider_category"])||($payload["external_id"]??"")!=="central-sync-fixture")throw new RuntimeException("Synchronization scope changed");return ["status"=>"completed","data"=>["Result"=>"Central payload isolated"]];} return $operation==="publish_product"?["status"=>"published","external_id"=>"fixture-id","metrics"=>["published_count"=>1]]:["status"=>"completed","data"=>["Result"=>"OK"]];}};');$z->close();$signature=base64_encode(sodium_crypto_sign_detached(file_get_contents($archive),sodium_crypto_sign_secretkey($pair)));$manager=new PackageManager($db);$registry=new Registry($db,$config);
check($registry->available(1)===[],'no uninstalled module');$manager->install($archive,$signature);check($registry->available(1)===[],'installed but inactive not visible');$manager->change('fixture-module','activate');if($mode==='saas')$db->execute("INSERT INTO plan_modules(plan_id,module_id) VALUES(1,'fixture-module')");$registry->toggle(1,'fixture-module',true);check(count($registry->available(1))===1&&$registry->available(2)===[],'activation is tenant-scoped');$registry->addConnection(1,'fixture-module','A',['token'=>'private']);$registry->addConnection(1,'fixture-module','B',['token'=>'private']);$targets=array_column($registry->connections(1),'id');check((new Publishing($db,$registry))->queue(1,$product,$targets)===2,'multi-store publication queued');$worker=new Worker($db,$config);check($worker->runOne()&&$worker->runOne(),'adapter fixture processed');check((int)$db->one("SELECT COUNT(*) n FROM listings WHERE status='published'")['n']===2,'independent listing results');
$sharedPublish=new \KodPazar\Domain\GlobalCatalogPublication($db);
$sharedMapping=new \KodPazar\Domain\GlobalCatalogMappings($db);
$sharedId=$sharedMapping->candidate($globalLeaf,'fixture-module','fixture-central-category','fixture-only');
$sharedManifest=['central_catalog'=>true];
try{$sharedPublish->snapshot(1,$product,(int)$targets[0],$sharedManifest);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'unverified central candidate cannot publish');
$globalProduct->saveValue(1,$product,$globalAttr,(string)$globalValue);
$sharedMapping->approve($sharedId,[],[['attribute_id'=>$globalAttr,'external_id'=>'fixture-color','values'=>[$globalValue=>'fixture-black']]],hash('sha256','fixture-evidence'));
$sharedSnapshot=$sharedPublish->snapshot(1,$product,(int)$targets[0],$sharedManifest);
check($sharedSnapshot['category_external_id']==='fixture-central-category'&&$sharedSnapshot['product_attributes'][0]['value_external_id']==='fixture-black','verified shared category and value translated');
check($sharedPublish->snapshot(1,$product,(int)$targets[1],$sharedManifest)===$sharedSnapshot,'shared mapping reused across authorized stores');
$oldPayload=['product_id'=>$product,'external_id'=>'fixture-id','product'=>['id'=>$product,'category_id'=>55,'brand_id'=>66,'cost'=>'12','sku'=>'X1'],'product_attributes'=>[['name'=>'legacy-fixture']],'variants'=>[['id'=>$v,'attributes'=>'{"old":"legacy-fixture"}','attribute_values'=>[55=>66],'price'=>'20','available'=>4]],'mappings'=>[['kind'=>'category','local_id'=>55,'external_id'=>'old-category'],['kind'=>'warehouse','local_id'=>1,'external_id'=>'warehouse-fixture']],'central_catalog'=>$sharedSnapshot];
$projection=\KodPazar\Domain\GlobalCatalogPayload::project($oldPayload,'publish_product');
check(!isset($projection['product']['category_id'],$projection['product']['brand_id'],$projection['product']['cost'],$projection['product_attributes'],$projection['variants'][0]['attributes'],$projection['variants'][0]['attribute_values'])&&$projection['central_catalog']===$sharedSnapshot&&count($projection['mappings'])===1&&$projection['mappings'][0]['kind']==='warehouse','central publication excludes legacy taxonomy and cost while retaining reviewed snapshot');
try{\KodPazar\Domain\GlobalCatalogPayload::assertIsolated($oldPayload,'publish_product');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'dispatch refuses unprojected central payload');
$syncProjection=\KodPazar\Domain\GlobalCatalogPayload::project($oldPayload,'sync_stock');
\KodPazar\Domain\GlobalCatalogPayload::assertIsolated($syncProjection,'sync_stock');
check(!isset($syncProjection['central_catalog'])&&$syncProjection['external_id']==='fixture-id'&&$syncProjection['variants'][0]['available']===4,'central stock synchronization preserves remote identity and stock without taxonomy');
check(\KodPazar\Domain\GlobalCatalogPayload::required('sync_price',[],true)&&!\KodPazar\Domain\GlobalCatalogPayload::required('sync_price',[],false),'locked sync projection independent of legacy adapter declaration');
try{(new \KodPazar\Domain\CatalogOperations($db))->price(1,[(string)$product.'x'],'25');$denied=false;}catch(\InvalidArgumentException $e){$denied=true;}
check($denied,'bulk price rejects noncanonical product identity');
$sharedBrands=new \KodPazar\Domain\GlobalCatalogBrands($db);
$sharedBrandId=$sharedBrands->create('Merkezi test marka');
$sharedBrands->approve($sharedBrandId,'fixture-module','fixture-brand',hash('sha256','brand-fixture'));
$db->transaction(function()use($db,$sharedBrands,$sharedBrandId,$sharedPublish,$product,$targets,$sharedManifest){
    $sharedBrands->assign(1,$product,$sharedBrandId);
    check($sharedPublish->snapshot(1,$product,(int)$targets[0],$sharedManifest)['brand_external_id']==='fixture-brand','central brand translated at publication');
    check($sharedBrands->reverse('fixture-module','fixture-brand')===$sharedBrandId,'central brand reverse lookup');
    try{$sharedBrands->revoke($sharedBrandId,'fixture-module','wrong-brand');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'brand revoke requires exact identity');
    $sharedBrands->revoke($sharedBrandId,'fixture-module','fixture-brand');
    try{$sharedPublish->snapshot(1,$product,(int)$targets[0],$sharedManifest);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'revoked central brand cannot publish');
    try{$sharedBrands->reverse('fixture-module','fixture-brand');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'revoked central brand cannot import');
    check((int)$db->one('SELECT brand_id FROM global_catalog_product_brands WHERE tenant_id=1 AND product_id=?',[$product])['brand_id']===$sharedBrandId,'brand revoke preserves local product identity');
    $sharedBrands->approve($sharedBrandId,'fixture-module','fixture-brand',hash('sha256','brand-fixture-reapproval'));
    check($sharedBrands->reverse('fixture-module','fixture-brand')===$sharedBrandId,'explicit same-identity brand reapproval restores mapping');
    try{$sharedBrands->assign(2,$product,$sharedBrandId);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}check($denied,'central brand tenant isolation');
    $db->execute('DELETE FROM global_catalog_product_brands WHERE tenant_id=1 AND product_id=?',[$product]);
});
$sharedInbound=new \KodPazar\Domain\GlobalCatalogInbound($db);
$sharedRemote=['sku'=>'X1','central_catalog'=>['category_external_id'=>'fixture-central-category','brand_external_id'=>'fixture-brand','product_attributes'=>[['attribute_external_id'=>'fixture-color','value_external_id'=>'fixture-black']]]];
$sharedTranslated=$sharedInbound->translate('fixture-module',$sharedRemote);
check($sharedTranslated['category_id']===$globalLeaf&&$sharedTranslated['brand_id']===$sharedBrandId&&$sharedTranslated['values'][$globalAttr]===(string)$globalValue,'reverse central product mapping uses reviewed remote IDs');
$invalidRemote=$sharedRemote;$invalidRemote['central_catalog']['product_attributes'][0]['value_external_id']='missing-value';
try{$sharedInbound->translate('fixture-module',$invalidRemote);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'unmapped incoming value rejected');
$db->pdo->beginTransaction();
try{
    $db->execute('UPDATE global_catalog_policy SET legacy_locked=1 WHERE id=1');
    $manifest=json_decode($db->one("SELECT manifest FROM modules WHERE id='fixture-module'")['manifest'],true,512,JSON_THROW_ON_ERROR);
    $manifest['central_catalog']=true;
    if(!in_array('import_products',$manifest['capabilities'],true))$manifest['capabilities'][]='import_products';
    $db->execute("UPDATE modules SET manifest=? WHERE id='fixture-module'",[json_encode($manifest,JSON_THROW_ON_ERROR)]);
    $connection=(int)$targets[0];
    $inbound=new \KodPazar\Domain\Inbound($db,$config,$registry);
    $remote=$sharedRemote;$remote['sku']='CENTRAL-IMPORT-FIXTURE';$remote['name']='Central import fixture';$remote['price']='25.00';
    $remote['external_id']='central-import-fixture';
    $policies=new \KodPazar\Domain\InboundPolicies($db,$config,$registry);
    $policies->save(1,'fixture-module',$connection,'product','create_or_match',0);
    $stageCentral=function(array $data,string $key)use($db,$inbound,$connection){
        $db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key,status) VALUES(1,?,'import_products','{}',?,'done')",[$connection,hash('sha256',$key)]);
        $job=['id'=>$db->id(),'tenant_id'=>1,'connection_id'=>$connection,'operation'=>'import_products'];
        $inbound->stage($job,['status'=>'completed','records'=>[$data]]);
        return $db->one("SELECT id,status,local_id FROM inbound_records WHERE tenant_id=1 AND connection_id=? AND kind='product' AND external_id=?",[$connection,$data['external_id']]);
    };
    $first=$stageCentral($remote,'central-stage-first');
    check($first['status']==='applied'&&$first['local_id']!==null,'automatic central inbound policy applied');
    $record=(int)$first['id'];$imported=(int)$first['local_id'];
    $repeat=$stageCentral($remote,'central-stage-replay');
    check((int)$repeat['local_id']===$imported&&(int)$db->one("SELECT COUNT(*) n FROM products WHERE tenant_id=1 AND sku='CENTRAL-IMPORT-FIXTURE'")['n']===1,'automatic central inbound replay preserves product');
    check($imported===$inbound->apply(1,'fixture-module',$record),'locked inbound import replay idempotent');
    $read=$globalProduct->read(1,$imported);
    check((int)$read['current']['id']===$globalLeaf&&(int)$read['brand']['id']===$sharedBrandId&&(int)$read['attributes'][0]['value_id']===$globalValue,'locked inbound product category brand and value persisted');
    $filter=new \KodPazar\Domain\CatalogOperations($db);
    $filtered=$filter->search(1,['global_category_filter'=>'#'.$globalLeaf,'global_brand_filter'=>'Merkezi test marka']);
    check(count($filtered)===1&&(int)$filtered[0]['id']===$imported&&$filtered[0]['category']==='Tişört'&&$filtered[0]['brand']==='Merkezi test marka','locked product filters use central identities and labels');
    check($filter->search(2,['global_category_filter'=>'#'.$globalLeaf,'global_brand_filter'=>'Merkezi test marka'])===[],'central product filtering tenant isolation');
    try{$filter->search(1,['category_id'=>$globalLeaf]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
    check($denied,'locked product filter rejects legacy identity');
    check($filter->search(1,['global_brand_filter'=>'Merkezi test marka'],['mode'=>'warehouse','ids'=>[999999],'operations'=>[]])===[],'central filters preserve resource scope');
    $bad=$remote;$bad['sku']='CENTRAL-IMPORT-BAD';$bad['central_catalog']['brand_external_id']='unmapped-brand';
    $bad['external_id']='central-import-bad';
    $badRecord=$stageCentral($bad,'central-stage-unmapped');
    $badId=(int)$badRecord['id'];
    check($badRecord['status']==='pending'&&$db->one('SELECT reason FROM inbound_policy_errors WHERE record_id=?',[$badId])!==null,'automatic central inbound records mapping review error');
    try{$inbound->apply(1,'fixture-module',$badId);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
    check($denied&&!$db->one("SELECT id FROM products WHERE sku='CENTRAL-IMPORT-BAD'")&&$db->one('SELECT status FROM inbound_records WHERE id=?',[$badId])['status']==='pending','unmapped import remains pending without partial product');
    try{(new \KodPazar\Domain\Brands($db))->save(1,null,'Forbidden tenant brand');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
    check($denied,'locked catalog rejects legacy brand creation');
    try{(new \KodPazar\Http\ApiResources($db,$config))->mutate(1,'attributes','POST',['name'=>'Forbidden API definition']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
    check($denied,'locked REST rejects legacy attribute creation');
    try{(new \KodPazar\Domain\VariantGenerator($db,$cat))->generate(1,$product,[]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
    check($denied,'locked legacy generator rejected');
    try{(new \KodPazar\Domain\Mappings($db,$registry))->save(1,'fixture-module',$connection,'brand',1,'forbidden');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
    check($denied,'locked tenant mapping write rejected');
    $lockedTransfer=new \KodPazar\Domain\CatalogTransfer($db,$config);
    $lockedFile=$storage.'/locked-product-transfer.xlsx';
    $lockedHeader=['sku','name','barcode','cost','price','description','global_category_id','global_brand_id'];
    \KodPazar\Domain\Xlsx::write($lockedFile,[$lockedHeader,[$remote['sku'],'Updated central fixture','','1','25','Central fixture',(string)$globalLeaf,(string)$sharedBrandId]]);
    $transferResult=$lockedTransfer->import(1,$lockedFile,'xlsx',true);
    check($transferResult['updated']===1&&!$transferResult['errors']&&(int)$globalProduct->read(1,$imported)['brand']['id']===$sharedBrandId,'locked XLSX preserves central category and brand');
    \KodPazar\Domain\Xlsx::write($lockedFile,[$lockedHeader,[$remote['sku'],'Invalid central fixture','','1','25','Central fixture',(string)$globalLeaf,'999999999']]);
    $transferResult=$lockedTransfer->import(1,$lockedFile,'xlsx',true);
    check($transferResult['updated']===0&&count($transferResult['errors'])===1&&$db->one('SELECT name FROM products WHERE tenant_id=1 AND id=?',[$imported])['name']==='Updated central fixture','invalid central brand workbook rolls back whole row');
    unlink($lockedFile);
    $db->execute("UPDATE jobs SET available_at=DATE_ADD(NOW(),INTERVAL 1 DAY) WHERE status='queued'");
    $db->execute("INSERT INTO listings(tenant_id,product_id,connection_id,status,external_id) VALUES(1,?,?,'published','central-sync-fixture') ON DUPLICATE KEY UPDATE status='published',external_id=VALUES(external_id)",[$imported,$connection]);
    $db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(1,?,'sync_stock',?,?)",[$connection,json_encode(['product_id'=>$imported],JSON_THROW_ON_ERROR),hash('sha256','central-sync-isolation')]);
    $syncJob=$db->id();
    check($worker->runOne()&&$db->one('SELECT status FROM jobs WHERE id=?',[$syncJob])['status']==='done','real worker central stock payload isolation');
    $db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(1,?,'sync_price',?,?)",[$connection,json_encode(['product_id'=>$imported],JSON_THROW_ON_ERROR),hash('sha256','central-price-isolation')]);
    $priceJob=$db->id();
    check($worker->runOne()&&$db->one('SELECT status FROM jobs WHERE id=?',[$priceJob])['status']==='done','real worker central price payload isolation');
    // Exercise the real authorization boundary after a prepared listing identity changes.
    $db->execute("UPDATE jobs SET status='running' WHERE id=?",[$priceJob]);
    $running=$db->one('SELECT * FROM jobs WHERE id=?',[$priceJob]);
    $account=$db->one('SELECT * FROM connections WHERE tenant_id=1 AND id=?',[$connection]);
    $called=false;
    // The worker snapshot is from before the increment at claim time.
    try{
        (new \KodPazar\Modules\AuthorizedDispatch($db,$registry))->run($running,$account,$manifest,['product_id'=>$imported,'external_id'=>'central-sync-fixture','mappings'=>[]],function()use(&$called){$called=true;return [];});
        $denied=false;
    }catch(\KodPazar\Modules\DispatchDenied $e){$denied=true;}
    check($denied&&!$called,'stale worker attempt cannot dispatch a current running job');
    $running['attempts']=(int)$running['attempts']-1;
    (new \KodPazar\Modules\AuthorizedDispatch($db,$registry))->run($running,$account,$manifest,['product_id'=>$imported,'external_id'=>'central-sync-fixture','mappings'=>[]],function()use(&$called){$called=true;return [];});
    check($called,'current worker attempt may dispatch the correct remote identity');
    $called=false;
    try{
        (new \KodPazar\Modules\AuthorizedDispatch($db,$registry))->run($running,$account,$manifest,['product_id'=>$imported,'external_id'=>'stale-external-id','mappings'=>[]],function()use(&$called){$called=true;return [];});
        $denied=false;
    }catch(\KodPazar\Modules\DispatchDenied $e){$denied=true;}
    check($denied&&!$called,'central sync stale external identity denied before adapter call');
    $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$priceJob]);
    // Publish to a second authorized shop; original imported listing is untouched.
    $target=(int)$targets[1];
    $db->execute("UPDATE variants SET attributes=? WHERE tenant_id=1 AND product_id=?",['{"historical":"preserve"}',$imported]);
    check((new Publishing($db,$registry))->queue(1,$imported,[$target])===1,'central publication queues second authorized store');
    $publishJob=(int)$db->one("SELECT id FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='publish_product' ORDER BY id DESC LIMIT 1",[$target])['id'];
    check($worker->runOne()&&$db->one('SELECT status FROM jobs WHERE id=?',[$publishJob])['status']==='done'&&$db->one('SELECT external_id FROM listings WHERE tenant_id=1 AND product_id=? AND connection_id=?',[$imported,$target])['external_id']==='central-publish-fixture','real worker central publication payload isolation');
    check($db->one("SELECT JSON_UNQUOTE(JSON_EXTRACT(attributes,'$.historical')) old_value FROM variants WHERE tenant_id=1 AND product_id=?",[$imported])['old_value']==='preserve','publication preserves historical variant source data');
}finally{$db->pdo->rollBack();}
$sharedMapping->revoke($sharedId);
$cutoverState=(new \KodPazar\Domain\GlobalCatalogCutover($db))->readiness();
check(!$cutoverState['ready']&&$cutoverState['adapters_blocked']>0,'cutover refuses legacy publishing adapter');
try{$sharedPublish->snapshot(1,$product,(int)$targets[0],$sharedManifest);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}check($denied,'stale central mapping cannot publish');
$db->pdo->beginTransaction();
try{
    $priorEvidence=hash('sha256','fixture-evidence');$newEvidence=hash('sha256','fixture-reapproval');
    $priorAttributes=$db->all('SELECT * FROM global_catalog_provider_attributes WHERE mapping_id=? ORDER BY id',[$sharedId]);
    $priorCategory=$db->one('SELECT * FROM global_catalog_provider_categories WHERE id=?',[$sharedId]);
    $priorValues=$db->all('SELECT v.* FROM global_catalog_provider_values v JOIN global_catalog_provider_attributes a ON a.id=v.mapping_id WHERE a.mapping_id=? ORDER BY v.mapping_id,v.value_id,v.external_id',[$sharedId]);
    $replacement=[['attribute_id'=>$globalAttr,'external_id'=>'fixture-color-new','values'=>[$globalValue=>'fixture-black-new']]];
    try{$sharedMapping->approve($sharedId,[],$replacement,$newEvidence,str_repeat('a',64));$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
    check($denied,'mapping reapproval rejects wrong previous evidence');
    $invalid=$replacement;$invalid[0]['values']=[999999999=>'unknown'];
    try{$sharedMapping->approve($sharedId,[],$invalid,$newEvidence,$priorEvidence);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
    check($denied&&$priorAttributes===$db->all('SELECT * FROM global_catalog_provider_attributes WHERE mapping_id=? ORDER BY id',[$sharedId])&&$priorCategory===$db->one('SELECT * FROM global_catalog_provider_categories WHERE id=?',[$sharedId])&&!$db->one('SELECT id FROM global_catalog_mapping_history WHERE mapping_id=?',[$sharedId]),'invalid reapproval restores complete stale mapping without partial archive');
    $sharedMapping->approve($sharedId,[],$replacement,$newEvidence,$priorEvidence);
    $history=$db->one('SELECT evidence_sha256,snapshot FROM global_catalog_mapping_history WHERE mapping_id=?',[$sharedId]);
    $archived=json_decode($history['snapshot'],true,32,JSON_THROW_ON_ERROR);
    // MySQL JSON objects may reorder members. Preserve exact types, values and array order.
    check($history['evidence_sha256']===$priorEvidence&&\KodPazar\Modules\AuthorizedDispatch::sameManifest($archived,['category'=>$priorCategory,'attributes'=>$priorAttributes,'values'=>$priorValues]),'mapping reapproval preserves previous category attribute and value evidence');
    $newSnapshot=$sharedPublish->snapshot(1,$product,(int)$targets[0],$sharedManifest);
    check($newSnapshot['mapping_id']===$sharedId&&$newSnapshot['product_attributes'][0]['value_external_id']==='fixture-black-new','reapproved mapping uses only new reviewed values');
    $updatedRemote=$sharedRemote;$updatedRemote['central_catalog']['product_attributes']=[['attribute_external_id'=>'fixture-color-new','value_external_id'=>'fixture-black-new']];
    check($sharedInbound->translate('fixture-module',$updatedRemote)['values'][$globalAttr]===(string)$globalValue,'reapproved mapping reverse lookup preserves central identity');
    try{$sharedInbound->translate('fixture-module',$sharedRemote);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
    check($denied,'retired mapping child cannot import');
    try{$sharedMapping->approve($sharedId,[],$replacement,hash('sha256','other'),$newEvidence);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
    check($denied,'verified mapping cannot be replaced without revocation');
}finally{$db->pdo->rollBack();}
$globalProduct->saveValue(1,$product,$globalAttr,'');
$reservations=new \KodPazar\Domain\Reservations($db);
$reservations->adjust(1,$v,1,3);
try{$inv->adjust(1,$v,1,-3,'over-reserved');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'reserved inventory cannot be consumed by unrelated adjustment');
$reservations->adjust(1,$v,1,-3);
check((int)$db->one('SELECT reserved FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['reserved']===0,'reservation released');
$cat->updateVariant(1,$product,$v,['sku'=>'X1','barcode'=>'ABC','attributes'=>'{"color":"blue"}','price'=>'22.50']);
check($db->one('SELECT price FROM variants WHERE id=?',[$v])['price']==='22.50','variant edit persisted');
$db->execute("INSERT INTO categories(tenant_id,name) VALUES(1,'Local'),(2,'Other category')");
$mapping=new \KodPazar\Domain\Mappings($db,$registry);
$mapping->save(1,'fixture-module',(int)$targets[0],'category',1,'remote-category');
check(count($mapping->rows(1,'fixture-module'))===1,'category mapping persisted');
try{$mapping->save(1,'fixture-module',(int)$targets[0],'category',2,'forbidden');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'cross-tenant mapping rejected');
$mapping->remove(1,'fixture-module',(int)$targets[0],(int)$mapping->rows(1,'fixture-module')[0]['id']);
check($mapping->rows(1,'fixture-module')===[],'mapping removed');

check((int)$db->one("SELECT COUNT(*) n FROM jobs WHERE operation='sync_stock' AND status='queued'")['n']===4,'reservation changes queue stock updates for both stores');
check((int)$db->one("SELECT COUNT(*) n FROM jobs WHERE operation='sync_price' AND status='queued'")['n']===2,'variant update queues price updates for both stores');
while($worker->runOne()){}
check((int)$db->one("SELECT COUNT(*) n FROM jobs WHERE operation IN ('sync_price','sync_stock') AND status='done'")['n']===6,'stock and price synchronization fixtures executed');
$db->execute("UPDATE jobs SET status='running',claimed_at=DATE_SUB(NOW(),INTERVAL 2 HOUR) WHERE id=(SELECT MIN(id) FROM (SELECT id FROM jobs) AS j)");
check($worker->recoverStale()===1,'stale job requires reconciliation');
check((int)$db->one("SELECT COUNT(*) n FROM jobs WHERE status='review'")['n']===1,'stale mutation not blindly retried');
$userId=(int)$db->one('SELECT id FROM account_identities WHERE email=?',['owner@example.invalid'])['id'];
(new \KodPazar\Core\Password($db))->change($userId,'TestPassword123!','ChangedPassword123!');
check(password_verify('ChangedPassword123!',(new \KodPazar\Core\AccountCredentials($db))->hash($userId)),'password changed');

$migrations=new \KodPazar\Core\Migrations($db,$mode);
check($migrations->pending()===[]&&$migrations->apply()===[],'migration recorded and idempotent');
$accountCredentials=new \KodPazar\Core\AccountCredentials($db);
$accountCredentials->createStaff(1,'staff@example.invalid','ExamplePassword123!');
$accountCredentials->createStaff(2,'other@example.invalid','ExamplePassword123!');
$staff=(int)$db->one("SELECT id FROM account_identities WHERE email='staff@example.invalid'")['id'];
$other=(int)$db->one("SELECT id FROM account_identities WHERE email='other@example.invalid'")['id'];
$roles=new \KodPazar\Core\Roles($db);
$role=$roles->save(1,0,'Order viewer',['orders.read']);
$roles->assign(1,$staff,$role);
check($roles->grants(1,$staff)===['orders.read'],'role assignment persisted');
$staffHistory=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.staff_role']);
$staffDiff=json_decode($staffHistory[0]['changes'],true)['role_id'];
check($staffDiff['before']==='0'&&$staffDiff['after']===(string)$role,'role assignment audit before and after');
$roles->save(1,$role,'Order viewer',['orders.read','dashboard.read']);
$roleHistory=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.role']);
$roleDiff=json_decode($roleHistory[0]['changes'],true)['permissions'];
check($roleDiff['before']==='orders.read'&&$roleDiff['after']==='dashboard.read, orders.read','role permission history');
$roles->save(1,$role,'Order viewer',['dashboard.read','orders.read']);
check(count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.role']))===count($roleHistory),'permission ordering is not a change');
$roles->save(1,$role,'Order viewer',['orders.read']);
$roles->assign(1,$staff,0);
$staffHistory=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.staff_role']);
check(json_decode($staffHistory[0]['changes'],true)['role_id']['after']==='0','default role restoration audited');
$roles->assign(1,$staff,$role);
check(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.staff_role'])===[],'role assignment audit tenant isolated');
$roleHistory=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.role']);
try{$roles->save(1,$role,'Order viewer',['dashboard.read'],$other);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&$roles->grants(1,$staff)===['orders.read']&&count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.role']))===count($roleHistory),'invalid actor rolls back role and history');
try{$roles->assign(1,$other,$role);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'cross-tenant staff assignment rejected');
$foreignRole=$roles->save(2,0,'Other role',['catalog.read']);
try{$roles->assign(1,$staff,$foreignRole);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'cross-tenant role assignment rejected');
$resourceScope=new \KodPazar\Core\StaffResourceScope($db,$registry);
$resourceOwner=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE tenant_id=1 AND role='owner' AND active=1 LIMIT 1");
if(!$resourceOwner){$resourceOwnerId=$accountCredentials->createOwner(1,'resource-owner@example.invalid','FixtureResourcePassword123!');$resourceOwner=['id'=>$resourceOwnerId,'tenant_id'=>1,'role'=>'owner'];}
$resourceScope->save($resourceOwner,$staff,'warehouse',[1],['adjust','transfer']);
$scopedStaff=$resourceScope->apply(['id'=>$staff,'tenant_id'=>1,'role'=>'staff','permissions'=>['inventory.read','inventory.write','orders.read','reports.read']]);
check(\KodPazar\Core\Permissions::allows($scopedStaff,'inventory',true)&&!\KodPazar\Core\Permissions::allows($scopedStaff,'orders')&&!\KodPazar\Core\Permissions::allows($scopedStaff,'warehouses',true),'resource scope restricts routes and warehouse administration');
$resourceScope->enforceInventory($scopedStaff,['warehouse_id'=>1,'action'=>'adjust']);
$inventoryController=new \KodPazar\Http\InventoryController($db,$config,$scopedStaff,[],$registry);
$previousPost=$_POST;
$stockBeforeInput=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
try{
    foreach([['warehouse_id'=>'1x','delta'=>'1'],['warehouse_id'=>'1','delta'=>'1.5'],['warehouse_id'=>'1','delta'=>'2147483648'],['warehouse_id'=>'1','delta'=>['1']]] as $badInput){
        $_POST=$badInput+['action'=>'adjust','variant_id'=>(string)$v];
        try{$inventoryController->mutate('inventory');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
        check($denied&&$stockBeforeInput===$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]),'invalid stock input rejected without mutation');
    }
}finally{$_POST=$previousPost;}
$db->pdo->beginTransaction();
try{
    // Other warehouses must not consume the entire authorized 100-row page.
    $db->execute("INSERT INTO stock_movements(tenant_id,variant_id,warehouse_id,delta,reason) VALUES(1,?,1,1,'scoped-probe')",[$v]);
    $probe=$db->id();
    for($i=0;$i<101;$i++)$db->execute("INSERT INTO stock_movements(tenant_id,variant_id,warehouse_id,delta,reason) VALUES(1,?,2,1,'scope-hidden')",[$v]);
    $scopedMovements=new \KodPazar\Domain\StockTransfer($db);
    $visible=$scopedMovements->movements(1,[],[1]);
    check(in_array($probe,array_map('intval',array_column($visible,'id')),true)&&array_unique(array_map('intval',array_column($visible,'warehouse_id'))) === [1],'warehouse scope applied before movement pagination');
    check($scopedMovements->movements(1,['warehouse_id'=>2],[1])===[]&&$scopedMovements->movements(1,[],[])===[],'warehouse movement filter cannot widen scope');
}finally{$db->pdo->rollBack();}
foreach([['warehouse_id'=>2,'action'=>'adjust'],['warehouse_id'=>1,'to_id'=>2,'action'=>'transfer'],['warehouse_id'=>1,'action'=>'count'],['action'=>'stock-import']] as $deniedInput){
    try{$resourceScope->enforceInventory($scopedStaff,$deniedInput);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
    check($denied,'resource scope rejects forbidden warehouse or action');
}
try{$resourceScope->save($resourceOwner,$other,'warehouse',[1],[]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'resource scope rejects foreign staff');
$resourceScope->save($resourceOwner,$staff,'all',[],[]);
check($resourceScope->read(1,$staff)===null,'resource scope removal restores role permissions');

$before=(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['quantity'];
$pending=$orders->recordMany(1,'manual','P2',[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>1,'price'=>'120','vat_rate'=>'20'],['variant_id'=>$v,'warehouse_id'=>2,'quantity'=>1,'price'=>'60','vat_rate'=>'20']],['customer_name'=>'Test customer','billing_address'=>'Test address'],'pending');
check($db->one('SELECT total FROM orders WHERE id=?',[$pending])['total']==='180.00','multi-line totals');
check((int)$db->one('SELECT reserved FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['reserved']===1,'pending order reserves stock');
try{$reservations->adjust(1,$v,1,-1);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'manual release cannot steal order reservation');
$paymentInventoryBefore=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
try{$orders->transition(1,$pending,'pay',$other);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied&&$db->one('SELECT status FROM orders WHERE id=?',[$pending])['status']==='pending'&&$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$paymentInventoryBefore,'foreign payment actor rejected before stock changes');
$orders->transition(1,$pending,'pay',$staff);$orders->transition(1,$pending,'pay',$staff);
check((int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['quantity']===$before-1,'payment decreases stock once');
$orders->transition(1,$pending,'cancel',$staff);$orders->transition(1,$pending,'cancel',$staff);
$paymentAudits=array_values(array_filter(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.order_payment']),static fn($row)=>(int)$row['entity_id']===$pending));
check(count($paymentAudits)===3&&$paymentAudits[0]['email']==='staff@example.invalid'&&$paymentAudits[1]['email']==='staff@example.invalid','payment and cancellation attributed once');
check(auditPair(json_decode($paymentAudits[0]['changes'],true)['status'],'paid','cancelled')&&auditPair(json_decode($paymentAudits[1]['changes'],true)['status'],'pending','paid'),'payment status change history');
check(auditPair(json_decode($paymentAudits[2]['changes'],true)['total'],null,'180.00')&&!str_contains(json_encode($paymentAudits),'Test customer'),'order initial total audited without personal information');
check(!array_filter(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.order_payment']),static fn($row)=>(int)$row['entity_id']===$pending),'payment audit tenant isolation');
check((int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['quantity']===$before,'cancellation restores stock once');
check($db->one('SELECT SUM(vat_total) n FROM order_line_details WHERE tenant_id=1 AND order_id=?',[$pending])['n']==='30.00','tax snapshot');

$metrics=(new \KodPazar\Modules\MetricRegistry($db))->cards(1,$registry->require(1,'fixture-module'),date('Y-m-d H:i:s',strtotime('-1 day')));
check(count($metrics)===1&&(float)$metrics[0]['value']===2.0,'module declared dashboard metric aggregates');
$layout=new \KodPazar\Domain\DashboardPreferences($db);
$layout->save(1,$userId,['fixture-module'],['fixture-module','not-installed'],['not-installed']);
check($layout->read(1,$userId)===['order'=>['fixture-module'],'hidden'=>[]],'dashboard preference excludes uninstalled module');
$layout->save(1,$userId,['fixture-module'],[],[],['fixture-module'=>'12','not-installed'=>'6']);
check($layout->read(1,$userId)['widths']===['fixture-module'=>'12'],'dashboard width only for installed module');
$categories=new \KodPazar\Domain\Categories($db);
$parent=$categories->save(1,null,'Parent fixture',null);
$child=$categories->save(1,null,'Child fixture',$parent);
check(array_column($categories->rows(1),'name','id')[$child]==='Parent fixture / Child fixture','category tree path');
try{$categories->save(1,$parent,'Parent fixture',$child);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'category cycle denied');
try{$categories->save(1,$child,'Child fixture',2);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'foreign category parent denied');
try{(new \KodPazar\Domain\CatalogRemoval($db))->named(1,'categories',$parent);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'category with children cannot be deleted');

$totals=(new \KodPazar\Domain\FinancialReports($db))->totals(1,date('Y-m-d H:i:s',strtotime('-1 day')));
check((int)$totals['orders']===1&&(float)$totals['gross']===40.0&&(float)$totals['contribution']===20.0,'financial totals exclude cancelled orders');

$settings=new \KodPazar\Modules\ConnectionSettings($db,$config,$registry);
$settings->update(1,'fixture-module',(int)$targets[0],'Updated account',['token'=>'']);
$encrypted=$db->one('SELECT credentials FROM connections WHERE tenant_id=1 AND id=?',[$targets[0]])['credentials'];
check(json_decode(\KodPazar\Core\Security::decrypt($encrypted,$config['key']),true)['token']==='private','blank credential update preserves secret');
$settings->toggle(1,'fixture-module',(int)$targets[0],false);
check(count($registry->connections(1))===1,'disabled connection removed from targets');
$settings->toggle(1,'fixture-module',(int)$targets[0],true);
$actions=new \KodPazar\Modules\Actions($db,$registry);
$testJob=$actions->queue(1,'fixture-module',(int)$targets[0],'test_connection',[]);
$lookupJob=$actions->queue(1,'fixture-module',(int)$targets[0],'lookup_remote',['query'=>'123'],null,$resourceOwner,'@integration');
while($worker->runOne()){}
check((int)$db->one('SELECT COUNT(*) n FROM job_results WHERE tenant_id=1 AND job_id IN (?,?)',[$testJob,$lookupJob])['n']===2,'declared actions and connection test executed');

$tokens=new \KodPazar\Core\ApiTokens($db);
$token=$tokens->issue(1,'Fixture',['products.read']);
check((int)$tokens->authenticate('Bearer '.$token,'products.read')['tenant_id']===1,'API token tenant binding');
try{$tokens->authenticate('Bearer '.$token,'orders.write');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'API token rejects ungranted scope');
$tokenId=(int)$tokens->rows(1)[0]['id'];
$tokens->revoke(2,$tokenId);
check((int)$tokens->authenticate('Bearer '.$token,'products.read')['tenant_id']===1,'cross-tenant revoke rejected');
$tokens->revoke(1,$tokenId);
try{$tokens->authenticate('Bearer '.$token,'products.read');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'revoked API token denied');

$png=$storage.'/image.png';file_put_contents($png,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j/awAAAAASUVORK5CYII='));
$images=new \KodPazar\Domain\ProductImages($db);
$imageId=$images->add(1,$product,$v,$png);
check(count($images->rows(1,$product))===1&&$images->rows(2,$product)===[],'product image tenant isolation');
check(is_file($images->forAdapter(1,$product)[0]['local_path']),'private image available to adapter');
$images->remove(1,$product,$imageId);
check($images->rows(1,$product)===[],'product image removed');

$csv=$storage.'/catalog.csv';file_put_contents($csv,"sku;name;barcode;cost;price;description\nX2;Imported;;5;10;Description\nX2;Duplicate;;5;10;Description\n");
$import=(new \KodPazar\Domain\CatalogTransfer($db,$config))->import(1,$csv);
check($import['created']===1&&count($import['errors'])===1,'CSV import reports duplicate without overwriting');
$xlsx=$storage.'/catalog.xlsx';
\KodPazar\Domain\Xlsx::write($xlsx,[['sku','name','barcode','cost','price','description'],['X2','Updated spreadsheet','00123','5','12','=literal text']]);
$sheet=\KodPazar\Domain\Xlsx::read($xlsx);
check($sheet[1][2]==='00123'&&$sheet[1][5]==='=literal text','XLSX preserves text and leading zero without formula');
$import=(new \KodPazar\Domain\CatalogTransfer($db,$config))->import(1,$xlsx,'xlsx',true);
check($import['updated']===1&&$db->one("SELECT name FROM products WHERE tenant_id=1 AND sku='X2'")['name']==='Updated spreadsheet','explicit XLSX update applied');
\KodPazar\Domain\Xlsx::write($xlsx,[['product_sku','sku','barcode','price','attributes'],['X2','X2','00123','13','{}']]);
$import=(new \KodPazar\Domain\CatalogTransfer($db,$config))->import(1,$xlsx,'xlsx',true,true);
check($import['updated']===1&&$db->one("SELECT price FROM variants WHERE tenant_id=1 AND sku='X2'")['price']==='13.00','variant XLSX update applied');
$import=(new \KodPazar\Domain\CatalogTransfer($db,$config))->import(2,$xlsx,'xlsx',true,true);
check($import['updated']===0&&count($import['errors'])===1,'variant import tenant isolated');
file_put_contents($csv,"sku;name;barcode;cost;price;description\nX2;First update;00123;5;12;Description\nX2;Duplicate update;99999;9;99;Description\n");
$import=(new \KodPazar\Domain\CatalogTransfer($db,$config))->import(1,$csv,'csv',true);
check($import['updated']===1&&count($import['errors'])===1&&$import['errors'][0]['line']===3&&$db->one("SELECT name FROM products WHERE tenant_id=1 AND sku='X2'")['name']==='First update','CSV duplicate update preserves first successful product row');
\KodPazar\Domain\Xlsx::write($xlsx,[['product_sku','sku','barcode','price','attributes'],['X2','X2','00123','13','{}'],['X2','X2','99999','99','{}']]);
$import=(new \KodPazar\Domain\CatalogTransfer($db,$config))->import(1,$xlsx,'xlsx',true,true);
$variantAfterImport=$db->one("SELECT barcode,price FROM variants WHERE tenant_id=1 AND sku='X2'");
check($import['updated']===1&&count($import['errors'])===1&&$import['errors'][0]['line']===3&&$variantAfterImport['barcode']==='00123'&&$variantAfterImport['price']==='13.00','XLSX duplicate update preserves first successful variant row');


$inbound=new \KodPazar\Domain\Inbound($db,$config,$registry);
$db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key,status) VALUES(1,?,'import_products','{}',?,'done')",[$targets[0],hash('sha256','fixture-inbound')]);
$inboundJob=['id'=>$db->id(),'tenant_id'=>1,'connection_id'=>$targets[0],'operation'=>'import_products'];
$db->transaction(fn()=>$inbound->stage($inboundJob,['status'=>'completed','records'=>[['external_id'=>'remote-import','sku'=>'X3','name'=>'Remote product','price'=>'8.00','cost'=>'4.00']]]));
$inboundRow=$inbound->rows(1,'fixture-module')[0];
$imported=$inbound->apply(1,'fixture-module',(int)$inboundRow['id']);
check($imported===$inbound->apply(1,'fixture-module',(int)$inboundRow['id']),'inbound product applies once');
check($db->one('SELECT sku FROM products WHERE tenant_id=1 AND id=?',[$imported])['sku']==='X3','normalized inbound catalog');
try{$inbound->apply(2,'fixture-module',(int)$inboundRow['id']);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'inbound tenant isolation');

$db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key,status) VALUES(1,?,'import_orders','{}',?,'done')",[$targets[0],hash('sha256','fixture-inbound-order')]);
$orderJob=['id'=>$db->id(),'tenant_id'=>1,'connection_id'=>$targets[0],'operation'=>'import_orders'];
$record=['external_id'=>'remote-order','status'=>'pending','lines'=>[['sku'=>'X1','quantity'=>1,'price'=>'20','vat_rate'=>'0']]];
$db->transaction(fn()=>$inbound->stage($orderJob,['status'=>'completed','records'=>[$record]]));
$incoming=array_values(array_filter($inbound->rows(1,'fixture-module'),static fn($row)=>$row['kind']==='order'))[0];
$remoteOrder=$inbound->apply(1,'fixture-module',(int)$incoming['id'],1);
$beforeRemote=(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['quantity'];
$record['status']='paid';
$db->transaction(fn()=>(new \KodPazar\Domain\InboundOrderStatus($db))->synchronize(1,(int)$targets[0],$remoteOrder,$record));
$db->transaction(fn()=>(new \KodPazar\Domain\InboundOrderStatus($db))->synchronize(1,(int)$targets[0],$remoteOrder,$record));
check((int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['quantity']===$beforeRemote-1,'remote payment changes stock once');
$record['status']='cancelled';
try{$db->transaction(fn()=>(new \KodPazar\Domain\InboundOrderStatus($db))->synchronize(1,(int)$targets[0],$remoteOrder,$record));$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'paid remote cancellation requires review');
$orders->transition(1,$remoteOrder,'cancel');
$returnService=new \KodPazar\Domain\OrderReturns($db);
$item=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=?',[$a])['id'];
$before=(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['quantity'];
$returnId=$returnService->record(1,$a,$item,1,true,'fixture-return');
check($returnId===$returnService->record(1,$a,$item,1,true,'fixture-return'),'return idempotent');
check(count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.order_refund']))===1&&count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.return_restock']))===1,'idempotent refund does not repeat audit or sellable restock');
$invoiceRefs=new \KodPazar\Domain\ReturnInvoiceReferences($db);
$invoiceRefs->link(1,$returnId,$staff,'RETURN-FIXTURE-1','ORIGINAL-FIXTURE-1','2026-01-01');
$invoiceRefs->link(1,$returnId,$staff,'RETURN-FIXTURE-1','ORIGINAL-FIXTURE-1','2026-01-01');
check((int)$db->one('SELECT COUNT(*) n FROM return_invoice_refs WHERE return_id=?',[$returnId])['n']===1,'return invoice reference idempotent');
check((int)$db->one("SELECT COUNT(*) n FROM order_history WHERE tenant_id=1 AND order_id=? AND event_type='return.invoice_reference'",[$a])['n']===1,'invoice reference history recorded once');
try{$invoiceRefs->link(1,$returnId,$staff,'DIFFERENT','ORIGINAL-FIXTURE-1','2026-01-01');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'existing invoice reference cannot silently change');
try{$invoiceRefs->link(2,$returnId,$other,'FOREIGN','OTHER','2026-01-01');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'return invoice reference tenant isolated');
try{$invoiceRefs->link(1,$returnId,$other,'FOREIGN','OTHER','2026-01-01');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied,'foreign invoice reference actor denied');
check($returnService->rows(1)[0]['invoice_number']==='RETURN-FIXTURE-1','linked reference visible in return history');
$invoiceRevisions=new \KodPazar\Domain\ReturnInvoiceRevisions($db);
try{$invoiceRevisions->record(1,$returnId,$staff,0,'void','entry_error',[]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied,'return invoice revision requires owner');
try{$invoiceRevisions->history(2,$returnId);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'return invoice revision history tenant isolated');

check((int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND warehouse_id=1')['quantity']===$before+1,'restocked return increases stock once');
try{$returnService->record(1,$a,$item,2,true,'too-many');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'return cannot exceed remaining quantity');
try{$returnService->record(2,$a,$item,1,true,'wrong-tenant');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'return is tenant-scoped');
try{$orders->transition(1,$a,'cancel');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'cannot fully cancel partially returned order');
$totals=(new \KodPazar\Domain\FinancialReports($db))->totals(1,date('Y-m-d H:i:s',strtotime('-1 day')));
check((float)$totals['refund']===20.0&&(float)$totals['recovered_cost']===10.0&&(float)$totals['contribution']===10.0,'returns adjust contribution');
check($totals['contribution']==='10.00'&&$totals['refund']==='20.00'&&$totals['recovered_cost']==='10.00','financial contribution retains exact decimal from SQL');
$db->pdo->beginTransaction();
try{
    // Exercise cent-level subtraction on the existing disposable return without affecting later fixtures.
    $db->execute('UPDATE order_returns SET refund_amount=refund_amount+0.01 WHERE tenant_id=1 AND id=?',[$returnId]);
    $centTotals=(new \KodPazar\Domain\FinancialReports($db))->totals(1,date('Y-m-d H:i:s',strtotime('-1 day')));
    check($centTotals['contribution']==='9.99'&&$centTotals['refund']==='20.01','financial contribution preserves the return cent');
}finally{$db->pdo->rollBack();}

$company=new \KodPazar\Domain\CompanyProfile($db);
$company->save(1,['name'=>'Updated company','legal_name'=>'Legal company','email'=>'contact@example.invalid','country'=>'tr']);
check($company->read(1)['legal_name']==='Legal company'&&$company->read(2)['legal_name']===null,'company profile isolated');
$removal=new \KodPazar\Domain\CatalogRemoval($db);
$db->execute("INSERT INTO brands(tenant_id,name) VALUES(1,'Unused')");
$unused=$db->id();
try{$removal->named(2,'brands',$unused);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'cross tenant taxonomy removal rejected');
$removal->named(1,'brands',$unused);
check(!$db->one('SELECT id FROM brands WHERE id=?',[$unused]),'unused brand removed');
try{$removal->named(1,'warehouses',1);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'warehouse with inventory history cannot be removed');
$cat->addVariant(1,$imported,['sku'=>'X3-extra','price'=>'8','attributes'=>'{}']);
$extra=(int)$db->one("SELECT id FROM variants WHERE tenant_id=1 AND sku='X3-extra'")['id'];
try{$removal->variant(1,$imported,$extra);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'published product variant cannot be removed');
$local=(int)$db->one("SELECT id FROM products WHERE tenant_id=1 AND sku='X2'")['id'];
$cat->addVariant(1,$local,['sku'=>'X2-extra','price'=>'8','attributes'=>'{}']);
$extra=(int)$db->one("SELECT id FROM variants WHERE tenant_id=1 AND sku='X2-extra'")['id'];
$removal->variant(1,$local,$extra);
check(!$db->one('SELECT id FROM variants WHERE id=?',[$extra]),'unused unpublished variant removed');
$old=$accountCredentials->hash($staff);
$oldStamp=hash('sha256',$old);
$oldSession=(new \KodPazar\Core\SessionStore($db))->issue($staff,$oldStamp,'Credential fixture');
$_SESSION=['uid'=>$staff,'account_role'=>'staff','credential_stamp'=>$oldStamp,'session_token'=>$oldSession];
check((new \KodPazar\Core\Auth($db))->user()!==null,'credential-bound session accepted');
check($db->one('SELECT id FROM personnel_sessions WHERE user_id=?',[$staff])!==null&&$db->one('SELECT id FROM user_sessions WHERE user_id=?',[$staff])===null,'staff sessions physically isolated');
check($db->one("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='account_identities' AND COLUMN_NAME='password_hash'")===null&&$db->one('SELECT user_id FROM users WHERE user_id=?',[$staff])===null&&$accountCredentials->hash($staff)!=='','staff credential exists only in personnel account table');
$_SESSION['account_role']='owner';
check((new \KodPazar\Core\Auth($db))->user()===null,'wrong account role cannot use staff token');
$_SESSION=['uid'=>$staff,'account_role'=>'staff','credential_stamp'=>$oldStamp,'session_token'=>$oldSession];
(new \KodPazar\Core\Password($db))->recover('staff@example.invalid','TemporaryPassword123!');
check((new \KodPazar\Core\Auth($db))->user()===null,'password recovery invalidates old sessions');
(new \KodPazar\Core\Password($db))->recover('staff@example.invalid','ExamplePassword123!');
$reset=new \KodPazar\Core\PasswordReset($db);
$code=$reset->issue('staff@example.invalid','reset-fixture');
check(is_string($code)&&strlen($code)===64,'email recovery issues random code');
check($db->one('SELECT token_hash FROM personnel_password_resets WHERE user_id=?',[$staff])['token_hash']===hash('sha256',$code),'recovery token stored as hash');
$reset->consume('staff@example.invalid',$code,'EmailResetPassword123!','reset-fixture');
try{$reset->consume('staff@example.invalid',$code,'ReusedPassword123!','reset-fixture');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'recovery token cannot be reused');
$code=$reset->issue('staff@example.invalid','reset-fixture');
(new \KodPazar\Core\Password($db))->recover('staff@example.invalid','ExamplePassword123!');
try{$reset->consume('staff@example.invalid',$code,'StalePassword123!','reset-fixture');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'password changes invalidate issued recovery codes');

$shippingArchive=$storage.'/shipping-fixture.zip';
$z=new ZipArchive();$z->open($shippingArchive,ZipArchive::CREATE);
$z->addFromString('manifest.json',json_encode(['id'=>'shipping-fixture','name'=>'Shipping fixture','type'=>'shipping','version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0','entrypoint'=>'adapter.php','capabilities'=>['create_shipment','shipment_status','cancel_shipment','create_return_shipment','return_shipment_status','cancel_return_shipment','create_partial_shipment','partial_shipment_status','cancel_partial_shipment','shipping_quote'],'fields'=>[]]));
$z->addFromString('adapter.php','<?php return new class implements \\KodPazar\\Modules\\Adapter { public function execute(string $operation,array $credentials,array $payload,string $idempotencyKey):array { if($operation==="shipping_quote")return ["status"=>"completed","quote"=>["reference"=>"QUOTE-1","gross_amount"=>"74.50","currency"=>"TRY","valid_until"=>gmdate("Y-m-d\\TH:i:s\\Z",time()+3600)]]; if($operation==="create_shipment")return ["status"=>"completed","external_id"=>"shipping-remote","tracking_number"=>"TRACK"]; if($operation==="create_partial_shipment")return ["status"=>"completed","external_id"=>"partial-".$payload["record_id"],"tracking_number"=>"PARTTRACK","files"=>["label_zpl"=>base64_encode("^XA^FO20,20^FDLabel^FS^XZ")]]; if($operation==="partial_shipment_status")return ["status"=>"delivered"]; if($operation==="cancel_partial_shipment")return ["status"=>"cancelled"]; if($operation==="create_return_shipment")return ["status"=>"completed","external_id"=>"return-remote","tracking_number"=>"RETURNTRACK"]; if($operation==="return_shipment_status")return ["status"=>"delivered"]; if($operation==="shipment_status")return ["status"=>"in_transit"]; return ["status"=>"cancelled"]; }};');
$z->close();
$manager->install($shippingArchive,base64_encode(sodium_crypto_sign_detached(file_get_contents($shippingArchive),sodium_crypto_sign_secretkey($pair))));
$manager->change('shipping-fixture','activate');
if($mode==='saas')$db->execute("INSERT INTO plan_modules(plan_id,module_id) VALUES(1,'shipping-fixture')");
$registry->toggle(1,'shipping-fixture',true);
$settings->toggle(1,'fixture-module',(int)$targets[1],false);
$registry->addConnection(1,'shipping-fixture','Shipping',[]);
$shipAccount=(int)$registry->connections(1,'shipping')[0]['id'];
$tariffActor=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE tenant_id=1 AND role='owner' LIMIT 1");
if(!$tariffActor){$accountCredentials->createOwner(1,'tariff-owner@example.invalid','TariffOwnerPassword123!');$tariffActor=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE email='tariff-owner@example.invalid'");}
$tariffs=new \KodPazar\Domain\ShippingTariffs($db,$registry);
$tariffs->change($tariffActor,'shipping-fixture',$shipAccount,'3','60');
$tariffs->change($tariffActor,'shipping-fixture',$shipAccount,'5','85.50');
check($tariffs->compare(1,'3')[0]['gross_price']==='60.00','tariff inclusive upper boundary');
check($tariffs->compare(1,'3.01')[0]['gross_price']==='85.50','tariff selects next band');
check($tariffs->compare(1,'5.01')[0]['gross_price']===null,'tariff outside maximum not fabricated');
$tariffs->change($tariffActor,'shipping-fixture',$shipAccount,'3','55');
check($tariffs->compare(1,'1')[0]['gross_price']==='55.00','tariff updates existing band');
check($tariffs->compare(2,'1')===[],'tariffs tenant isolated');
try{$tariffs->change(['role'=>'staff','tenant_id'=>1,'id'=>$staff],'shipping-fixture',$shipAccount,'3','1');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied,'tariff staff write denied');
$tariffs->change($tariffActor,'shipping-fixture',$shipAccount,'3',null);
check($tariffs->compare(1,'1')[0]['gross_price']==='85.50','removed band selects remaining tier');

$quoteService=new \KodPazar\Domain\ShippingQuotes($db,$registry);
$quoteInput=['origin_city'=>'Izmir','origin_district'=>'Konak','destination_city'=>'Ankara','destination_district'=>'Cankaya','desi'=>'1.50','weight'=>'0.5'];
$quoteJob=$quoteService->queue($tariffActor,'shipping-fixture',$shipAccount,$quoteInput);
while($worker->runOne()){}
$quoteResult=json_decode($db->one('SELECT result_json FROM job_results WHERE job_id=?',[$quoteJob])['result_json']??'{}',true);
check(($quoteResult['KDV dahil tahmin (TL)']??null)==='74.50','authorized carrier quote stored without creating shipment');
$shipOrder=$orders->recordMany(1,'manual','SHIP1',[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>1,'price'=>'20']],['customer_name'=>'Test','customer_phone'=>'123','shipping_address'=>'Address','shipping_city'=>'City','shipping_district'=>'District','shipping_desi'=>'1'],'paid');
(new \KodPazar\Domain\Fulfillment($db,$registry))->enqueue(1,'shipping-fixture',$shipAccount,$shipOrder,'shipment');
while($worker->runOne()){}
$lifecycle=new \KodPazar\Domain\FulfillmentLifecycle($db,$registry);
$shipment=$lifecycle->rows(1,'shipping-fixture')[0];
check($shipment['tracking_number']==='TRACK','shipment creation stores tracking');
$files=new \KodPazar\Domain\FulfillmentFiles($db,$registry);
$label=base64_encode(file_get_contents($png));
$fileJob=['tenant_id'=>1,'connection_id'=>$shipAccount,'operation'=>'create_shipment'];
$db->transaction(fn()=>$files->record($fileJob,['record_id'=>$shipment['id']],['files'=>['label_png'=>$label]]));
$db->transaction(fn()=>$files->record($fileJob,['record_id'=>$shipment['id']],['files'=>['label_png'=>$label]]));
$fileRows=$files->rows(1,'shipping-fixture');
check(count($fileRows)===1&&$files->read(1,'shipping-fixture',(int)$fileRows[0]['id'])['content']===base64_decode($label),'provider label file deduplicated and stored');
try{$files->read(2,'shipping-fixture',(int)$fileRows[0]['id']);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'provider file tenant isolation');
try{\KodPazar\Domain\FulfillmentFiles::decode('application/xml',base64_encode('<!DOCTYPE x><Invoice/>'));$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'provider XML rejects DTD');
$job=$lifecycle->queue(1,'shipping-fixture',(int)$shipment['id'],'shipment_status');
check($job===$lifecycle->queue(1,'shipping-fixture',(int)$shipment['id'],'shipment_status'),'duplicate pending status request prevented');
while($worker->runOne()){}
check($lifecycle->rows(1,'shipping-fixture')[0]['status']==='in_transit','shipment status updated from adapter');
try{$lifecycle->queue(1,'shipping-fixture',(int)$shipment['id'],'cancel_shipment');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied&&$lifecycle->rows(1,'shipping-fixture')[0]['status']==='in_transit','dispatched shipment cancellation denied');
$shipItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=?',[$shipOrder])['id'];
$returnWorkflow=new \KodPazar\Domain\ReturnRequests($db);
$returnRequest=$returnWorkflow->create(1,$shipItem,1,'wrong_item','Return shipping fixture');
$returnWorkflow->advance(1,$returnRequest,(int)$tariffActor['id'],'approve',false);
(new \KodPazar\Domain\WarehouseOperations($db))->save(1,1,['name'=>'A','address'=>'Return address','city'=>'Izmir','phone'=>'123']);
$returnShipments=new \KodPazar\Domain\ReturnShipments($db,$registry);
$returnShipment=$returnShipments->create(1,'shipping-fixture',$shipAccount,$returnRequest,1);
while($worker->runOne()){}
check($returnShipments->rows(1,'shipping-fixture')[0]['tracking_number']==='RETURNTRACK','return shipment tracks provider confirmation');
$db->execute('UPDATE return_shipments SET created_at=DATE_SUB(NOW(),INTERVAL 6 HOUR) WHERE tenant_id=1 AND id=?',[$returnShipment]);
$returnShipments->queue(1,'shipping-fixture',$returnShipment,'return_shipment_status');
while($worker->runOne()){}
check($returnShipments->rows(1,'shipping-fixture')[0]['status']==='delivered','return shipment status independently recorded');
check($returnWorkflow->rows(1)[0]['status']==='approved','carrier delivery does not imply physical stock receipt');
$returnWorkflow->advance(1,$returnRequest,(int)$tariffActor['id'],'reject',false);
$rules=new \KodPazar\Domain\FulfillmentRules($db,$registry);
$rules->save(1,'manual',$shipAccount,'shipment',true);
$ruleOrder=$orders->recordMany(1,'manual','AUTO-SHIP-1',[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>1,'price'=>'20']],['customer_name'=>'Auto ship','customer_phone'=>'123','shipping_address'=>'Address','shipping_city'=>'City','shipping_district'=>'District','shipping_desi'=>'1'],'paid');
check((bool)$db->one('SELECT id FROM shipments WHERE tenant_id=1 AND order_id=?',[$ruleOrder]),'paid order queues configured shipping rule');
$rules->onPaid(1,$ruleOrder);
check((int)$db->one('SELECT COUNT(*) n FROM shipments WHERE tenant_id=1 AND order_id=?',[$ruleOrder])['n']===1,'shipping automation idempotent');
while($worker->runOne()){}
$rules->save(1,'manual',$shipAccount,'shipment',false);
$partOrder=$orders->recordMany(1,'manual','PART-SHIP-FIXTURE',[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>2,'price'=>'20']],['customer_name'=>'Part','customer_phone'=>'123','shipping_address'=>'Address','shipping_city'=>'City','shipping_district'=>'District'],'paid');
$partItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=?',[$partOrder])['id'];
$parts=new \KodPazar\Domain\PartialShipments($db,$registry);
$part=$parts->create(1,'shipping-fixture',$shipAccount,$partOrder,[$partItem=>1],'1','0');
try{$parts->create(1,'shipping-fixture',$shipAccount,$partOrder,[$partItem=>2],'1','0');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'partial shipments cannot exceed order quantity');
try{(new \KodPazar\Domain\Fulfillment($db,$registry))->enqueue(1,'shipping-fixture',$shipAccount,$partOrder,'shipment');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'partial order cannot also create whole shipment');
while($worker->runOne()){}
check($parts->rows(1,'shipping-fixture')[0]['tracking_number']==='PARTTRACK','partial shipment adapter confirmed');
$labels=array_values(array_filter($files->rows(1,'shipping-fixture'),fn($x)=>$x['record_type']==='partial_shipment'));
check(count($labels)===1&&$labels[0]['kind']==='label_zpl','ZPL label stored');
$labelArchive=(new \KodPazar\Domain\LabelArchive($files))->create(1,'shipping-fixture',[(int)$labels[0]['id']]);
check((fileperms($labelArchive)&0777)===0600,'label archive has private file permissions');
$z=new ZipArchive();check($z->open($labelArchive)===true&&$z->numFiles===1,'bulk label ZIP created');$z->close();unlink($labelArchive);
$parts->queue(1,'shipping-fixture',$part,'cancel_partial_shipment');while($worker->runOne()){}
check((int)$parts->candidates(1,$partOrder)[0]['remaining']===2,'confirmed partial cancellation releases allocation');
$part2=$parts->create(1,'shipping-fixture',$shipAccount,$partOrder,[$partItem=>2],'2','0');while($worker->runOne()){}
$db->execute('UPDATE partial_shipments SET created_at=DATE_SUB(NOW(),INTERVAL 12 HOUR) WHERE tenant_id=1 AND id=?',[$part2]);
$parts->queue(1,'shipping-fixture',$part2,'partial_shipment_status');while($worker->runOne()){}
$firstObservation=$db->one("SELECT observed_at FROM shipment_delivery_observations WHERE tenant_id=1 AND connection_id=? AND record_kind='partial' AND record_id=?",[$shipAccount,$part2]);
check($firstObservation!==null,'first partial delivery observation recorded');
$parts->queue(1,'shipping-fixture',$part2,'partial_shipment_status');while($worker->runOne()){}
check($db->one("SELECT observed_at FROM shipment_delivery_observations WHERE tenant_id=1 AND connection_id=? AND record_kind='partial' AND record_id=?",[$shipAccount,$part2])===$firstObservation,'repeat delivery does not change first observation');
check($parts->rows(1,'shipping-fixture')[0]['status']==='delivered','partial shipment lifecycle tracked');
$charges=new \KodPazar\Domain\ShippingCharges($db,$registry);
$chargeDate=date('Y-m-d');
$charges->record($tariffActor,'shipping-fixture','full',(int)$shipment['id'],'40','INV-COST-1',$chargeDate);
$charges->record($tariffActor,'shipping-fixture','partial',$part2,'30','INV-COST-1',$chargeDate);
$charges->record($tariffActor,'shipping-fixture','return',$returnShipment,'20','INV-COST-1',$chargeDate);
$charges->record($tariffActor,'shipping-fixture','return',$returnShipment,'20.00','INV-COST-1',$chargeDate);
check(count($charges->rows(1,'shipping-fixture'))===3,'one cost per confirmed package; repeat idempotent');
try{$charges->record($tariffActor,'shipping-fixture','return',$returnShipment,'21','INV-COST-1',$chargeDate);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'conflicting cost overwrite rejected');
try{$charges->record(['role'=>'staff','tenant_id'=>1,'id'=>$staff],'shipping-fixture','full',(int)$shipment['id'],'1','INV-X',$chargeDate);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied,'staff cost record denied');
check($charges->summary(2,'2000-01-01','2099-01-01')===[],'charge report tenant isolated');
check($charges->summary(1,'2000-01-01','2000-01-02')===[],'charge report billed date isolated');
$shippingReport=new \KodPazar\Domain\ShippingReport($db,$registry);
$shippingStart=date('Y-m-d H:i:s',strtotime('-1 day'));$shippingEnd=date('Y-m-d H:i:s',strtotime('+1 day'));
$shipSummary=$shippingReport->read(1,$shippingStart,$shippingEnd);
check(count($shipSummary['accounts'])===1,'only active shipping account reported');
$shipStats=$shipSummary['accounts'][0];
check(count($shipSummary['charges'])===3&&(float)array_sum(array_column($shipSummary['charges'],'gross_amount'))===90.0,'documented costs separate by package kind');
check((int)$shipStats['packages']===4&&(int)$shipStats['full_packages']===2&&(int)$shipStats['partial_packages']===2,'shipping report counts full and partial packages separately');
check((int)$shipStats['delivered']===1&&(int)$shipStats['unsuccessful']===1&&(int)$shipStats['unresolved']===2&&$shipStats['delivered_percent']===25.0,'shipping report status breakdown');
check(count($shipSummary['return_accounts'])===1,'return shipping account reported separately');
$returnStats=$shipSummary['return_accounts'][0];
check((int)$returnStats['packages']===1&&(int)$returnStats['delivered']===1&&(int)$returnStats['unsuccessful']===0&&(int)$returnStats['unresolved']===0&&$returnStats['delivered_percent']===100.0,'return shipping delivery ratio independent of outbound packages');
check($shipStats['timed_packages']===1&&abs($shipStats['average_hours']-12)<0.1,'partial delivery observed time');
check($returnStats['timed_packages']===1&&abs($returnStats['average_hours']-6)<0.1,'return delivery observed time');
$unknown=$db->transaction(function()use($db,$shipAccount,$shipment){
    // Existing delivered rows without an observation are not fabricated by a repeated delivered status.
    $db->execute("UPDATE shipments SET status='delivered' WHERE tenant_id=1 AND id=?",[$shipment['id']]);
    (new \KodPazar\Domain\DeliveryObservations($db))->record('full',1,$shipAccount,(int)$shipment['id'],'delivered','delivered');
    $n=$db->one("SELECT COUNT(*) n FROM shipment_delivery_observations WHERE tenant_id=1 AND connection_id=? AND record_kind='full' AND record_id=?",[$shipAccount,$shipment['id']]);
    $db->execute("UPDATE shipments SET status='in_transit' WHERE tenant_id=1 AND id=?",[$shipment['id']]);
    return (int)$n['n'];
});
check($unknown===0,'historical delivered status not fabricated');
check($shippingReport->read(2,$shippingStart,$shippingEnd)['return_accounts']===[],'return shipping report tenant isolated');
check($shippingReport->read(1,'2000-01-01','2000-01-02')['return_accounts']===[],'return shipping creation date boundary');
$shippingPeriod=new \KodPazar\Domain\ReportPeriod($shippingStart,$shippingEnd,2);
$shippingDetails=(new \KodPazar\Domain\ReportDetails($db,$registry))->read(1,$shippingPeriod);
$shippingExport=\KodPazar\Domain\ReportExport::rows($shippingPeriod,$shippingDetails);
check(in_array(['Etkin kargo bağlantılarının iade gönderileri'],$shippingExport,true),'return shipping section exported');
check(in_array(['Belgelenmiş paket maliyetleri'],$shippingExport,true),'documented charges exported separately');
check(in_array(['Normal gönderilerde gözlenen teslim süresi'],$shippingExport,true)&&in_array(['İade gönderilerinde gözlenen teslim süresi'],$shippingExport,true),'delivery timing exported separately');
check($shippingReport->read(2,$shippingStart,$shippingEnd)['accounts']===[],'shipping report tenant isolated');
check($shippingReport->read(1,'2000-01-01','2000-01-02')['accounts']===[],'shipping report creation date boundary');
$chargeKey=[$tariffActor,'shipping-fixture',$shipAccount,'return',$returnShipment];
$corrected=['gross_amount'=>'25','invoice_reference'=>'INV-COST-2','billed_on'=>$chargeDate];
$charges->revise(...array_merge($chargeKey,[0,'correct','entry_error',$corrected]));
$history=$charges->history(1,'shipping-fixture',$shipAccount,'return',$returnShipment);
check(count($history)===2&&$history[0]['gross_amount']==='25.00'&&$history[1]['gross_amount']==='20.00','charge correction preserves original');
$revision=(int)$history[0]['id'];
$charges->revise(...array_merge($chargeKey,[$revision,'correct','entry_error',$corrected]));
check(count($charges->history(1,'shipping-fixture',$shipAccount,'return',$returnShipment))===2,'identical correction no-op');
try{$charges->revise(...array_merge($chargeKey,[0,'void','external_cancel',[]]));$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'stale charge revision rejected');
check((float)array_sum(array_column($charges->summary(1,'2000-01-01','2099-01-01'),'gross_amount'))===95.0,'corrected charge counted once');
$charges->revise(...array_merge($chargeKey,[$revision,'void','external_cancel',[]]));
$history=$charges->history(1,'shipping-fixture',$shipAccount,'return',$returnShipment);
check(count($history)===3&&$history[0]['action']==='void','charge void retains history');
check((float)array_sum(array_column($charges->summary(1,'2000-01-01','2099-01-01'),'gross_amount'))===70.0,'void excluded from summary');
try{$charges->record($tariffActor,'shipping-fixture','return',$returnShipment,'20','INV-COST-1',$chargeDate);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'initial cost cannot bypass revision workflow');
$charges->revise(...array_merge($chargeKey,[(int)$history[0]['id'],'correct','replacement',$corrected]));
check((float)array_sum(array_column($charges->summary(1,'2000-01-01','2099-01-01'),'gross_amount'))===95.0,'revalidated charge included once');
try{$charges->history(2,'shipping-fixture',$shipAccount,'return',$returnShipment);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'charge history tenant isolated');
try{$charges->revise(['id'=>$staff,'tenant_id'=>1,'role'=>'staff'],'shipping-fixture',$shipAccount,'return',$returnShipment,0,'void','external_cancel',[]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied,'staff cannot revise charges');
$settings->toggle(1,'shipping-fixture',$shipAccount,false);
check($shippingReport->read(1,$shippingStart,$shippingEnd)['accounts']===[],'disabled shipping account hidden from report');
check($shippingReport->read(1,$shippingStart,$shippingEnd)['return_accounts']===[],'disabled return shipping account hidden');
check($tariffs->compare(1,'1')===[]&&$tariffs->bands(1,'shipping-fixture')===[],'disabled account tariffs hidden');
check($charges->summary(1,'2000-01-01','2099-01-01')===[]&&$charges->rows(1,'shipping-fixture')===[],'disabled account documented costs hidden');
$manager->change('shipping-fixture','deactivate');
$manager->change('shipping-fixture','uninstall');
$taxZip=$storage.'/tax-fixture.zip';$z=new ZipArchive();$z->open($taxZip,ZipArchive::CREATE);
$z->addFromString('manifest.json',json_encode(['id'=>'tax-fixture','name'=>'Tax lookup fixture','type'=>'invoice','version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0','entrypoint'=>'adapter.php','capabilities'=>['taxpayer_lookup','create_document','import_documents','dispute_document','document_exchange_status','create_return_document'],'fields'=>[],'auto_pagination'=>['import_documents']]));
$z->addFromString('adapter.php','<?php return new class implements \\KodPazar\\Modules\\Adapter { public function execute(string $operation,array $credentials,array $payload,string $idempotencyKey):array { if($operation==="taxpayer_lookup")return ["status"=>"completed","taxpayer_status"=>"registered","reference"=>"verified-fixture"]; if($operation==="import_documents"){if(isset($payload["_core_root"])||isset($payload["_core_seen"]))throw new RuntimeException("Internal pagination data leaked"); $cursor=$payload["cursor"]??""; if($cursor==="worker-root"||$cursor==="worker-next")return ["status"=>"completed","records"=>[["external_id"=>$cursor,"document_number"=>$cursor,"kind"=>"e_invoice","issued_on"=>"2026-01-02","gross_amount"=>"20.00","currency"=>"TRY","artifacts"=>["ubl"=>base64_encode("<Invoice/>")]]],"next_cursor"=>$cursor==="worker-root"?"worker-next":""];throw new RuntimeException("Unexpected cursor");} return ["status"=>"completed","external_id"=>"document-fixture"]; }};');
$z->close();$manager->install($taxZip,base64_encode(sodium_crypto_sign_detached(file_get_contents($taxZip),sodium_crypto_sign_secretkey($pair))));
$manager->change('tax-fixture','activate');
if($mode==='saas')$db->execute("INSERT INTO plan_modules(plan_id,module_id) VALUES(1,'tax-fixture')");
$registry->toggle(1,'tax-fixture',true);
$registry->addConnection(1,'tax-fixture','Tax account',[]);
$taxAccount=(int)$registry->connections(1,'invoice')[0]['id'];
$rules->save(1,'manual',$taxAccount,'invoice_auto',true);
$taxOrder=$orders->recordMany(1,'manual','TAX-AUTO-1',[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>1,'price'=>'20']],['customer_name'=>'Tax fixture','tax_number'=>'1234567890','billing_address'=>'Billing fixture'],'paid');
check(!$db->one('SELECT id FROM documents WHERE tenant_id=1 AND order_id=?',[$taxOrder]),'invoice not created before taxpayer confirmation');
while($worker->runOne()){}
check($db->one('SELECT kind,status FROM documents WHERE tenant_id=1 AND order_id=?',[$taxOrder])===['kind'=>'e_invoice','status'=>'completed'],'verified taxpayer result queues selected invoice type');
$rules->save(1,'manual',$taxAccount,'invoice_auto',false);
$incomingService=new \KodPazar\Domain\IncomingDocuments($db,$registry);
$incomingJob=['tenant_id'=>1,'connection_id'=>$taxAccount,'operation'=>'import_documents'];
$incomingResult=['status'=>'completed','records'=>[['external_id'=>'INCOMING-1','document_number'=>'INCOMING-2026-1','kind'=>'e_invoice','issued_on'=>'2026-01-02','gross_amount'=>'20.00','currency'=>'TRY','artifacts'=>['ubl'=>base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>')]]]];
$db->transaction(fn()=>$incomingService->stage($incomingJob,$incomingResult));
$db->transaction(fn()=>$incomingService->stage($incomingJob,$incomingResult));
$incomingRows=$incomingService->rows(1,'tax-fixture');
check(count($incomingRows)===1,'incoming document archive idempotent');
$badIncoming=$incomingResult;$badIncoming['records'][0]['gross_amount']='21';
try{$db->transaction(fn()=>$incomingService->stage($incomingJob,$badIncoming));$denied=false;}catch(RuntimeException $e){$denied=true;}
check($denied,'changed incoming document requires review');
$documentExchange=new \KodPazar\Domain\DocumentExchange($db,$registry);
$documentActor=['id'=>(int)$tariffActor['id'],'tenant_id'=>1,'role'=>'owner'];
$exchangeJob=$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'dispute_document',(int)$incomingRows[0]['id'],'Fixture objection');
$exchangeJobRow=$db->one('SELECT * FROM jobs WHERE id=?',[$exchangeJob]);
$exchangePayload=$documentExchange->payload($exchangeJobRow,json_decode($exchangeJobRow['payload'],true));
$db->transaction(fn()=>$documentExchange->apply($exchangeJobRow,$exchangePayload,['status'=>'pending','reference'=>'DISPUTE-1']));
$db->execute("UPDATE jobs SET status='done' WHERE id=?",[$exchangeJob]);
$exchangeRows=$documentExchange->rows(1,'tax-fixture');
check($exchangeRows[0]['state']==='pending','provider pending objection remains pending');
$poll=$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'document_exchange_status',(int)$exchangeRows[0]['id']);
$pollJob=$db->one('SELECT * FROM jobs WHERE id=?',[$poll]);$pollPayload=$documentExchange->payload($pollJob,json_decode($pollJob['payload'],true));
$db->transaction(fn()=>$documentExchange->apply($pollJob,$pollPayload,['status'=>'completed','reference'=>'DISPUTE-1']));
$db->execute("UPDATE jobs SET status='done' WHERE id=?",[$poll]);
check($documentExchange->rows(1,'tax-fixture')[0]['state']==='completed','provider confirms objection outcome');
// Continuation uses the original authorization snapshot and is bounded.
$pageRoot=$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'import_documents');
$pageJob=$db->one('SELECT * FROM jobs WHERE id=?',[$pageRoot]);
$pageManifest=['auto_pagination'=>['import_documents']];
$pager=new \KodPazar\Modules\ImportPagination($db);
$db->transaction(fn()=>$pager->advance($pageJob,['status'=>'completed','records'=>[],'next_cursor'=>'page-2'],$pageManifest));
$db->transaction(fn()=>$pager->advance($pageJob,['status'=>'completed','records'=>[],'next_cursor'=>'page-2'],$pageManifest));
$pages=$db->all("SELECT * FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='import_documents' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.cursor'))='page-2'",[$taxAccount]);
check(count($pages)===1,'continuation deduplicated');
$pageChild=$pages[0];
check($db->one('SELECT actor_revision FROM module_job_grants WHERE job_id=?',[$pageChild['id']])===$db->one('SELECT actor_revision FROM module_job_grants WHERE job_id=?',[$pageRoot]),'continuation inherits exact authorization revision');
try{$db->transaction(fn()=>$pager->advance($pageChild,['status'=>'completed','records'=>[],'next_cursor'=>'page-2'],$pageManifest));$denied=false;}catch(RuntimeException $e){$denied=true;}
check($denied,'cursor loop rejected');
$manualPage=$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'import_documents');
$manualJob=$db->one('SELECT * FROM jobs WHERE id=?',[$manualPage]);
$db->transaction(fn()=>$pager->advance($manualJob,['status'=>'completed','records'=>[],'next_cursor'=>'manual-resume'],[]));
$manualResult=json_decode($db->one('SELECT result_json FROM job_results WHERE job_id=?',[$manualPage])['result_json'],true,32,JSON_THROW_ON_ERROR);
check($manualResult['Sonraki sayfa']==='manual-resume'&&!$db->one("SELECT id FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='import_documents' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.cursor'))='manual-resume'",[$taxAccount]),'manual document pagination retains cursor without auto enqueue');
$db->execute("UPDATE jobs SET status='done' WHERE id=?",[$manualPage]);
$limitPage=$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'import_documents',0,'','limit-current');
$limitJob=$db->one('SELECT * FROM jobs WHERE id=?',[$limitPage]);
$limitPayload=json_decode($limitJob['payload'],true,32,JSON_THROW_ON_ERROR);
$limitPayload['_core_seen']=array_map(static fn($i)=>hash('sha256','prior-'.$i),range(1,499));
$limitJob['payload']=json_encode($limitPayload,JSON_THROW_ON_ERROR);
$db->transaction(fn()=>$pager->advance($limitJob,['status'=>'completed','records'=>[],'next_cursor'=>'limit-resume'],$pageManifest));
$limitResult=json_decode($db->one('SELECT result_json FROM job_results WHERE job_id=?',[$limitPage])['result_json'],true,32,JSON_THROW_ON_ERROR);
check($limitResult['Sonraki sayfa']==='limit-resume'&&!$db->one("SELECT id FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='import_documents' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.cursor'))='limit-resume'",[$taxAccount]),'document page limit retains resumable cursor without auto enqueue');
$db->execute("UPDATE jobs SET status='done' WHERE id=?",[$limitPage]);
$db->execute("UPDATE jobs SET status='done' WHERE id IN (?,?)",[$pageRoot,$pageChild['id']]);
// A completed return document must reconcile the already confirmed refund atomically.
$db->pdo->beginTransaction();
try{
$taxItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=?',[$taxOrder])['id'];
$taxReturn=$returnService->record(1,$taxOrder,$taxItem,1,false,'provider-return-reference');
$returnDocJob=$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'create_return_document',$taxReturn);
$db->execute("UPDATE jobs SET status='review' WHERE id=?",[$returnDocJob]);
(new \KodPazar\Modules\JobReview($db,$registry))->resolve(1,'tax-fixture',$returnDocJob,$documentActor,'not_applied','Verified fixture no document');
$priorReturnDocJob=$returnDocJob;
$returnDocJob=$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'create_return_document',$taxReturn);
check($returnDocJob!==$priorReturnDocJob&&$db->one('SELECT status FROM jobs WHERE id=?',[$priorReturnDocJob])['status']==='resolved','verified not-applied document can be explicitly requeued, preserving old job');
$returnDocRow=$db->one('SELECT * FROM jobs WHERE id=?',[$returnDocJob]);
$returnDocPayload=$documentExchange->payload($returnDocRow,json_decode($returnDocRow['payload'],true));
$returnDocResult=['status'=>'completed','reference'=>'RETURN-DOC-1','artifacts'=>['ubl'=>base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>')],'return_document'=>['document_number'=>'RETURN-2026-1','original_document_number'=>'ORIGINAL-2026-1','original_reference'=>$returnDocPayload['return']['original_document'],'issued_on'=>date('Y-m-d'),'gross_amount'=>'0.01','currency'=>'TRY']];
try{$db->transaction(fn()=>$documentExchange->apply($returnDocRow,$returnDocPayload,$returnDocResult));$denied=false;}catch(RuntimeException $e){$denied=true;}
check($denied&&!$db->one('SELECT return_id FROM return_invoice_refs WHERE return_id=?',[$taxReturn]),'mismatched return invoice rolls back reconciliation');
$returnDocResult['return_document']['gross_amount']=$db->one('SELECT refund_amount FROM order_returns WHERE id=?',[$taxReturn])['refund_amount'];
$db->transaction(fn()=>$documentExchange->apply($returnDocRow,$returnDocPayload,$returnDocResult));
$db->execute("UPDATE jobs SET status='done' WHERE id=?",[$returnDocJob]);
check($db->one('SELECT invoice_number FROM return_invoice_refs WHERE return_id=?',[$taxReturn])['invoice_number']==='RETURN-2026-1','verified provider invoice linked to existing refund');
check((int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$taxOrder])['n']===1,'provider invoice reconciliation never creates another refund');
}finally{$db->pdo->rollBack();}
$workerRoot=$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'import_documents',0,'','worker-root');
while($worker->runOne()){}
check($db->one('SELECT status FROM jobs WHERE id=?',[$workerRoot])['status']==='done','worker stages first incoming page');
$workerNext=$db->one("SELECT id,status FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='import_documents' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.cursor'))='worker-next'",[$taxAccount]);
check($workerNext&&$workerNext['status']==='done','worker stages authorized continuation');
check((int)$db->one("SELECT COUNT(*) n FROM incoming_documents WHERE tenant_id=1 AND connection_id=? AND external_id IN ('worker-root','worker-next')",[$taxAccount])['n']===2,'both incoming pages archived through worker');
$rootPageResult=json_decode($db->one('SELECT result_json FROM job_results WHERE job_id=?',[$workerRoot])['result_json'],true,32,JSON_THROW_ON_ERROR);
$nextPageResult=json_decode($db->one('SELECT result_json FROM job_results WHERE job_id=?',[$workerNext['id']])['result_json'],true,32,JSON_THROW_ON_ERROR);
check($rootPageResult['Sonraki sayfa']==='worker-next'&&$nextPageResult['Sonraki sayfa']===''&&$rootPageResult['Kayıt sayısı']===1&&$nextPageResult['Kayıt sayısı']===1,'actual worker records confirmed document pagination results');
check($db->one('SELECT actor_revision FROM module_job_grants WHERE job_id=?',[$workerNext['id']])===$db->one('SELECT actor_revision FROM module_job_grants WHERE job_id=?',[$workerRoot]),'worker continuation retains grant');
try{$documentExchange->queue($documentActor,'tax-fixture',$taxAccount,'import_documents',0,'',"bad\ncursor");$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
check($denied,'invalid incoming cursor rejected before enqueue');
$settings->toggle(1,'tax-fixture',$taxAccount,false);
$manager->change('tax-fixture','deactivate');$manager->change('tax-fixture','uninstall');

if($mode==='saas'){
    $limits=new \KodPazar\Core\PlanLimits($db);
    $limits->save(1,['staff'=>'1','warehouses'=>'2','variants'=>'1','api_tokens'=>'0']);
    try{$cat->addVariant(1,$local,['sku'=>'LIMIT','price'=>'1','attributes'=>'{}']);$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'variant plan limit enforced');
    try{$tokens->issue(1,'Blocked',['products.read']);$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'API token plan limit enforced');
    $limits->save(1,[]);
    $db->execute('UPDATE plans SET monthly_price=100 WHERE id=1');
    $terms=new \KodPazar\Domain\PlanTerms($db);$terms->save(1,'1000.00');
    $annual=$billing->request(1,1,'',12);check($billing->rows(1)[0]['amount']==='1000.00'&&(int)$billing->rows(1)[0]['months']===12,'annual quoted price and period');
    $terms->save(1,'1200.00');$billing->confirm($annual,'annual-fixture');check($db->one('SELECT ends_at>DATE_ADD(NOW(),INTERVAL 11 MONTH) ok FROM subscriptions WHERE tenant_id=1')['ok']==1,'annual subscription extension uses quote period');
    $coupons=new \KodPazar\Domain\Coupons($db);
    $coupons->create('TEST25',25,1,null);
    $couponPayment=$billing->request(1,1,'TEST25');
    check($db->one('SELECT amount FROM subscription_payments WHERE id=?',[$couponPayment])['amount']==='75.00','coupon discount calculated');
    try{$billing->request(2,1,'TEST25');$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'reserved coupon limit prevents reuse');
    $billing->cancel(1,$couponPayment);
    $otherPayment=$billing->request(2,1,'TEST25');
    check($db->one('SELECT amount FROM subscription_payments WHERE id=?',[$otherPayment])['amount']==='75.00','cancelled payment releases coupon capacity');
    $key=bin2hex(random_bytes(32));$gateway=new \KodPazar\Domain\BillingWebhook($db,$key);$timestamp=(string)time();
    $data=['event_id'=>'fixture-event','payment_id'=>$otherPayment,'plan_id'=>1,'months'=>1,'reference'=>'test-remote','currency'=>'TRY','status'=>'paid','amount'=>'75.00'];
    $body=json_encode($data);
    try{$gateway->receive($timestamp,str_repeat('0',64),$body);$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'billing webhook rejects wrong signature');
    $data['amount']='74.00';$wrong=json_encode($data);
    try{$gateway->receive($timestamp,hash_hmac('sha256',$timestamp.'.'.$wrong,hex2bin($key)),$wrong);$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'billing webhook rejects wrong amount');
    $signature=hash_hmac('sha256',$timestamp.'.'.$body,hex2bin($key));
    $gateway->receive($timestamp,$signature,$body);
    $expiry=$db->one('SELECT ends_at FROM subscriptions WHERE tenant_id=2')['ends_at'];
    $gateway->receive($timestamp,$signature,$body);
    check($expiry===$db->one('SELECT ends_at FROM subscriptions WHERE tenant_id=2')['ends_at'],'signed payment webhook renews exactly once');
    $pdf=$storage.'/invoice-fixture.pdf';file_put_contents($pdf,"%PDF-1.4\n% fixture format marker\n%%EOF");
    $invoices=new \KodPazar\Domain\SubscriptionInvoices($db);
    $invoices->attach($otherPayment,'TEST-INVOICE','2026-01-01',$pdf);
    $invoiceId=(int)$billing->rows(2)[0]['invoice_id'];
    check($invoices->read(2,$invoiceId)['pdf']===file_get_contents($pdf),'confirmed payment invoice archived');
    try{$invoices->read(1,$invoiceId);$denied=false;}catch(Throwable $e){$denied=true;}
    check($denied,'subscription invoice tenant isolated');
}

$state=new \KodPazar\Modules\ModuleState($db,$config['key']);
$db->transaction(fn()=>$state->save(1,(int)$targets[0],1,['cursor'=>'secret-cursor']));
check($state->read(1,(int)$targets[0],1)===['cursor'=>'secret-cursor'],'module state round trip');
check($state->read(2,(int)$targets[0],1)===[],'module state tenant isolated');
check(!str_contains($db->one('SELECT encrypted_state FROM module_state WHERE tenant_id=1 AND connection_id=?',[$targets[0]])['encrypted_state'],'secret-cursor'),'module state encrypted');

$events=new \KodPazar\Domain\Events($db);
$manifest=json_decode($db->one("SELECT manifest FROM modules WHERE id='fixture-module'")['manifest'],true);
$manifest['capabilities'][]='domain_event';$manifest['events']=['stock.changed'];
$db->execute("UPDATE modules SET manifest=? WHERE id='fixture-module'",[json_encode(\KodPazar\Modules\Manifest::validate($manifest))]);
$activeAccounts=$registry->connections(1,'marketplace');
$eventId=$db->transaction(fn()=>$events->emit(1,'stock.changed',['variant_id'=>$v,'quantity'=>7]));
check((int)$db->one('SELECT COUNT(*) n FROM jobs WHERE tenant_id=1 AND operation=? AND JSON_UNQUOTE(JSON_EXTRACT(payload,\'$.event_id\'))=?',['domain_event',(string)$eventId])['n']===count($activeAccounts),'event deliveries scoped to subscribed active connections');
$beforeEvents=(int)$db->one('SELECT COUNT(*) n FROM domain_events')['n'];
try{$db->transaction(function()use($events,$v){$events->emit(1,'stock.changed',['variant_id'=>$v]);throw new RuntimeException('rollback');});}catch(RuntimeException $e){}
check((int)$db->one('SELECT COUNT(*) n FROM domain_events')['n']===$beforeEvents,'event rolls back with mutation');
while($worker->runOne()){}
check((int)$db->one("SELECT COUNT(*) n FROM jobs WHERE operation='domain_event' AND status='done'")['n']===count($activeAccounts),'event adapter deliveries completed');
$review=new \KodPazar\Modules\JobReview($db,$registry);
$db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,status,dedupe_key) VALUES(1,?,'test_connection','{}','review',?)",[(int)$targets[0],hash('sha256','review-fixture')]);
$reviewId=$db->id();
$reviewUser=['id'=>$userId,'tenant_id'=>1,'role'=>'owner'];
try{$review->resolve(2,'fixture-module',$reviewId,$reviewUser,'retry','fixture');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'foreign job review denied');
$review->resolve(1,'fixture-module',$reviewId,$reviewUser,'retry','fixture provider query');
check($db->one('SELECT status FROM jobs WHERE id=?',[$reviewId])['status']==='queued','read-only review can retry');
$db->execute("UPDATE jobs SET status='review',operation='create_document' WHERE id=?",[$reviewId]);
try{$review->resolve(1,'fixture-module',$reviewId,$reviewUser,'retry','fixture');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'ambiguous document retry denied');
check(count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'job.review.retry']))===1,'review audit searchable');
check(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'job.review.retry'])===[],'audit search tenant isolated');
check(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'job_review.retry'])===[],'audit search underscore treated literally');
check(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'job%retry'])===[],'audit search percent treated literally');

$db->execute('DELETE FROM jobs WHERE id=?',[$reviewId]);
$manifest=json_decode($db->one("SELECT manifest FROM modules WHERE id='fixture-module'")['manifest'],true);
$manifest['pages']=[['id'=>'lookup','label'=>'Lookup page','actions'=>['lookup_remote'],'reports'=>['published_count']]];
$db->execute("UPDATE modules SET manifest=? WHERE id='fixture-module'",[json_encode(\KodPazar\Modules\Manifest::validate($manifest))]);
$pages=new \KodPazar\Modules\Pages($db,$registry);
check(count($pages->page(1,'fixture-module','lookup')['actions'])===1,'manifest module page builds validated actions');
try{$pages->page(2,'fixture-module','lookup');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'module page tenant authorization');
$pageAccess=new \KodPazar\Core\StaffModulePages($db,$registry);
$pageActor=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE tenant_id=1 AND role='owner' LIMIT 1");
if(!$pageActor){$accountCredentials->createOwner(1,'page-owner@example.invalid','PageOwnerPassword123!');$pageActor=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE email='page-owner@example.invalid'");}
$pageAccess->save($pageActor,$staff,'fixture-module','read');
$pageUser=['role'=>'staff','module_pages'=>$pageAccess->grants(1,$staff)];
check(\KodPazar\Core\Permissions::allows($pageUser,'module-page:fixture-module:lookup')&&!\KodPazar\Core\Permissions::allows($pageUser,'module-page:fixture-module:lookup',true),'staff read-only page access');
$pageAccess->save($pageActor,$staff,'fixture-module','execute');
$pageUser['module_pages']=$pageAccess->grants(1,$staff);
check(\KodPazar\Core\Permissions::allows($pageUser,'module-page:fixture-module:lookup',true)&&!\KodPazar\Core\Permissions::allows($pageUser,'integration:fixture-module',true),'page execution does not grant credentials access');
$foreignStaff=(int)$db->one("SELECT id FROM account_identities WHERE email='other@example.invalid'")['id'];
try{$pageAccess->save($pageActor,$foreignStaff,'fixture-module','read');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'foreign staff grant rejected');
$pageScope=new \KodPazar\Core\ModulePageScope($db,$registry);
$pageScope->save($pageActor,$staff,'fixture-module',true,[(int)$targets[0]],['lookup_remote']);
$scoped=$pages->page(1,'fixture-module','lookup',$pageScope->read(1,$staff,'fixture-module'));
check(array_map('intval',array_column($scoped['connections'],'id'))===[(int)$targets[0]],'module page scoped connection');
check(array_column($scoped['actions'],'operation')===['lookup_remote'],'module page scoped operation');
$pageScope->save($pageActor,$staff,'fixture-module',true,[(int)$targets[0]],['lookup_remote'],[]);
try{$pages->page(1,'fixture-module','lookup',$pageScope->read(1,$staff,'fixture-module'));$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied,'empty page allowlist denies direct domain access');
try{$pageScope->save($pageActor,$staff,'fixture-module',true,[],[],['unknown-page']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'unknown page cannot be granted');
$pageScope->save($pageActor,$staff,'fixture-module',true,[(int)$targets[0]],['lookup_remote'],['lookup']);
check($pageScope->pageRestrictions(1,$staff)===['fixture-module'=>['lookup']],'explicit page restriction stored');
check(count($pages->page(1,'fixture-module','lookup',$pageScope->read(1,$staff,'fixture-module'))['actions'])===1,'selected page remains accessible');
$pageScope->save($pageActor,$staff,'fixture-module',true,[],[]);
$scoped=$pages->page(1,'fixture-module','lookup',$pageScope->read(1,$staff,'fixture-module'));
check($scoped['connections']===[]&&$scoped['actions']===[]&&$scoped['cards'][0]['value']===null,'empty scope denies connections operations and metrics');
try{$pageScope->save($pageActor,$staff,'fixture-module',true,[2147483647],[]);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'scope rejects unauthorized connection');
$pageAccess->save($pageActor,$staff,'fixture-module','none');
check($pageScope->read(1,$staff,'fixture-module')===null,'revocation removes scope');
check($pageAccess->grants(1,$staff)===[],'page access revoked');

$schedule=new \KodPazar\Modules\Schedules($db,$registry);
$schedule->save(1,'fixture-module',(int)$targets[0],'test_connection',5,true);
$db->execute('UPDATE module_schedules SET next_run=DATE_SUB(NOW(),INTERVAL 1 MINUTE)');
check($schedule->tick()===1&&$schedule->tick()===0,'due schedule enqueues once');
while($worker->runOne()){}
$settlementOrder=$orders->record(1,'connection:'.$targets[0],'SETTLEMENT-FIXTURE',$v,1,1,'20');
$settlements=new \KodPazar\Domain\Settlements($db,$registry);
$settlement=$settlements->create(1,$settlementOrder,'settle-fixture','18','2026-01-01','Fixture');
$receipts=new \KodPazar\Domain\SettlementReceipts($db,$registry);
$receipt=$receipts->add(1,$settlement,'receipt-a','7.50','2026-01-02');
check($receipt===$receipts->add(1,$settlement,'receipt-a','7.50','2026-01-02'),'partial settlement receipt idempotent');
$receipts->add(1,$settlement,'receipt-b','10.00','2026-01-03');
try{$settlements->confirm(1,$settlement,'18','2026-01-03');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'partial receipts prevent duplicate full payment');
$receipts->close(1,$settlement);
check($db->one('SELECT paid_amount FROM settlement_records WHERE id=?',[$settlement])['paid_amount']==='17.50','settlement closes on actual receipt sum');
$breakdown=new \KodPazar\Domain\FinanceBreakdown($db,$registry);
check(count($breakdown->stores(1,'2000-01-01','2099-01-01'))===1,'active store report only');
$db->pdo->beginTransaction();
$precisionXlsx=$storage.'/financial-precision.xlsx';
try{
    // Disposable historical reporting rows: every amount respects the existing DECIMAL(14,2) bound.
    // No inventory or provider operation is simulated; the entire fixture is rolled back below.
    for($i=0;$i<101;$i++){
        $db->execute("INSERT INTO orders(tenant_id,source,external_id,status,total,created_at) VALUES(1,?,?,'paid','999999999999.99','2001-06-01 12:00:00')",['connection:'.$targets[0],'B05-PRECISION-'.$i]);
        $precisionOrder=$db->id();
        $db->execute("INSERT INTO order_details(tenant_id,order_id,billing_address,shipping_address,paid_at) VALUES(1,?,'','','2001-06-01 12:00:00')",[$precisionOrder]);
        $db->execute("INSERT INTO order_items(tenant_id,order_id,variant_id,quantity,unit_price) VALUES(1,?,?,1,'999999999999.99')",[$precisionOrder,$v]);
        $precisionItem=$db->id();
        $db->execute('INSERT INTO order_line_details(item_id,tenant_id,order_id,warehouse_id,unit_cost,vat_rate,vat_total) VALUES(?,1,?,1,0,0,0)',[$precisionItem,$precisionOrder]);
        $db->execute('INSERT INTO order_line_adjustments(item_id,tenant_id,order_id,discount,commission,shipping_cost,other_cost) VALUES(?,1,?,0,0,0,0)',[$precisionItem,$precisionOrder]);
    }
    $precisionReport=$breakdown->stores(1,'2001-06-01','2001-06-02');
    check(count($precisionReport)===1&&(int)$precisionReport[0]['orders']===101&&$precisionReport[0]['gross']==='100999999999998.99'&&$precisionReport[0]['contribution']==='100999999999998.99','B05 store contribution preserves large DECIMAL aggregate exactly');
    $financialReports=new \KodPazar\Domain\FinancialReports($db);
    ob_start();$financialReports->exportXlsx(1,'2001-06-01','2001-06-02');$precisionBytes=ob_get_clean();
    file_put_contents($precisionXlsx,$precisionBytes);
    $precisionRows=\KodPazar\Domain\Xlsx::read($precisionXlsx);
    check(in_array(['2001-06-01','100999999999998.99','101'],$precisionRows,true)&&in_array(['contribution','100999999999998.99'],$precisionRows,true),'B05 real summary XLSX preserves large daily and contribution totals');
    $precisionScope=['mode'=>'combined','ids'=>[1],'store_ids'=>[(int)$targets[0]],'local_orders'=>false];
    $precisionPeriod=\KodPazar\Domain\ReportPeriod::fromQuery(['from'=>'2001-06-01','to'=>'2001-06-01']);
    $scopedFinance=new \KodPazar\Domain\ScopedFinancialReport($db);
    ob_start();$scopedFinance->export(1,$precisionScope,$precisionPeriod,'xlsx');$precisionBytes=ob_get_clean();
    file_put_contents($precisionXlsx,$precisionBytes);$precisionRows=\KodPazar\Domain\Xlsx::read($precisionXlsx);
    check(count($precisionRows)===2&&$precisionRows[1][2]==='100999999999998.99'&&$precisionRows[1][9]==='100999999999998.99','B05 real scoped financial XLSX preserves large permitted totals');
    $scopedOrders=new \KodPazar\Domain\ScopedOrders($db);
    ob_start();$scopedOrders->exportReport(1,$precisionScope,$precisionPeriod,'csv');$precisionCsv=ob_get_clean();
    check(str_contains($precisionCsv,'2001-06-01;101;100999999999998.99'),'B05 real scoped sales CSV preserves every cent');
    $deniedPrecisionScope=$precisionScope;$deniedPrecisionScope['ids']=[2];
    check($scopedFinance->rows(1,$deniedPrecisionScope,$precisionPeriod)===[]&&$scopedOrders->daily(1,$deniedPrecisionScope,$precisionPeriod)===[],'B05 precision exports retain warehouse scope exclusion');
    check($scopedFinance->rows(2,$precisionScope,$precisionPeriod)===[]&&$scopedOrders->daily(2,$precisionScope,$precisionPeriod)===[],'B05 precision exports retain tenant exclusion');
    $db->execute("INSERT INTO order_returns(tenant_id,order_id,item_id,quantity,refund_amount,vat_adjustment,recovered_cost,restocked,reference,created_at) VALUES(1,?,?,1,'0.01',0,0,0,'B05-PRECISION-RETURN','2001-06-01 13:00:00')",[$precisionOrder,$precisionItem]);
    $precisionReport=$breakdown->stores(1,'2001-06-01','2001-06-02');
    check($precisionReport[0]['refund']==='0.01'&&$precisionReport[0]['contribution']==='100999999999998.98','B05 one-cent return is subtracted exactly from large store total');
    $db->execute("UPDATE order_details SET other_cost='999999999999.99' WHERE tenant_id=1 AND paid_at='2001-06-01 12:00:00'");
    $precisionReport=$breakdown->stores(1,'2001-06-01','2001-06-02');
    check($precisionReport[0]['contribution']==='-0.01','B05 negative store contribution retains the return cent');
    check($financialReports->totals(2,'2001-06-01','2001-06-02')['gross']==='0.00','B05 large finance aggregate remains tenant isolated');
    check($breakdown->stores(1,'2001-06-02','2001-06-03')[0]['gross']==='0.00','B05 store finance preserves exclusive report period');
}finally{
    if(ob_get_level()>0)ob_end_clean();
    if(is_file($precisionXlsx))unlink($precisionXlsx);
    $db->pdo->rollBack();
}
$policy=new \KodPazar\Domain\ChannelPolicies($db,$registry);
$policyActor=(int)$tariffActor['id'];
$policy->savePrice(1,$product,(int)$targets[0],true,['fixed'=>'0','commission'=>'10','margin'=>'20'],$policyActor);
$policy->saveStock(1,$product,(int)$targets[0],[$v=>'2'],$policyActor);
$priceAudits=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.channel_price_rule']);
$capAudits=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.channel_stock_cap']);
check(count($priceAudits)===1&&auditPair(json_decode($priceAudits[0]['changes'],true)['commission'],null,'10.00')&&str_contains($priceAudits[0]['detail'],'connection_id='.$targets[0]),'price rule audit includes old/new and connection');
check(count($capAudits)===1&&auditPair(json_decode($capAudits[0]['changes'],true)['maximum'],null,'2'),'stock cap audit includes old/new');
$policy->savePrice(1,$product,(int)$targets[0],true,['fixed'=>'0.00','commission'=>'10.00','margin'=>'20.00'],$policyActor);
$policy->saveStock(1,$product,(int)$targets[0],[$v=>'2'],$policyActor);
check(count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.channel_price_rule']))===1&&count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.channel_stock_cap']))===1,'identical policies do not duplicate audit');
try{$policy->saveStock(1,$product,(int)$targets[0],[$v=>'3'],2147483647);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&(int)$policy->read(1,$product,(int)$targets[0])['stock_caps'][$v]===2,'invalid actor rolls back cap mutation');
check(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.channel_price_rule'])===[],'policy audit tenant isolated');
$prepared=$policy->apply(1,$product,(int)$targets[0],['variants'=>[['id'=>$v,'available'=>9]],'channel_overrides'=>[]],'publish_product');
check($prepared['variants'][0]['available']===2&&isset($prepared['channel_overrides']['variant_prices'][$v]),'store stock cap and automatic price applied');
$prepared=$policy->apply(1,$product,(int)$targets[0],['variants'=>[['id'=>$v,'available'=>1]],'channel_overrides'=>[]],'sync_stock');
check($prepared['variants'][0]['available']===1,'store cap cannot exceed central availability');
$policy->savePrice(1,$product,(int)$targets[0],false,[]);
$policy->saveStock(1,$product,(int)$targets[0],[$v=>'']);
check(!$policy->read(1,$product,(int)$targets[0])['price_rule'],'persistent rule disabled');
$priceRemoval=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.channel_price_rule'])[0];
$capRemoval=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.channel_stock_cap'])[0];
check(auditPair(json_decode($priceRemoval['changes'],true)['margin'],'20.00',null)&&auditPair(json_decode($capRemoval['changes'],true)['maximum'],'2',null),'policy removal retains original values');
while($worker->runOne()){}
$channels=new \KodPazar\Domain\ChannelRecords($db,$registry);
$channelJob=['id'=>null,'tenant_id'=>1,'connection_id'=>$targets[0],'operation'=>'discover_categories'];
// Use real queued fixture jobs for result FK and record staging.
$manifest=json_decode($db->one("SELECT manifest FROM modules WHERE id='fixture-module'")['manifest'],true);
$manifest['capabilities']=array_values(array_unique(array_merge($manifest['capabilities'],array_keys(\KodPazar\Domain\ChannelRecordData::OPERATIONS),['answer_question'])));
$db->execute("UPDATE modules SET manifest=? WHERE id='fixture-module'",[json_encode(\KodPazar\Modules\Manifest::validate($manifest))]);
$stageRemote=function(string $operation,array $records)use($db,$channels,$targets){
    $id=$channels->queue(1,'fixture-module',(int)$targets[0],$operation);
    $job=$db->one('SELECT * FROM jobs WHERE id=?',[$id]);
    $db->transaction(function()use($db,$channels,$job,$records){$channels->stage($job,['status'=>'completed','records'=>$records]);$db->execute("UPDATE jobs SET status='done' WHERE id=?",[$job['id']]);});
};
$stageRemote('discover_categories',[['external_id'=>'category-fixture','name'=>'Remote category']]);
$categoryRow=$channels->rows(1,'fixture-module')[0];
$localCat=(int)$db->one('SELECT id FROM categories WHERE tenant_id=1 LIMIT 1')['id'];
$applyRemote=new \KodPazar\Domain\ChannelRecordApply($db,$registry);
check($applyRemote->apply(1,'fixture-module',(int)$categoryRow['id'],$localCat)===$localCat,'remote category mapped');
$mapConnection=(int)$targets[0];
$mapping->save(1,'fixture-module',$mapConnection,'category',$localCat,'changed-category');
check($db->one('SELECT local_id FROM channel_records WHERE id=?',[$categoryRow['id']])['local_id']===null,'manual remap clears obsolete discovery link');
$mapping->save(1,'fixture-module',$mapConnection,'category',$localCat,'category-fixture');
check((int)$db->one('SELECT local_id FROM channel_records WHERE id=?',[$categoryRow['id']])['local_id']===$localCat,'manual mapping restores discovery link');
$mappedRow=$db->one("SELECT id FROM mappings WHERE tenant_id=1 AND connection_id=? AND kind='category' AND local_id=?",[$mapConnection,$localCat]);
try{$mapping->remove(2,'fixture-module',$mapConnection,(int)$mappedRow['id']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'foreign mapping deletion rejected');
$mapping->remove(1,'fixture-module',$mapConnection,(int)$mappedRow['id']);
check($db->one('SELECT local_id FROM channel_records WHERE id=?',[$categoryRow['id']])['local_id']===null,'mapping deletion clears discovery link');
$applyRemote->apply(1,'fixture-module',(int)$categoryRow['id'],$localCat);
$stageRemote('discover_categories',[['external_id'=>'category-fixture','name'=>'Updated remote category']]);
check((int)$db->one('SELECT local_id FROM channel_records WHERE id=?',[$categoryRow['id']])['local_id']===$localCat,'refreshed discovery preserves valid mapping');
$stageRemote('import_campaigns',[['external_id'=>'campaign-fixture','name'=>'Campaign','status'=>'active','start'=>'2026-01-01','end'=>'2026-12-31']]);
$stageRemote('import_questions',[['external_id'=>'question-fixture','question'=>'Stock?','status'=>'open']]);
$question=$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='question'");
$answerJob=$channels->answer(1,'fixture-module',(int)$question['id'],'Available',$documentActor);
check((int)$db->one('SELECT actor_id FROM module_job_authorizations WHERE job_id=?',[$answerJob])['actor_id']===(int)$documentActor['id'],'interactive question reply retains owner authorization');
$answerJobRow=$db->one('SELECT * FROM jobs WHERE id=?',[$answerJob]);
$db->transaction(function()use($channels,$answerJobRow,$db){$channels->applyAnswer($answerJobRow,json_decode($answerJobRow['payload'],true),['status'=>'completed','question_status'=>'answered','external_id'=>'question-fixture']);$db->execute("UPDATE jobs SET status='done' WHERE id=?",[$answerJobRow['id']]);});
check(json_decode($db->one('SELECT payload FROM channel_records WHERE id=?',[$question['id']])['payload'],true)['status']==='answered','verified answer recorded');
(new \KodPazar\Domain\WarehouseOperations($db))->countStock(1,$v,1,20);
$remoteReturnOrder=$orders->record(1,'connection:'.$targets[0],'REMOTE-RETURN-FIXTURE',$v,1,1,'20');
$remoteSku=$db->one('SELECT sku FROM variants WHERE id=?',[$v])['sku'];
$stageRemote('import_returns',[['external_id'=>'remote-return-1','order_external_id'=>'REMOTE-RETURN-FIXTURE','sku'=>$remoteSku,'quantity'=>1,'reason'=>'withdrawal','status'=>'requested']]);
$remoteReturn=$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return'");
$localReturn=$applyRemote->apply(1,'fixture-module',(int)$remoteReturn['id']);
$stageRemote('import_returns',[['external_id'=>'remote-return-1','order_external_id'=>'REMOTE-RETURN-FIXTURE','sku'=>$remoteSku,'quantity'=>1,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>'20','refund_reference'=>'test-refund']]);
check($localReturn===$applyRemote->apply(1,'fixture-module',(int)$remoteReturn['id'])&&$db->one('SELECT status FROM return_requests WHERE id=?',[$localReturn])['status']==='requested','remote refund does not imply physical receipt');
$remoteSettleOrder=$orders->record(1,'connection:'.$targets[0],'REMOTE-SETTLEMENT-FIXTURE',$v,1,1,'20');
$stageRemote('import_settlements',[['external_id'=>'remote-settlement-1','order_external_id'=>'REMOTE-SETTLEMENT-FIXTURE','expected_amount'=>'18.00','due_date'=>'2026-01-01','status'=>'settled','receipts'=>[['reference'=>'provider-receipt','amount'=>'17.50','paid_on'=>'2026-01-02']]]]);
$remoteSettlement=$db->one("SELECT id,payload FROM channel_records WHERE tenant_id=1 AND kind='settlement'");
try{$applyRemote->apply(1,'fixture-module',(int)$remoteSettlement['id'],0,'bank-proof',hash('sha256',$remoteSettlement['payload']),$documentActor);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied&&!$db->one('SELECT id FROM settlement_records WHERE tenant_id=1 AND order_id=?',[$remoteSettleOrder]),'inconsistent settled total rejected even with proof');
$stageRemote('import_settlements',[['external_id'=>'remote-settlement-1','order_external_id'=>'REMOTE-SETTLEMENT-FIXTURE','expected_amount'=>'18.00','due_date'=>'2026-01-01','status'=>'settled','receipts'=>[['reference'=>'provider-receipt','amount'=>'18.00','paid_on'=>'2026-01-02']]]]);
$remoteSettlement=$db->one("SELECT id,payload FROM channel_records WHERE tenant_id=1 AND kind='settlement'");
try{$applyRemote->apply(1,'fixture-module',(int)$remoteSettlement['id']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'net discrepancy requires owner proof');
$hash=hash('sha256',$remoteSettlement['payload']);
try{$applyRemote->apply(1,'fixture-module',(int)$remoteSettlement['id'],0,'bank-proof',str_repeat('0',64),$documentActor);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'stale settlement evidence rejected');
$settled=$applyRemote->apply(1,'fixture-module',(int)$remoteSettlement['id'],0,'bank-proof',$hash,$documentActor);
check($settled===$applyRemote->apply(1,'fixture-module',(int)$remoteSettlement['id'],0,'bank-proof',$hash,$documentActor)&&$db->one('SELECT paid_amount FROM settlement_records WHERE id=?',[$settled])['paid_amount']==='18.00','remote settlement reconciliation idempotent');
check((int)$db->one('SELECT COUNT(*) n FROM settlement_receipts WHERE tenant_id=1 AND settlement_id=?',[$settled])['n']===1,'settlement receipt recorded only once');
$manifest=json_decode($db->one("SELECT manifest FROM modules WHERE id='fixture-module'")['manifest'],true);
$manifest['capabilities']=array_values(array_unique(array_merge($manifest['capabilities'],['import_products','import_orders'])));
$db->execute("UPDATE modules SET manifest=? WHERE id='fixture-module'",[json_encode(\KodPazar\Modules\Manifest::validate($manifest))]);
$policies=new \KodPazar\Domain\InboundPolicies($db,$config,$registry);
$policies->save(1,'fixture-module',(int)$targets[0],'product','match',0,$policyActor);
$policies->save(1,'fixture-module',(int)$targets[0],'product','match',0,$policyActor);
$inboundAudits=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.inbound_product_policy']);
check(count($inboundAudits)===1&&auditPair(json_decode($inboundAudits[0]['changes'],true)['policy'],null,'match')&&(int)$inboundAudits[0]['entity_id']===(int)$targets[0],'product import policy audit and no duplicate');
$stageInbound=function(string $operation,array $record)use($db,$inbound,$targets){
    $id=$inbound->queue(1,'fixture-module',(int)$targets[0],$operation==='import_products'?'products':'orders');
    $job=$db->one('SELECT * FROM jobs WHERE id=?',[$id]);
    $db->transaction(function()use($db,$inbound,$job,$record){$inbound->stage($job,['status'=>'completed','records'=>[$record]]);$db->execute("UPDATE jobs SET status='done' WHERE id=?",[$job['id']]);});
};
$stageInbound('import_products',['external_id'=>'auto-missing','sku'=>'AUTO-MISSING','name'=>'Missing','price'=>'8.00']);
$auto=$db->one("SELECT id,status FROM inbound_records WHERE tenant_id=1 AND external_id='auto-missing'");
check($auto['status']==='pending'&&(bool)$db->one('SELECT reason FROM inbound_policy_errors WHERE record_id=?',[$auto['id']]),'unmatched auto product stays in review');
$policies->save(1,'fixture-module',(int)$targets[0],'product','create_or_match',0);
$stageInbound('import_products',['external_id'=>'auto-missing','sku'=>'AUTO-MISSING','name'=>'Created automatically','price'=>'8.00','cost'=>'4.00']);
check($db->one("SELECT status FROM inbound_records WHERE tenant_id=1 AND external_id='auto-missing'")['status']==='applied','explicit product policy applies');
$policies->save(1,'fixture-module',(int)$targets[0],'order','auto',1);
$stageInbound('import_orders',['external_id'=>'auto-order','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>1,'price'=>'20','vat_rate'=>'0']],'details'=>[]]);
check((bool)$db->one("SELECT id FROM orders WHERE tenant_id=1 AND external_id='auto-order'"),'explicit order policy applies');
$stageInbound('import_orders',['external_id'=>'auto-insufficient','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>10000,'price'=>'20','vat_rate'=>'0']],'details'=>[]]);
$insufficient=$db->one("SELECT id,status FROM inbound_records WHERE tenant_id=1 AND external_id='auto-insufficient'");
check($insufficient['status']==='pending'&&(bool)$db->one('SELECT reason FROM inbound_policy_errors WHERE record_id=?',[$insufficient['id']]),'insufficient stock leaves order in review');
check(!$db->one("SELECT id FROM orders WHERE tenant_id=1 AND external_id='auto-insufficient'"),'failed auto import rolls back order');
$policies->save(1,'fixture-module',(int)$targets[0],'order','review',0,$policyActor);
$orderPolicyAudits=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.inbound_order_policy']);
$orderPolicyChange=json_decode($orderPolicyAudits[0]['changes'],true);
check(count($orderPolicyAudits)===2&&auditPair($orderPolicyChange['policy'],'auto','review')&&auditPair($orderPolicyChange['warehouse_id'],'1',null),'order import policy audit records warehouse removal');
check(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.inbound_order_policy'])===[],'inbound policy audit tenant isolated');
$stageInbound('import_orders',['external_id'=>'auto-off','status'=>'pending','lines'=>[['sku'=>$remoteSku,'quantity'=>1,'price'=>'20','vat_rate'=>'0']]]);
check(!$db->one("SELECT id FROM orders WHERE tenant_id=1 AND external_id='auto-off'"),'disabled order policy stays in review');
$manager->install($shippingArchive,base64_encode(sodium_crypto_sign_detached(file_get_contents($shippingArchive),sodium_crypto_sign_secretkey($pair))));
$manager->change('shipping-fixture','activate');
$registry->toggle(1,'shipping-fixture',true);
$settings->toggle(1,'shipping-fixture',$shipAccount,true);
$db->pdo->beginTransaction();
try {
$inv->adjust(1,$v,1,4,'fixture');
$deliveredRecord=['external_id'=>'DELIVERED-CANCEL-FIXTURE','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>4,'price'=>'20','vat_rate'=>'0']],'details'=>['customer_name'=>'Fixture','customer_phone'=>'123','shipping_address'=>'Address','shipping_city'=>'City','shipping_district'=>'District'],'provider_order'=>['packages'=>[['id'=>'whole','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>4]]]]]];
$stageInbound('import_orders',$deliveredRecord);
$deliveredInbound=(int)$db->one("SELECT id FROM inbound_records WHERE tenant_id=1 AND external_id='DELIVERED-CANCEL-FIXTURE'")['id'];
$deliveredOrder=$inbound->apply(1,'fixture-module',$deliveredInbound,1);
$deliveredItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=?',[$deliveredOrder])['id'];
$deliveredPart=$parts->create(1,'shipping-fixture',$shipAccount,$deliveredOrder,[$deliveredItem=>2],'1','0');
$deliveredJob=$db->one("SELECT * FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='create_partial_shipment' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? ORDER BY id DESC LIMIT 1",[$shipAccount,(string)$deliveredPart]);
$db->transaction(function()use($db,$parts,$deliveredJob,$deliveredOrder,$deliveredPart){
    $parts->apply($deliveredJob,['order_id'=>$deliveredOrder,'record_id'=>$deliveredPart],['status'=>'in_transit','external_id'=>'DELIVERED-CANCEL-CARRIER']);
    $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$deliveredJob['id']]);
});
$otherPart=$parts->create(1,'shipping-fixture',$shipAccount,$deliveredOrder,[$deliveredItem=>1],'1','0');
$otherJob=$db->one("SELECT * FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='create_partial_shipment' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? ORDER BY id DESC LIMIT 1",[$shipAccount,(string)$otherPart]);
$db->transaction(function()use($db,$parts,$otherJob,$deliveredOrder,$otherPart){
    $parts->apply($otherJob,['order_id'=>$deliveredOrder,'record_id'=>$otherPart],['status'=>'delivered','external_id'=>'OTHER-DELIVERED-CARRIER']);
    $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$otherJob['id']]);
});
$deliveredRecord['provider_order']=['packages'=>[['id'=>'whole','status'=>'superseded','lines'=>[['sku'=>$remoteSku,'quantity'=>4]]],['id'=>'kept','parent_id'=>'whole','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>1]]],['id'=>'returned','parent_id'=>'whole','status'=>'cancelled','lines'=>[['sku'=>$remoteSku,'quantity'=>3]]]],'cancellations'=>[['id'=>'delivered-claim','package_id'=>'returned','sku'=>$remoteSku,'quantity'=>1,'refund_reference'=>'DELIVERED-CANCEL-REFUND','refund_amount'=>'20'],['id'=>'delivered-claim-2','package_id'=>'returned','sku'=>$remoteSku,'quantity'=>1,'refund_reference'=>'DELIVERED-CANCEL-REFUND-2','refund_amount'=>'20'],['id'=>'delivered-claim-3','package_id'=>'returned','sku'=>$remoteSku,'quantity'=>1,'refund_reference'=>'DELIVERED-CANCEL-REFUND-3','refund_amount'=>'20']]];
$stageInbound('import_orders',$deliveredRecord);
$snapshotJob=(int)$db->one("SELECT job_id FROM provider_order_snapshots WHERE tenant_id=1 AND external_id='DELIVERED-CANCEL-FIXTURE'")['job_id'];
$cancelService=new \KodPazar\Domain\ProviderCancellation($db,$registry);
try{$cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim','DELIVERED-CANCEL-REFUND');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'in-transit cancellation cannot restore stock without physical return');
$beforeCustody=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
try{$cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim','DELIVERED-CANCEL-REFUND','WRONG-CARRIER');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'wrong carrier package cannot create custody hold');
check($cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim','DELIVERED-CANCEL-REFUND','DELIVERED-CANCEL-CARRIER')===0,'verified carrier custody hold recorded');
check($cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim','DELIVERED-CANCEL-REFUND','DELIVERED-CANCEL-CARRIER')===0,'custody hold replay idempotent');
check($cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim-2','DELIVERED-CANCEL-REFUND-2','DELIVERED-CANCEL-CARRIER')===0,'second partial claim fits same carrier package');
try{$cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim-3','DELIVERED-CANCEL-REFUND-3','DELIVERED-CANCEL-CARRIER');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'cumulative custody claims cannot exceed carrier package capacity');
check($cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim-3','DELIVERED-CANCEL-REFUND-3','OTHER-DELIVERED-CARRIER')===0,'third claim independently binds another delivered package');

check($db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$beforeCustody&&(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$deliveredOrder])['n']===0,'custody hold leaves stock and refund unchanged');
try{$cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim','DELIVERED-CANCEL-REFUND');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'in-transit hold cannot finalize');
$stageRemote('import_returns',[['external_id'=>'delivered-return','order_external_id'=>'DELIVERED-CANCEL-FIXTURE','sku'=>$remoteSku,'quantity'=>1,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>'20','refund_reference'=>'DELIVERED-CANCEL-REFUND']]);
$deliveredReturnRecord=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id='delivered-return'")['id'];
$deliveredRequest=$applyRemote->apply(1,'fixture-module',$deliveredReturnRecord);
$physicalReturns=new \KodPazar\Domain\ReturnRequests($db);
$physicalReturns->advance(1,$deliveredRequest,(int)$documentActor['id'],'approve',false);
try{$physicalReturns->advance(1,$deliveredRequest,(int)$documentActor['id'],'receive',true);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'physical receipt cannot be confirmed while carrier custody remains in transit');
$carrierStatusJob=$parts->queue(1,'shipping-fixture',$deliveredPart,'partial_shipment_status');
$carrierStatus=$db->one('SELECT * FROM jobs WHERE id=?',[$carrierStatusJob]);
$db->transaction(function()use($db,$parts,$carrierStatus,$deliveredOrder,$deliveredPart){
    $parts->apply($carrierStatus,['order_id'=>$deliveredOrder,'record_id'=>$deliveredPart],['status'=>'returned','external_id'=>'DELIVERED-CANCEL-CARRIER']);
    $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$carrierStatus['id']]);
});

$physicalReturns->advance(1,$deliveredRequest,(int)$documentActor['id'],'receive',true);
$physicalReturns->advance(1,$deliveredRequest,(int)$documentActor['id'],'complete',true,'DELIVERED-CANCEL-REFUND','20');
$deliveredRefund=(int)$db->one('SELECT resolution_id FROM return_requests WHERE id=?',[$deliveredRequest])['resolution_id'];
check((int)$db->one("SELECT l.return_request_id FROM provider_custody_return_links l JOIN provider_cancellation_shipment_holds h ON h.tenant_id=l.tenant_id AND h.connection_id=l.connection_id AND h.external_id=l.external_id AND h.claim_id=l.claim_id WHERE l.tenant_id=1 AND l.refund_reference='DELIVERED-CANCEL-REFUND' AND h.shipment_id=?",[$deliveredPart])['return_request_id']===$deliveredRequest,'partial package return attributed to exact carrier instead of other delivered package');

$beforeLink=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
check($cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim','DELIVERED-CANCEL-REFUND')===$deliveredRefund,'completed delivered return reconciled with cancellation');
check($cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim','DELIVERED-CANCEL-REFUND')===$deliveredRefund,'delivered reconciliation replay returns original refund');
check($db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$beforeLink&&(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$deliveredOrder])['n']===1,'delivered reconciliation never duplicates stock or refund');
foreach([2,3] as $number){
    $refundRef='DELIVERED-CANCEL-REFUND-'.$number;$remoteReturn='delivered-return-'.$number;
    $stageRemote('import_returns',[['external_id'=>$remoteReturn,'order_external_id'=>'DELIVERED-CANCEL-FIXTURE','sku'=>$remoteSku,'quantity'=>1,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>'20','refund_reference'=>$refundRef]]);
    $remoteId=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id=?",[$remoteReturn])['id'];
    $request=$applyRemote->apply(1,'fixture-module',$remoteId);
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'approve',false);
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'receive',true);
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'complete',true,$refundRef,'20');
    $refund=(int)$db->one('SELECT resolution_id FROM return_requests WHERE id=?',[$request])['resolution_id'];
    check($cancelService->apply($documentActor,'fixture-module',$deliveredInbound,$snapshotJob,'delivered-claim-'.$number,$refundRef)===$refund,'distinct physical return reconciles exact carrier claim');
    $link=$db->one('SELECT h.shipment_id,l.return_request_id FROM provider_custody_return_links l JOIN provider_cancellation_shipment_holds h ON h.tenant_id=l.tenant_id AND h.connection_id=l.connection_id AND h.external_id=l.external_id AND h.claim_id=l.claim_id WHERE l.tenant_id=1 AND l.refund_reference=?',[$refundRef]);
    check((int)$link['return_request_id']===$request&&(int)$link['shipment_id']===($number===2?$deliveredPart:$otherPart),'distinct physical return linked to expected package');
}
check((int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$deliveredOrder])['n']===3,'three package claims reconcile without duplicate refund');

// A single refund claim explicitly spans two physical carrier packages.
$inv->adjust(1,$v,1,6,'fixture');
$multiCarrier=['external_id'=>'MULTI-CARRIER-FIXTURE','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>3,'price'=>'20','vat_rate'=>'0']],'details'=>$deliveredRecord['details'],'provider_order'=>['packages'=>[['id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>3]]]]]];
$stageInbound('import_orders',$multiCarrier);
$multiRecord=(int)$db->one("SELECT id FROM inbound_records WHERE tenant_id=1 AND external_id='MULTI-CARRIER-FIXTURE'")['id'];
$multiOrder=$inbound->apply(1,'fixture-module',$multiRecord,1);
$multiItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=?',[$multiOrder])['id'];
$multiCarrierParts=[];
foreach(['MULTI-A'=>'in_transit','MULTI-B'=>'delivered','MULTI-C'=>'delivered'] as $reference=>$status){
    $partId=$parts->create(1,'shipping-fixture',$shipAccount,$multiOrder,[$multiItem=>1],'1','0');
    $multiCarrierParts[$reference]=$partId;
    $job=$db->one("SELECT * FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='create_partial_shipment' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? ORDER BY id DESC LIMIT 1",[$shipAccount,(string)$partId]);
    $db->transaction(function()use($db,$parts,$job,$multiOrder,$partId,$reference,$status){
        $parts->apply($job,['order_id'=>$multiOrder,'record_id'=>$partId],['status'=>$status,'external_id'=>$reference]);
        $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$job['id']]);
    });
}
$multiCarrier['provider_order']=['packages'=>[['id'=>'root','status'=>'superseded','lines'=>[['sku'=>$remoteSku,'quantity'=>3]]],['id'=>'keep','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>1]]],['id'=>'cancel','parent_id'=>'root','status'=>'cancelled','lines'=>[['sku'=>$remoteSku,'quantity'=>2]]]],'cancellations'=>[['id'=>'multi-carrier-claim','package_id'=>'cancel','sku'=>$remoteSku,'quantity'=>2,'refund_reference'=>'MULTI-CARRIER-REFUND','refund_amount'=>'40']]];
$stageInbound('import_orders',$multiCarrier);
$multiSnapshot=(int)$db->one("SELECT job_id FROM provider_order_snapshots WHERE tenant_id=1 AND external_id='MULTI-CARRIER-FIXTURE'")['job_id'];
$distribution='[{"reference":"MULTI-B","quantity":1},{"reference":"MULTI-A","quantity":1}]';
check($cancelService->apply($documentActor,'fixture-module',$multiRecord,$multiSnapshot,'multi-carrier-claim','MULTI-CARRIER-REFUND',$distribution)===0,'single claim binds two carrier packages');
check($cancelService->apply($documentActor,'fixture-module',$multiRecord,$multiSnapshot,'multi-carrier-claim','MULTI-CARRIER-REFUND',$distribution)===0,'multi-package claim replay idempotent');
check((int)$db->one("SELECT COUNT(*) n FROM provider_custody_packages WHERE tenant_id=1 AND external_id='MULTI-CARRIER-FIXTURE'")['n']===2,'two exact allocation records');
$stageRemote('import_returns',[['external_id'=>'multi-carrier-return','order_external_id'=>'MULTI-CARRIER-FIXTURE','sku'=>$remoteSku,'quantity'=>2,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>'40','refund_reference'=>'MULTI-CARRIER-REFUND','line_terms'=>['price'=>'20','vat_rate'=>'0'],'carrier_packages'=>[['reference'=>'MULTI-B','quantity'=>1],['reference'=>'MULTI-A','quantity'=>1]]]]);
$multiRemote=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id='multi-carrier-return'")['id'];
$multiRequest=$applyRemote->apply(1,'fixture-module',$multiRemote);
$physicalReturns->advance(1,$multiRequest,(int)$documentActor['id'],'approve',false);
try{$physicalReturns->advance(1,$multiRequest,(int)$documentActor['id'],'receive',true);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'one delivered package cannot authorize receipt of the whole multi-package claim');
$partId=$multiCarrierParts['MULTI-A'];
$jobId=$parts->queue(1,'shipping-fixture',$partId,'partial_shipment_status');
$job=$db->one('SELECT * FROM jobs WHERE id=?',[$jobId]);
$db->transaction(function()use($db,$parts,$job,$multiOrder,$partId){
    $parts->apply($job,['order_id'=>$multiOrder,'record_id'=>$partId],['status'=>'returned','external_id'=>'MULTI-A']);
    $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$job['id']]);
});
$physicalReturns->advance(1,$multiRequest,(int)$documentActor['id'],'receive',true);
$physicalReturns->advance(1,$multiRequest,(int)$documentActor['id'],'complete',true,'MULTI-CARRIER-REFUND','40');
$multiRefund=(int)$db->one('SELECT resolution_id FROM return_requests WHERE id=?',[$multiRequest])['resolution_id'];
check($cancelService->apply($documentActor,'fixture-module',$multiRecord,$multiSnapshot,'multi-carrier-claim','MULTI-CARRIER-REFUND')===$multiRefund,'all carrier allocations terminal before one exact physical refund is linked');
check((int)$db->one('SELECT COUNT(*) n FROM provider_return_package_evidence WHERE tenant_id=1 AND request_id=?',[$multiRequest])['n']===0,'legacy matching new evidence is not double allocated');
$stageRemote('import_returns',[['external_id'=>'multi-carrier-new-return','order_external_id'=>'MULTI-CARRIER-FIXTURE','sku'=>$remoteSku,'quantity'=>1,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>'20','refund_reference'=>'MULTI-CARRIER-NEW-REF','line_terms'=>['price'=>'20','vat_rate'=>'0'],'carrier_packages'=>[['reference'=>'MULTI-C','quantity'=>1]]]]);
$newMultiRecord=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id='multi-carrier-new-return'")['id'];
$newMultiRequest=$applyRemote->apply(1,'fixture-module',$newMultiRecord);
$physicalReturns->advance(1,$newMultiRequest,(int)$documentActor['id'],'approve',false);
$physicalReturns->advance(1,$newMultiRequest,(int)$documentActor['id'],'receive',true);
$physicalReturns->advance(1,$newMultiRequest,(int)$documentActor['id'],'complete',true,'MULTI-CARRIER-NEW-REF','20');
check((int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$multiOrder])['n']===2,'legacy and new package allocation coexist on one local line');


// A historical completed return can be linked without reissuing its refund or stock.
$legacyOrder=$orders->recordMany(1,'connection:'.$targets[0],'LEGACY-RETURN-FIXTURE',[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>1,'price'=>'20','vat_rate'=>'0'],['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>1,'price'=>'21','vat_rate'=>'10']],[],'paid');
$legacyItem=(int)$db->one("SELECT id FROM order_items WHERE tenant_id=1 AND order_id=? AND unit_price='21.00'",[$legacyOrder])['id'];
$legacyRequest=$physicalReturns->create(1,$legacyItem,1,'withdrawal','Historical receipt');
$physicalReturns->advance(1,$legacyRequest,(int)$documentActor['id'],'approve',false);
$physicalReturns->advance(1,$legacyRequest,(int)$documentActor['id'],'receive',true);
$physicalReturns->advance(1,$legacyRequest,(int)$documentActor['id'],'complete',true,'LEGACY-RETURN-REF','21');
$stageRemote('import_returns',[['external_id'=>'legacy-return-record','order_external_id'=>'LEGACY-RETURN-FIXTURE','sku'=>$remoteSku,'quantity'=>1,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>'21','refund_reference'=>'LEGACY-RETURN-REF','line_terms'=>['price'=>'21','vat_rate'=>'10']]]);
$legacyRecord=$db->one("SELECT id,payload FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id='legacy-return-record'");
$legacyStock=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
try{$applyRemote->apply(1,'fixture-module',(int)$legacyRecord['id']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'legacy linking requires explicit current owner evidence');
$legacyHash=hash('sha256',$legacyRecord['payload']);
try{$applyRemote->apply(1,'fixture-module',(int)$legacyRecord['id'],0,'receipt-evidence',str_repeat('0',64),$documentActor);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'stale legacy evidence denied');
check($applyRemote->apply(1,'fixture-module',(int)$legacyRecord['id'],$legacyItem,'receipt-evidence',$legacyHash,$documentActor)===$legacyRequest,'legacy mixed-price return linked to existing request');
check($applyRemote->apply(1,'fixture-module',(int)$legacyRecord['id'])===$legacyRequest&&$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$legacyStock&&(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$legacyOrder])['n']===1,'legacy linkage replay does not duplicate refund or stock');

// One externally confirmed unshipped refund spans two local lines with identical terms.
$inv->adjust(1,$v,1,5,'fixture');
$batchRecord=['external_id'=>'BATCH-CANCEL-FIXTURE','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>1,'price'=>'20','vat_rate'=>'0'],['sku'=>$remoteSku,'quantity'=>1,'price'=>'20','vat_rate'=>'0'],['sku'=>$remoteSku,'quantity'=>1,'price'=>'20','vat_rate'=>'0']],'provider_order'=>['packages'=>[['id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>3]]]]]];
$stageInbound('import_orders',$batchRecord);
$batchInbound=(int)$db->one("SELECT id FROM inbound_records WHERE tenant_id=1 AND external_id='BATCH-CANCEL-FIXTURE'")['id'];
$batchOrder=$inbound->apply(1,'fixture-module',$batchInbound,1);
$batchItems=array_map('intval',array_column($db->all('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=? ORDER BY id',[$batchOrder]),'id'));
$batchRecord['provider_order']=['packages'=>[['id'=>'root','status'=>'superseded'],['id'=>'keep','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>1]]],['id'=>'cancel','parent_id'=>'root','status'=>'cancelled','lines'=>[['sku'=>$remoteSku,'quantity'=>2]]]],'cancellations'=>[['id'=>'batch-claim','package_id'=>'cancel','sku'=>$remoteSku,'quantity'=>2,'refund_reference'=>'BATCH-CANCEL-REF','refund_amount'=>'40']]];
$stageInbound('import_orders',$batchRecord);
$batchJob=(int)$db->one("SELECT job_id FROM provider_order_snapshots WHERE tenant_id=1 AND external_id='BATCH-CANCEL-FIXTURE'")['job_id'];
$batchPlan=[['item_id'=>$batchItems[0],'quantity'=>1,'refund_amount'=>'20'],['item_id'=>$batchItems[1],'quantity'=>1,'refund_amount'=>'20']];
$batchBefore=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
$badBatch=$batchPlan;$badBatch[0]['refund_amount']='19';$badBatch[1]['refund_amount']='21';
try{$cancelService->apply($documentActor,'fixture-module',$batchInbound,$batchJob,'batch-claim','BATCH-CANCEL-REF',null,0,json_encode($badBatch));$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
check($denied&&$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$batchBefore&&(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$batchOrder])['n']===0,'batch rolls back first line when second exceeds refund ceiling');
$batchReturn=$cancelService->apply($documentActor,'fixture-module',$batchInbound,$batchJob,'batch-claim','BATCH-CANCEL-REF',null,0,json_encode($batchPlan));
$batchAfter=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
check((int)$batchAfter['quantity']===(int)$batchBefore['quantity']+2&&(int)$db->one('SELECT COUNT(*) n FROM provider_cancellation_batch_items WHERE tenant_id=1 AND external_id=?',['BATCH-CANCEL-FIXTURE'])['n']===2,'atomic batch restores both original lines');
check($cancelService->apply($documentActor,'fixture-module',$batchInbound,$batchJob,'batch-claim','BATCH-CANCEL-REF',null,0,json_encode(array_reverse($batchPlan)))===$batchReturn&&$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$batchAfter,'batch replay never repeats refund or stock');
$badBatch=$batchPlan;$badBatch[1]['item_id']=$batchItems[2];
try{$cancelService->apply($documentActor,'fixture-module',$batchInbound,$batchJob,'batch-claim','BATCH-CANCEL-REF',null,0,json_encode($badBatch));$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'batch replay rejects changed item distribution');

$inv->adjust(1,$v,1,2,'fixture');
$oldRecord=['external_id'=>'OLD-DIRECT-RETURN','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>2,'price'=>'20','vat_rate'=>'0']],'provider_order'=>['packages'=>[['id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>2]]]]]];
$stageInbound('import_orders',$oldRecord);
$oldInbound=(int)$db->one("SELECT id FROM inbound_records WHERE tenant_id=1 AND external_id='OLD-DIRECT-RETURN'")['id'];
$oldOrder=$inbound->apply(1,'fixture-module',$oldInbound,1);
$oldItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=?',[$oldOrder])['id'];
$oldReturn=(new \KodPazar\Domain\OrderReturns($db))->record(1,$oldOrder,$oldItem,1,true,'OLD-DIRECT-REF',null,'20',(int)$documentActor['id']);
$oldRecord['provider_order']=['packages'=>[['id'=>'root','status'=>'superseded'],['id'=>'keep','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>1]]],['id'=>'cancel','parent_id'=>'root','status'=>'cancelled','lines'=>[['sku'=>$remoteSku,'quantity'=>1]]]],'cancellations'=>[['id'=>'old-claim','package_id'=>'cancel','sku'=>$remoteSku,'quantity'=>1,'refund_reference'=>'OLD-DIRECT-REF','refund_amount'=>'20']]];
$stageInbound('import_orders',$oldRecord);
$oldJob=(int)$db->one("SELECT job_id FROM provider_order_snapshots WHERE tenant_id=1 AND external_id='OLD-DIRECT-RETURN'")['job_id'];
$oldStock=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
check($cancelService->apply($documentActor,'fixture-module',$oldInbound,$oldJob,'old-claim','OLD-DIRECT-REF')===$oldReturn&&$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$oldStock&&(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$oldOrder])['n']===1,'historical unshipped direct refund linked without synthetic receipt or duplicate stock');

// Exact provider refund parts for two already received local lines with different financial terms.
$inv->adjust(1,$v,1,4,'fixture');
$splitRecord=['external_id'=>'SPLIT-FINANCIAL-CARRIER','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>2,'price'=>'20','vat_rate'=>'20'],['sku'=>$remoteSku,'quantity'=>1,'price'=>'21','vat_rate'=>'10']],'details'=>$deliveredRecord['details'],'provider_order'=>['packages'=>[['id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>3]]]]]];
$stageInbound('import_orders',$splitRecord);
$splitInbound=(int)$db->one("SELECT id FROM inbound_records WHERE tenant_id=1 AND external_id='SPLIT-FINANCIAL-CARRIER'")['id'];
$splitOrder=$inbound->apply(1,'fixture-module',$splitInbound,1);
$splitPlan=[];$splitEvidence=[];
foreach([['price'=>'20','vat_rate'=>'20'],['price'=>'21','vat_rate'=>'10']] as $idx=>$terms){
    $item=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=? AND unit_price=?',[$splitOrder,$terms['price']])['id'];
    $ref='SPLIT-PAYMENT-'.$idx;$carrier='SPLIT-CARRIER-'.$idx;$remoteRef='split-return-'.$idx;
    $partId=$parts->create(1,'shipping-fixture',$shipAccount,$splitOrder,[$item=>1],'1','0');
    $job=$db->one("SELECT * FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='create_partial_shipment' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? ORDER BY id DESC LIMIT 1",[$shipAccount,(string)$partId]);
    $db->transaction(function()use($db,$parts,$job,$splitOrder,$partId,$carrier){
        $parts->apply($job,['order_id'=>$splitOrder,'record_id'=>$partId],['status'=>'delivered','external_id'=>$carrier]);
        $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$job['id']]);
    });
    $stageRemote('import_returns',[['external_id'=>$remoteRef,'order_external_id'=>'SPLIT-FINANCIAL-CARRIER','sku'=>$remoteSku,'quantity'=>1,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>$terms['price'],'refund_reference'=>$ref,'line_terms'=>$terms]]);
    $remote=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id=?",[$remoteRef])['id'];
    $request=$applyRemote->apply(1,'fixture-module',$remote);
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'approve',false);
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'receive',true);
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'complete',true,$ref,$terms['price']);
    $splitPlan[]=['item_id'=>$item,'quantity'=>1,'refund_amount'=>$terms['price'],'refund_reference'=>$ref];
    $splitEvidence[]=['refund_reference'=>$ref,'quantity'=>1,'refund_amount'=>$terms['price'],'line_terms'=>$terms,'carrier_reference'=>$carrier];
}
$splitRecord['provider_order']=['packages'=>[['id'=>'root','status'=>'superseded'],['id'=>'keep','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>1]]],['id'=>'cancel','parent_id'=>'root','status'=>'cancelled','lines'=>[['sku'=>$remoteSku,'quantity'=>2]]]],'cancellations'=>[['id'=>'split-claim','package_id'=>'cancel','sku'=>$remoteSku,'quantity'=>2,'refund_reference'=>'SPLIT-PAYMENT-0','refund_amount'=>'41','line_parts'=>$splitEvidence]]];
$stageInbound('import_orders',$splitRecord);
$splitJob=(int)$db->one("SELECT job_id FROM provider_order_snapshots WHERE tenant_id=1 AND external_id='SPLIT-FINANCIAL-CARRIER'")['job_id'];
$splitStock=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
$badSplit=$splitPlan;$badSplit[0]['item_id']=$splitPlan[1]['item_id'];$badSplit[1]['item_id']=$splitPlan[0]['item_id'];
try{$cancelService->apply($documentActor,'fixture-module',$splitInbound,$splitJob,'split-claim','SPLIT-PAYMENT-0',null,0,json_encode($badSplit));$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'wrong financial line allocation denied');
$splitResult=$cancelService->apply($documentActor,'fixture-module',$splitInbound,$splitJob,'split-claim','SPLIT-PAYMENT-0',null,0,json_encode($splitPlan));
check($cancelService->apply($documentActor,'fixture-module',$splitInbound,$splitJob,'split-claim','SPLIT-PAYMENT-0',null,0,json_encode(array_reverse($splitPlan)))===$splitResult,'mixed delivered reconciliation replay stable');
check($db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$splitStock&&(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$splitOrder])['n']===2&&(int)$db->one("SELECT COUNT(*) n FROM provider_cancellation_batch_items WHERE tenant_id=1 AND external_id='SPLIT-FINANCIAL-CARRIER'")['n']===2,'two physical returns linked without new stock or refund');

// Two financial lines, two packages per line. One is a legacy physical receipt,
// the other is bound before receipt and remains blocked while one parcel is in transit.
$inv->adjust(1,$v,1,6,'fixture');
$packageRecord=['external_id'=>'EXACT-PACKAGE-RETURN','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>3,'price'=>'20','vat_rate'=>'20'],['sku'=>$remoteSku,'quantity'=>2,'price'=>'21','vat_rate'=>'10']],'details'=>$deliveredRecord['details'],'provider_order'=>['packages'=>[['id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>5]]]]]];
$stageInbound('import_orders',$packageRecord);
$packageInbound=(int)$db->one("SELECT id FROM inbound_records WHERE tenant_id=1 AND external_id='EXACT-PACKAGE-RETURN'")['id'];
$packageOrder=$inbound->apply(1,'fixture-module',$packageInbound,1);
$packagePlan=[];$packageEvidence=[];
foreach([['price'=>'20','vat_rate'=>'20'],['price'=>'21','vat_rate'=>'10']] as $idx=>$terms){
    $item=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=? AND unit_price=?',[$packageOrder,$terms['price']])['id'];
    $ref='EXACT-PAYMENT-'.$idx;$remoteRef='exact-return-'.$idx;$allocations=[];$transit=0;
    foreach([0,1] as $parcel){
        $carrier='EXACT-CARRIER-'.$idx.'-'.$parcel;$status=$idx===1&&$parcel===0?'in_transit':'delivered';
        $partId=$parts->create(1,'shipping-fixture',$shipAccount,$packageOrder,[$item=>1],'1','0');
        if($status==='in_transit')$transit=$partId;
        $job=$db->one("SELECT * FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='create_partial_shipment' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? ORDER BY id DESC LIMIT 1",[$shipAccount,(string)$partId]);
        $db->transaction(function()use($db,$parts,$job,$packageOrder,$partId,$carrier,$status){
            $parts->apply($job,['order_id'=>$packageOrder,'record_id'=>$partId],['status'=>$status,'external_id'=>$carrier]);
            $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$job['id']]);
        });
        $allocations[]=['reference'=>$carrier,'quantity'=>1];
    }
    $amount=\KodPazar\Domain\Money::decimal(\KodPazar\Domain\Money::minor($terms['price'])*2);
    $remoteData=['external_id'=>$remoteRef,'order_external_id'=>'EXACT-PACKAGE-RETURN','sku'=>$remoteSku,'quantity'=>2,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>$amount,'refund_reference'=>$ref,'line_terms'=>$terms];
    if($idx===1)$remoteData['carrier_packages']=array_reverse($allocations);
    $stageRemote('import_returns',[$remoteData]);
    $remote=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id=?",[$remoteRef])['id'];
    $request=$applyRemote->apply(1,'fixture-module',$remote);
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'approve',false);
    if($idx===1){
        check((int)$db->one('SELECT COUNT(*) n FROM provider_return_package_allocations WHERE tenant_id=1 AND request_id=?',[$request])['n']===2,'two carrier allocations bound before receipt');
        try{$physicalReturns->advance(1,$request,(int)$documentActor['id'],'receive',true);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
        check($denied,'one parcel in transit prevents receipt of the exact two-package return');
        $jobId=$parts->queue(1,'shipping-fixture',$transit,'partial_shipment_status');
        $job=$db->one('SELECT * FROM jobs WHERE id=?',[$jobId]);
        $carrier=$allocations[0]['reference'];
        $db->transaction(function()use($db,$parts,$job,$packageOrder,$transit,$carrier){
            $parts->apply($job,['order_id'=>$packageOrder,'record_id'=>$transit],['status'=>'returned','external_id'=>$carrier]);
            $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$job['id']]);
        });
    }
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'receive',true);
    $physicalReturns->advance(1,$request,(int)$documentActor['id'],'complete',true,$ref,$amount);
    if($idx===0){
        $remoteData['carrier_packages']=$allocations;
        $stageRemote('import_returns',[$remoteData]);
        try{$applyRemote->apply(1,'fixture-module',$remote);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
        check($denied,'historical package link requires current owner evidence');
    }
    $packagePlan[]=['item_id'=>$item,'quantity'=>2,'refund_amount'=>$amount,'refund_reference'=>$ref];
    $packageEvidence[]=['refund_reference'=>$ref,'quantity'=>2,'refund_amount'=>$amount,'line_terms'=>$terms,'carrier_packages'=>$allocations];
}
$packageRecord['provider_order']=['packages'=>[['id'=>'root','status'=>'superseded'],['id'=>'keep','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>1]]],['id'=>'cancel','parent_id'=>'root','status'=>'cancelled','lines'=>[['sku'=>$remoteSku,'quantity'=>4]]]],'cancellations'=>[['id'=>'exact-claim','package_id'=>'cancel','sku'=>$remoteSku,'quantity'=>4,'refund_reference'=>'EXACT-PAYMENT-0','refund_amount'=>'82','line_parts'=>$packageEvidence]]];
$stageInbound('import_orders',$packageRecord);
$packageJob=(int)$db->one("SELECT job_id FROM provider_order_snapshots WHERE tenant_id=1 AND external_id='EXACT-PACKAGE-RETURN'")['job_id'];
$packageStock=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
$packageResolution=$cancelService->apply($documentActor,'fixture-module',$packageInbound,$packageJob,'exact-claim','EXACT-PAYMENT-0',null,0,json_encode($packagePlan));
check($cancelService->apply($documentActor,'fixture-module',$packageInbound,$packageJob,'exact-claim','EXACT-PAYMENT-0',null,0,json_encode(array_reverse($packagePlan)))===$packageResolution,'multi-package mixed financial claim replay stable');
check((int)$db->one('SELECT COUNT(*) n FROM provider_return_package_allocations a JOIN provider_return_package_evidence e ON e.tenant_id=a.tenant_id AND e.request_id=a.request_id WHERE e.tenant_id=1 AND e.order_id=?',[$packageOrder])['n']===4,'four exact package allocations including historical evidence');
check($db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$packageStock&&(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$packageOrder])['n']===2,'historical and prebound package reconciliation adds no refund or stock');

// Reject an unreceived allocation, keep its evidence, then reuse the same carrier
// capacity with a different provider refund reference. No money or stock movement.
$inv->adjust(1,$v,1,5,'fixture');
$releaseRecord=['external_id'=>'RELEASE-PACKAGE-FIXTURE','status'=>'paid','lines'=>[['sku'=>$remoteSku,'quantity'=>2,'price'=>'20','vat_rate'=>'0'],['sku'=>$remoteSku,'quantity'=>1,'price'=>'21','vat_rate'=>'10']],'details'=>$deliveredRecord['details'],'provider_order'=>['packages'=>[['id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>3]]]]]];
$stageInbound('import_orders',$releaseRecord);
$releaseInbound=(int)$db->one("SELECT id FROM inbound_records WHERE tenant_id=1 AND external_id='RELEASE-PACKAGE-FIXTURE'")['id'];
$releaseOrder=$inbound->apply(1,'fixture-module',$releaseInbound,1);
$releaseItem=(int)$db->one("SELECT id FROM order_items WHERE tenant_id=1 AND order_id=? AND unit_price='20.00'",[$releaseOrder])['id'];
$directItem=(int)$db->one("SELECT id FROM order_items WHERE tenant_id=1 AND order_id=? AND unit_price='21.00'",[$releaseOrder])['id'];
$releasePart=$parts->create(1,'shipping-fixture',$shipAccount,$releaseOrder,[$releaseItem=>1],'1','0');
$job=$db->one("SELECT * FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='create_partial_shipment' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? ORDER BY id DESC LIMIT 1",[$shipAccount,(string)$releasePart]);
$db->transaction(function()use($db,$parts,$job,$releaseOrder,$releasePart){
    $parts->apply($job,['order_id'=>$releaseOrder,'record_id'=>$releasePart],['status'=>'delivered','external_id'=>'RELEASE-CARRIER']);
    $db->execute("UPDATE jobs SET status='done' WHERE id=?",[$job['id']]);
});
$releaseData=['external_id'=>'release-old','order_external_id'=>'RELEASE-PACKAGE-FIXTURE','sku'=>$remoteSku,'quantity'=>1,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>'20','refund_reference'=>'RELEASE-OLD-REF','line_terms'=>['price'=>'20','vat_rate'=>'0'],'carrier_packages'=>[['reference'=>'RELEASE-CARRIER','quantity'=>1]]];
$stageRemote('import_returns',[$releaseData]);
$oldRemote=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id='release-old'")['id'];
$oldRequest=$applyRemote->apply(1,'fixture-module',$oldRemote);
$overflowData=$releaseData;$overflowData['external_id']='release-overflow';$overflowData['refund_reference']='RELEASE-OVERFLOW-REF';
$stageRemote('import_returns',[$overflowData]);
$overflowRemote=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id='release-overflow'")['id'];
try{$applyRemote->apply(1,'fixture-module',$overflowRemote);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied&&$db->one('SELECT local_id FROM channel_records WHERE tenant_id=1 AND id=?',[$overflowRemote])['local_id']===null,'concurrent capacity reuse denied and request link rolled back');
$beforeReject=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
$physicalReturns->advance(1,$oldRequest,(int)$documentActor['id'],'reject',false);
check($db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$beforeReject&&(int)$db->one('SELECT COUNT(*) n FROM provider_return_package_allocations WHERE tenant_id=1 AND request_id=?',[$oldRequest])['n']===1,'rejection releases capacity while preserving evidence and stock');
$reuseData=$releaseData;$reuseData['external_id']='release-reused-ref';
$stageRemote('import_returns',[$reuseData]);
$reuseRemote=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id='release-reused-ref'")['id'];
try{$applyRemote->apply(1,'fixture-module',$reuseRemote);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'released allocation does not release unique financial reference');
try{(new \KodPazar\Domain\OrderReturns($db))->record(1,$releaseOrder,$directItem,1,true,'RELEASE-OLD-REF',null,'20',(int)$documentActor['id']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'rejected package financial reference cannot be reused by direct refund');
$releaseData['external_id']='release-new';$releaseData['refund_reference']='RELEASE-NEW-REF';
$stageRemote('import_returns',[$releaseData]);
$newRemote=(int)$db->one("SELECT id FROM channel_records WHERE tenant_id=1 AND kind='return' AND external_id='release-new'")['id'];
$newRequest=$applyRemote->apply(1,'fixture-module',$newRemote);
$physicalReturns->advance(1,$newRequest,(int)$documentActor['id'],'approve',false);
$physicalReturns->advance(1,$newRequest,(int)$documentActor['id'],'receive',true);
$physicalReturns->advance(1,$newRequest,(int)$documentActor['id'],'complete',true,'RELEASE-NEW-REF','20');
try{$physicalReturns->advance(1,$oldRequest,(int)$documentActor['id'],'receive',true);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'rejected request cannot consume released capacity again');
// A completed physical part and a never-shipped financial line may be reconciled
// atomically; only the outstanding line adds a new refund/stock movement.
$releaseRecord['provider_order']=['packages'=>[['id'=>'root','status'=>'superseded'],['id'=>'keep','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>$remoteSku,'quantity'=>1]]],['id'=>'cancel','parent_id'=>'root','status'=>'cancelled','lines'=>[['sku'=>$remoteSku,'quantity'=>2]]]],'cancellations'=>[['id'=>'release-claim','package_id'=>'cancel','sku'=>$remoteSku,'quantity'=>2,'refund_reference'=>'RELEASE-NEW-REF','refund_amount'=>'41','line_parts'=>[['refund_reference'=>'RELEASE-NEW-REF','quantity'=>1,'refund_amount'=>'20','line_terms'=>['price'=>'20','vat_rate'=>'0'],'carrier_packages'=>[['reference'=>'RELEASE-CARRIER','quantity'=>1]]],['refund_reference'=>'RELEASE-DIRECT-REF','quantity'=>1,'refund_amount'=>'21','line_terms'=>['price'=>'21','vat_rate'=>'10']]]]]];
$stageInbound('import_orders',$releaseRecord);
$releaseJob=(int)$db->one("SELECT job_id FROM provider_order_snapshots WHERE tenant_id=1 AND external_id='RELEASE-PACKAGE-FIXTURE'")['job_id'];
$releasePlan=[['item_id'=>$releaseItem,'quantity'=>1,'refund_amount'=>'20','refund_reference'=>'RELEASE-NEW-REF'],['item_id'=>$directItem,'quantity'=>1,'refund_amount'=>'21','refund_reference'=>'RELEASE-DIRECT-REF']];
$releaseBefore=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
$releaseResult=$cancelService->apply($documentActor,'fixture-module',$releaseInbound,$releaseJob,'release-claim','RELEASE-NEW-REF',null,0,json_encode($releasePlan));
$releaseAfter=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v]);
check((int)$releaseAfter['quantity']===(int)$releaseBefore['quantity']+1&&(int)$db->one('SELECT COUNT(*) n FROM order_returns WHERE tenant_id=1 AND order_id=?',[$releaseOrder])['n']===2,'partly completed claim restores only the outstanding unshipped line');
check($cancelService->apply($documentActor,'fixture-module',$releaseInbound,$releaseJob,'release-claim','RELEASE-NEW-REF',null,0,json_encode($releasePlan))===$releaseResult&&$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=1',[$v])===$releaseAfter,'partially completed claim replay is idempotent');






} finally {
    if($db->pdo->inTransaction())$db->pdo->rollBack();
}
$settings->toggle(1,'shipping-fixture',$shipAccount,false);
$manager->change('shipping-fixture','deactivate');
$manager->change('shipping-fixture','uninstall');

$connectionHealth=new \KodPazar\Modules\ConnectionHealth($db,$registry);
$healthConnection=(int)$targets[0];
$baseline=array_column($connectionHealth->rows(1,'fixture-module'),null,'connection_id')[$healthConnection];
$healthJobIds=[];
foreach(['ready'=>['queued','DATE_SUB(NOW(),INTERVAL 1 HOUR)','NULL'],'deferred'=>['queued','DATE_ADD(NOW(),INTERVAL 1 HOUR)','NULL'],'stale'=>['running','NOW()','DATE_SUB(NOW(),INTERVAL 30 MINUTE)'],'review'=>['review','NOW()','NULL']] as $key=>$fixture){
    [$healthJobState,$available,$claimed]=$fixture;
    $db->execute("INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key,status,available_at,claimed_at) VALUES(1,?,'test_connection','{}',?,?,$available,$claimed)",[$healthConnection,hash('sha256','connection-health-'.$key),$healthJobState]);
    $healthJobIds[]=$db->id();
}
$observed=array_column($connectionHealth->rows(1,'fixture-module'),null,'connection_id')[$healthConnection];
check($observed['ready']===$baseline['ready']+1&&$observed['deferred']===$baseline['deferred']+1,'health distinguishes ready and deferred');
check($observed['running']===$baseline['running']+1&&$observed['stale']===$baseline['stale']+1&&$observed['review_count']===$baseline['review_count']+1&&$observed['attention'],'health identifies stale and review jobs');
check($connectionHealth->rows(2,'fixture-module')===[],'connection health tenant isolation');
$healthAlerts=new \KodPazar\Modules\ConnectionHealthAlerts($db,$registry);
check($healthAlerts->inspect(1)>=1,'connection health episode notification emitted');
$healthEvent=$db->one("SELECT id,payload FROM domain_events WHERE tenant_id=1 AND event_type='connection.health' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.connection_id'))=? ORDER BY id DESC LIMIT 1",[(string)$healthConnection]);
check($healthEvent!==null&&json_decode($healthEvent['payload'],true)['review_count']>=1,'connection health payload contains local counters');
check($healthAlerts->inspect(1)===0,'same health episode deduplicated');
check($healthAlerts->inspect(2)===0,'health alerts tenant isolated');
foreach($healthJobIds as $jobId)$db->execute('DELETE FROM jobs WHERE tenant_id=1 AND id=?',[$jobId]);
$versionNotices=new \KodPazar\Modules\ModuleVersionNotices($db,$registry);
check($versionNotices->inspect(1)===0,'first version observation is baseline');
check($versionNotices->inspect(2)===0,'other firm receives no module version notice');
$manager->change('fixture-module','deactivate');check($registry->available(1)===[],'deactivated module hidden');
check($connectionHealth->rows(1,'fixture-module')===[],'inactive connection health hidden');
check(!(new \KodPazar\Domain\NotificationEvents($db))->visible(1,'connection.health',json_decode($healthEvent['payload'],true)),'inactive health notice hidden');
check($healthAlerts->inspect(1)===0,'inactive modules generate no health alerts');
check($breakdown->stores(1,'2000-01-01','2099-01-01')===[]&&$receipts->rows(1)===[],'inactive provider financial details hidden');
$db->execute('UPDATE module_schedules SET next_run=DATE_SUB(NOW(),INTERVAL 1 MINUTE)');
check($schedule->tick()===0,'inactive module schedule cannot enqueue');
try{$pages->page(1,'fixture-module','lookup');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'inactive module page inaccessible');
$secondArchive=$storage.'/fixture-v2.zip';
$z=new ZipArchive();$z->open($secondArchive,ZipArchive::CREATE);
$manifest=json_decode($db->one("SELECT manifest FROM modules WHERE id='fixture-module'")['manifest'],true);
$manifest['version']='1.1.0';$manifest['state_version']=2;
$z->addFromString('manifest.json',json_encode($manifest));
$z->addFromString('adapter.php','<?php return new class implements \\KodPazar\\Modules\\StateMigrationAdapter { public function execute(string $operation,array $credentials,array $payload,string $idempotencyKey):array {return ["status"=>"completed"];} public function migrateState(array $state,int $fromVersion,int $toVersion):array {return ["next"=>$state["cursor"]];}};');
$z->close();
$signature2=base64_encode(sodium_crypto_sign_detached(file_get_contents($secondArchive),sodium_crypto_sign_secretkey($pair)));
$manager->install($secondArchive,$signature2);
check(count($manager->versions('fixture-module'))===2,'version history retained');
check($state->read(1,(int)$targets[0],2)===['next'=>'secret-cursor'],'module data migration applied');
check($versionNotices->inspect(1)===0,'inactive upgraded module generates no notice');
$manager->change('fixture-module','activate');
check($versionNotices->inspect(1)===1&&$versionNotices->inspect(1)===0,'signed module upgrade observed once');
$versionEvent=$db->one("SELECT payload FROM domain_events WHERE tenant_id=1 AND event_type='module.version_changed' ORDER BY id DESC LIMIT 1");
$versionPayload=json_decode($versionEvent['payload'],true);
check($versionPayload['previous_version']==='1.0.0'&&$versionPayload['version']==='1.1.0','module version change payload');
$manager->change('fixture-module','deactivate');
check(!(new \KodPazar\Domain\NotificationEvents($db))->visible(1,'module.version_changed',$versionPayload),'inactive version notice hidden');
try{$manager->change('fixture-module','rollback','1.0.0');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied&&$db->one("SELECT version FROM modules WHERE id='fixture-module'")['version']==='1.1.0','incompatible rollback preserves current version and state');
$db->execute('DELETE FROM module_state WHERE tenant_id=1 AND connection_id=?',[$targets[0]]);
$manager->change('fixture-module','rollback','1.0.0');
check($db->one("SELECT version FROM modules WHERE id='fixture-module'")['version']==='1.0.0','module rollback restores recorded manifest');
$manager->change('fixture-module','activate');
check($versionNotices->inspect(1)===1,'rollback version notice emitted');
$rollbackNotice=$db->one("SELECT payload FROM domain_events WHERE tenant_id=1 AND event_type='module.version_changed' ORDER BY id DESC LIMIT 1");
check(json_decode($rollbackNotice['payload'],true)['version']==='1.0.0','rollback reports restored version');
$manager->change('fixture-module','deactivate');
$manager->change('fixture-module','uninstall');check($registry->available(1)===[],'uninstalled module hidden');
$attributes=new \KodPazar\Domain\Attributes($db);
$color=$attributes->create(2,'Color',true);$red=$attributes->value(2,$color,'Red');$blue=$attributes->value(2,$color,'Blue');
$size=$attributes->create(2,'Size',true);$small=$attributes->value(2,$size,'S');$large=$attributes->value(2,$size,'L');
$material=$attributes->create(2,'Material',false);$cotton=$attributes->value(2,$material,'Cotton');
$attributeProduct=$cat->create(2,['name'=>'Attribute fixture','sku'=>'ATTR-1','cost'=>'3','price'=>'9']);
$attributes->saveProduct(2,$attributeProduct,[$material=>$cotton]);
check((int)$attributes->selected(2,$attributeProduct)[$material]===$cotton,'central product attribute saved');
$generator=new \KodPazar\Domain\VariantGenerator($db,$cat);
check($generator->generate(2,$attributeProduct,[$color=>[$red,$blue],$size=>[$small,$large]])===4,'cartesian variant generation');
check((int)$db->one('SELECT COUNT(*) n FROM variants WHERE tenant_id=2 AND product_id=?',[$attributeProduct])['n']===4,'base variant reused instead of extra sellable row');
check($generator->generate(2,$attributeProduct,[$color=>[$red,$blue],$size=>[$small,$large]])===0,'duplicate combinations skipped');
try{$attributes->saveProduct(1,$attributeProduct,[$material=>$cotton]);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'foreign product attribute denied');
try{$attributes->remove(2,'attribute_value',$red);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'used attribute value cannot be deleted');
try{$generator->generate(2,$attributeProduct,[$color=>[$cotton]]);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'wrong attribute value rejected');
$specs=new \KodPazar\Domain\ProductSpecs($db);
$specs->save(2,$attributeProduct,['vat_rate'=>'20','weight'=>'1.250','desi'=>'2.5']);
check($specs->read(2,$attributeProduct)['vat_rate']==='20.00','product tax metadata saved');
$av=(int)$db->one('SELECT id FROM variants WHERE tenant_id=2 AND product_id=? ORDER BY id',[$attributeProduct])['id'];
$specs->cost(2,$av,'4.50');
$warehouses=new \KodPazar\Domain\WarehouseOperations($db);
$warehouses->save(2,3,['name'=>'Other','city'=>'Izmir','priority'=>'1']);
$warehouseActor=(int)$db->one("SELECT id FROM account_identities WHERE tenant_id=2 AND email='other@example.invalid'")['id'];
$countBefore=(string)($db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']??0);
$countAuditBefore=count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_count']));
$warehouses->countStock(2,$av,3,8,$warehouseActor);
$countAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_count']);
check(count($countAudit)===$countAuditBefore+1&&auditPair(json_decode($countAudit[0]['changes'],true)['quantity'],$countBefore,'8')&&str_contains($countAudit[0]['detail'],'warehouse_id=3'),'physical stock count audit records values and warehouse');
$warehouses->countStock(2,$av,3,8,$warehouseActor);
check(count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_count']))===$countAuditBefore+1,'unchanged count does not create duplicate audit');
try{$warehouses->countStock(2,$av,3,9,(int)$userId);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===8,'foreign count actor rolls back stock');
$warehouses->policy(2,$av,3,2,1,$warehouseActor);
$thresholdAudits=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.inventory_policy']);
check(count($thresholdAudits)===1&&str_contains($thresholdAudits[0]['detail'],'warehouse_id=3')&&auditPair(json_decode($thresholdAudits[0]['changes'],true)['minimum_stock'],'0','2'),'stock threshold audit includes warehouse and values');
$warehouses->policy(2,$av,3,2,1,$warehouseActor);
check(count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.inventory_policy']))===1,'identical threshold not audited twice');
check((int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===8,'physical count sets inventory');
$manualInventory=new Inventory($db);
$manualInventory->adjust(2,$av,3,2,'manual',$warehouseActor);
$adjustAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_adjustment'])[0];
check(auditPair(json_decode($adjustAudit['changes'],true)['quantity'],'8','10')&&$adjustAudit['email']==='other@example.invalid','manual adjustment audit actor and quantities');
$manualInventory->adjust(2,$av,3,-2,'manual',$warehouseActor);
$manualReservations=new \KodPazar\Domain\Reservations($db);
$reservedBefore=(int)$db->one('SELECT reserved FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['reserved'];
$manualReservations->adjust(2,$av,3,1,$warehouseActor);
$reservationAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_reservation'])[0];
check(auditPair(json_decode($reservationAudit['changes'],true)['reserved'],(string)$reservedBefore,(string)($reservedBefore+1))&&$reservationAudit['email']==='other@example.invalid','manual reserve audit captures actor and quantities');
$manualReservations->adjust(2,$av,3,-1,$warehouseActor);
check(auditPair(json_decode(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_reservation'])[0]['changes'],true)['reserved'],(string)($reservedBefore+1),(string)$reservedBefore),'manual release audit');
try{$manualInventory->adjust(2,$av,3,1,(string)'manual',(int)$userId);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===8,'foreign adjustment actor rollback');
check(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.stock_reservation'])===[]||!in_array((int)$reservationAudit['id'],array_map('intval',array_column(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.stock_reservation']),'id')),true),'reservation audit tenant isolated');
$allocatedOrder=$orders->recordMany(2,'manual','ATTR-ORDER',[['variant_id'=>$av,'warehouse_id'=>0,'quantity'=>1,'price'=>'12']],[],'paid');
$line=$db->one('SELECT warehouse_id,unit_cost,vat_rate FROM order_line_details WHERE tenant_id=2 AND order_id=?',[$allocatedOrder]);
check((int)$line['warehouse_id']===3&&$line['unit_cost']==='4.50'&&$line['vat_rate']==='20.00','automatic warehouse allocation and variant cost snapshot');
$operations=new \KodPazar\Domain\CatalogOperations($db);
check(count($operations->search(2,['q'=>'ATTR-1']))===1,'catalog search matches SKU');
$operations->price(2,[$attributeProduct],'15');
check((int)$db->one("SELECT COUNT(*) n FROM variants WHERE tenant_id=2 AND product_id=? AND price=15",[$attributeProduct])['n']===4,'bulk price updates all variants');
$operations->active(2,$attributeProduct,false);
check(count($operations->search(2,['active'=>'0','q'=>'ATTR-1']))===1,'archive state and filter');
$orderOps=new \KodPazar\Domain\OrderOperations($db);
$opsUser=$warehouseActor;
$orderOps->stage(2,$allocatedOrder,$opsUser,'preparing');
$orderOps->note(2,$allocatedOrder,$opsUser,'Packing note');
$orderStageAudits=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.order_stage']);
check(count($orderStageAudits)===1&&(int)$orderStageAudits[0]['entity_id']===$allocatedOrder&&auditPair(json_decode($orderStageAudits[0]['changes'],true)['stage'],'new','preparing'),'order stage field audit');
$orderOps->stage(2,$allocatedOrder,$opsUser,'preparing');
$outsideActor=(int)$db->one('SELECT id FROM account_identities WHERE tenant_id=1 ORDER BY id LIMIT 1')['id'];
try{$orderOps->stage(2,$allocatedOrder,$outsideActor,'packed');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=true;}
check($denied&&$orderOps->detail(2,$allocatedOrder)['order']['stage']==='preparing','foreign actor cannot change order stage');
check(count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.order_stage']))===1,'repeat and rejected stage do not create audit');
check(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.order_stage'])===[],'order stage audit isolated');
check($orderOps->detail(2,$allocatedOrder)['order']['stage']==='preparing','order operations stage recorded');
try{$orderOps->stage(2,$allocatedOrder,$opsUser,'delivered');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'order cannot skip operation stage');
try{$orderOps->detail(1,$allocatedOrder);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'order detail isolated');
$returnRequests=new \KodPazar\Domain\ReturnRequests($db);
$allocatedItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=2 AND order_id=?',[$allocatedOrder])['id'];
$requestId=$returnRequests->create(2,$allocatedItem,1,'damaged','Fixture damage',$warehouseActor);
try{$returnRequests->create(2,$allocatedItem,1,'other','Duplicate');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'open return request reserves return quantity');
$returnRequests->advance(2,$requestId,$warehouseActor,'approve',false);
try{$returnRequests->advance(2,$requestId,$userId,'receive',false);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&$returnRequests->rows(2)[0]['status']==='approved'&&!\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.damage_return']),'invalid return actor leaves receipt and damage history unchanged');
$returnRequests->advance(2,$requestId,$warehouseActor,'receive',false);
$returnRequests->advance(2,$requestId,$warehouseActor,'complete',false,'attr-return-fixture');
$requestAudits=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.return_request']);
check(count($requestAudits)===4&&array_column($requestAudits,'email')===array_fill(0,4,'other@example.invalid'),'all four return stages attributed');
check(auditPair(json_decode($requestAudits[0]['changes'],true)['status'],'received','completed')&&auditPair(json_decode($requestAudits[3]['changes'],true)['status'],null,'requested')&&!str_contains(json_encode($requestAudits),'Fixture damage'),'return history preserves status without private description');
$receivedDamageAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.damage_return']);
check(count($receivedDamageAudit)===1&&auditPair(json_decode($receivedDamageAudit[0]['changes'],true)['damaged_quantity'],'0','1')&&$receivedDamageAudit[0]['email']==='other@example.invalid','damaged return receipt audit');
$refundAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.order_refund'])[0];
check(auditPair(json_decode($refundAudit['changes'],true)['refund_amount'],null,'12.00')&&$refundAudit['email']==='other@example.invalid'&&!str_contains($refundAudit['changes'],'attr-return-fixture'),'confirmed refund amount audited without reference');
check(!array_filter(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.return_request']),static fn($row)=>(int)$row['entity_id']===$requestId),'return request audit tenant isolated');
check($returnRequests->rows(2)[0]['status']==='completed','return workflow recorded');
check((int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===7,'damaged return does not increase sellable stock');
$expenses=new \KodPazar\Domain\Expenses($db);
$expenses->add(2,'advertising','25','2026-01-01','Fixture advertising');
check(count($expenses->rows(2))===1&&$expenses->rows(1)===[],'operating expenses tenant isolated');
$analytics=new \KodPazar\Domain\Analytics($db);
check(count($analytics->stock(2))===1&&count($analytics->sales(2,date('Y-m-d H:i:s',strtotime('-1 day')),'product'))>=1,'stock and product analytics use actual records');
$notify=new \KodPazar\Domain\Notifications($db);
$noticeUser=$db->one("SELECT id,tenant_id,role FROM account_identities WHERE tenant_id=1 AND role='owner' AND active=1 ORDER BY id LIMIT 1");
check($noticeUser!==null,'actual authorized owner fixture');
$notices=$notify->rows(1,$noticeUser);
check(count($notices)>0,'domain notifications available');
$notify->read(1,$noticeUser,(int)$notices[0]['id']);
check($notify->rows(1,$noticeUser)[0]['read_at']!==null,'notification read state saved');
try{$notify->read(2,$noticeUser,(int)$notices[0]['id']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'notification tenant scope');
$resources=new \KodPazar\Http\ApiResources($db,$config);
check(count($resources->rows(2,'attributes',0))===3,'API central attribute reads');
check(!in_array($attributeProduct,array_map('intval',array_column($resources->rows(1,'products',0),'id')),true),'API product tenant isolation');
$auditApiToken=$tokens->issue(2,'Audit API fixture',['products.write']);
$auditApiAuth=$tokens->authenticate('Bearer '.$auditApiToken,'products.write');
$auditApiId=(int)$auditApiAuth['id'];
$resources->mutate(2,'products','PATCH',['id'=>$attributeProduct,'name'=>'API updated product'], $auditApiId);
$apiHistory=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'api.products.patch']);
check((int)$apiHistory[0]['api_token_id']===$auditApiId&&!str_contains(json_encode($apiHistory),$auditApiToken),'API audit records numeric token identity without token material');
check(!in_array($auditApiId,array_map('intval',array_column(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'api.products.patch']),'api_token_id')),true),'API actor audit tenant isolation');
$fieldHistory=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.product','api_token_id'=>(string)$auditApiId]);
check(count($fieldHistory)===1&&(int)$fieldHistory[0]['api_token_id']===$auditApiId,'API field-level history carries authenticated token actor');
check(json_decode($fieldHistory[0]['changes'],true)['name']['after']==='API updated product','API actor linked to actual field change');
check(count(\KodPazar\Core\Audit::search($db,2,['api_token_id'=>(string)$auditApiId]))===2,'API token audit filter returns mutation and field details');
check(\KodPazar\Core\Audit::search($db,1,['api_token_id'=>(string)$auditApiId])===[],'API token filter tenant isolation');
$beforeApiAudit=count($apiHistory);
try{$resources->mutate(1,'products','PATCH',['id'=>$attributeProduct,'name'=>'Foreign API actor'],$auditApiId);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===401;}
check($denied,'foreign API actor rejected');
try{$resources->mutate(2,'stock','POST',['variant_id'=>$av,'warehouse_id'=>3,'quantity'=>1],$auditApiId);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===403;}
check($denied,'API mutation rechecks actor scope');
try{
    $db->transaction(function()use($db,$auditApiId,$attributeProduct){
        \KodPazar\Core\ApiAudit::within($db,2,$auditApiId,'products.write',function()use($db,$attributeProduct){
            \KodPazar\Core\AuditChanges::record($db,2,null,'product',$attributeProduct,['name'=>'Before'],['name'=>'Rollback actor']);
            throw new RuntimeException('Rollback API actor fixture');
        });
    });
    $denied=false;
}catch(RuntimeException $e){$denied=$e->getMessage()==='Rollback API actor fixture';}
check($denied&&count(\KodPazar\Core\Audit::search($db,2,['api_token_id'=>(string)$auditApiId]))===2,'API actor and field audit rolled back together');
$db->transaction(fn()=>\KodPazar\Core\AuditChanges::record($db,2,null,'product',$attributeProduct,['name'=>'Internal before'],['name'=>'Internal after']));
$internalAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.product'])[0];
check($internalAudit['api_token_id']===null,'API actor context cleared after rollback');
$tokens->revoke(2,$auditApiId);
try{$resources->mutate(2,'products','PATCH',['id'=>$attributeProduct,'name'=>'Revoked API actor'],$auditApiId);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===401;}
check($denied&&count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'api.products.patch']))===$beforeApiAudit,'revoked API actor cannot write and historical audit remains');

check($db->one('SELECT name FROM products WHERE tenant_id=2 AND id=?',[$attributeProduct])['name']==='API updated product','API partial product update');
$resources->mutate(2,'stock','POST',['variant_id'=>$av,'warehouse_id'=>3,'quantity'=>9]);
check((int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===9,'API physical stock count');
$apiRateToken=(new \KodPazar\Core\ApiTokens($db))->issue(1,'Rate fixture',['products.read']);
$rateAuth=(new \KodPazar\Core\ApiTokens($db))->authenticate('Bearer '.$apiRateToken,'products.read');
$rateClock=1700000000;
$traffic=new \KodPazar\Core\ApiTraffic($db,static function()use(&$rateClock): int{return $rateClock;});
check($traffic->allow((int)$rateAuth['id']),'API rate first request');
$db->execute('UPDATE api_rate_buckets SET requests=120 WHERE token_id=?',[$rateAuth['id']]);
check(!$traffic->allow((int)$rateAuth['id']),'API rate rejects over quota');
$rateClock+=60;
check($traffic->allow((int)$rateAuth['id']),'API quota resets at next minute');
check((int)$db->one('SELECT requests FROM api_rate_buckets WHERE token_id=?',[$rateAuth['id']])['requests']===1,'new bucket starts at one request');
$traffic->record($rateAuth,'products','GET',429);
$health=(new \KodPazar\Core\SystemHealth($db,$config))->snapshot(1);
check($health['pending']===0&&count($health['api'])===1,'system health API metadata');
check((new \KodPazar\Core\SystemHealth($db,$config))->snapshot(2)['api']===[],'system health tenant isolation');
$bulkCatalog=new \KodPazar\Domain\BulkCatalog($db,$config);
$copy=$bulkCatalog->duplicate(2,$attributeProduct,'ATTR-COPY');
check((int)$db->one('SELECT active FROM products WHERE tenant_id=2 AND id=?',[$copy])['active']===0,'copy is archived');
check((int)$db->one('SELECT COUNT(*) n FROM variants WHERE tenant_id=2 AND product_id=?',[$copy])['n']===4,'copy retains variations');
check((int)$db->one('SELECT COUNT(*) n FROM inventory i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE v.product_id=?',[$copy])['n']===0,'copy has no stock');
(new \KodPazar\Domain\CatalogRemoval($db))->products(2,[$copy]);
check(!$db->one('SELECT id FROM products WHERE id=?',[$copy]),'unused archived copy safely deleted');
try{(new \KodPazar\Domain\CatalogRemoval($db))->products(2,[$attributeProduct]);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'stock history prevents physical deletion');
$stockFile=$storage.'/stock-bulk.xlsx';
$stockTransfer=new \KodPazar\Domain\StockTransfer($db);
$avSku=$db->one('SELECT sku FROM variants WHERE id=?',[$av])['sku'];
\KodPazar\Domain\Xlsx::write($stockFile,[['sku','warehouse_id','quantity'],[$avSku,3,2]]);
$importBefore=(string)$db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity'];
$importAuditBefore=count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_count']));
check($stockTransfer->import(2,$stockFile,$warehouseActor)===1,'XLSX count applies');
$importAudits=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_count']);
check($importBefore!=='2'&&count($importAudits)===$importAuditBefore+1&&auditPair(json_decode($importAudits[0]['changes'],true)['quantity'],$importBefore,'2')&&$importAudits[0]['email']==='other@example.invalid','XLSX count records actor and previous quantity');
check((bool)$db->one("SELECT id FROM domain_events WHERE tenant_id=2 AND event_type='stock.low'"),'critical stock crossing event');
\KodPazar\Domain\Xlsx::write($stockFile,[['sku','warehouse_id','quantity'],[$avSku,3,6],['MISSING',3,7]]);
try{$stockTransfer->import(2,$stockFile,$warehouseActor);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied&&(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===2,'invalid XLSX rolls back count');
check(count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_count']))===count($importAudits),'invalid XLSX creates no count audit');
foreach(['0','03','3.0',(string)PHP_INT_MAX.'0'] as $invalidWarehouse){
    \KodPazar\Domain\Xlsx::write($stockFile,[['sku','warehouse_id','quantity'],[$avSku,3,6],[$avSku,$invalidWarehouse,7]]);
    try{$stockTransfer->import(2,$stockFile,$warehouseActor);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
    check($denied&&(int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===2,'invalid warehouse identifier rejects entire XLSX count');
}
check(count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.stock_count']))===count($importAudits),'invalid warehouse identifiers create no stock audit');
unlink($stockFile);
$mfaEmail='mfa-fixture@example.invalid';$mfaPassword='MfaFixturePassword123!';
$mfaUser=$accountCredentials->createStaff(2,$mfaEmail,$mfaPassword);
$mfa=new \KodPazar\Core\Mfa($db,$config['key']);$secret=\KodPazar\Core\Totp::generate();
$code=\KodPazar\Core\Totp::code($secret,intdiv(time(),30));
$codes=$mfa->enable($mfaUser,$mfaPassword,$secret,$code);
check(count($codes)===10&&$mfa->enabled($mfaUser),'MFA enrollment and recovery');
check(!$mfa->verify($mfaUser,$code),'MFA code replay denied');
check(!$mfa->verify($mfaUser,'bad')&&$mfa->verify($mfaUser,$codes[0])&&!$mfa->verify($mfaUser,$codes[0]),'MFA recovery code one use');
check(!str_contains($db->one('SELECT secret FROM personnel_mfa WHERE user_id=?',[$mfaUser])['secret'],$secret),'MFA secret encrypted');
$mfa->disable($mfaUser,$mfaPassword,$codes[1]);
check(!$mfa->enabled($mfaUser),'MFA removal requires valid recovery code');
$profiles=new \KodPazar\Core\UserProfile($db);$profiles->save($mfaUser,'Test user','123');
check($profiles->read($mfaUser)['display_name']==='Test user','profile display fields saved');
$bulkResult=$orderOps->bulkStage(2,$opsUser,[$allocatedOrder],'packed');
check($bulkResult['updated']===1&&!$bulkResult['errors'],'bulk operation stage');
$bulkStageAudits=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.order_stage']);
check(count($bulkStageAudits)===2&&auditPair(json_decode($bulkStageAudits[0]['changes'],true)['stage'],'preparing','packed'),'bulk operation shares field audit');
check(count($orderOps->bulkStage(1,$opsUser,[$allocatedOrder],'shipped')['errors'])===1,'bulk operation tenant isolation');
$period=new \KodPazar\Domain\PeriodComparison($db);
check((int)$period->compare(2,30)['current']['orders']>=1,'period comparison uses paid records');
$attributes->rename(2,'attribute_value',$red,'Crimson');
check((int)$db->one("SELECT COUNT(*) n FROM variants WHERE tenant_id=2 AND product_id=? AND JSON_UNQUOTE(JSON_EXTRACT(attributes,'$.Color'))='Crimson'",[$attributeProduct])['n']===2,'rename preserves central variant identity');
$attributes->rename(2,'attribute',$color,'Shade');
check((int)$db->one("SELECT COUNT(*) n FROM variants WHERE tenant_id=2 AND product_id=? AND JSON_UNQUOTE(JSON_EXTRACT(attributes,'$.Shade'))='Crimson'",[$attributeProduct])['n']===2,'attribute rename updates managed snapshot');
$damage=new \KodPazar\Domain\DamagedInventory($db);
check((int)$db->one('SELECT quantity FROM damaged_inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===1,'damaged physical return separately recorded');
$damage->move(2,$av,3,1,'quarantine',$warehouseActor);
check((int)$db->one('SELECT quantity FROM damaged_inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===2,'quarantine adds damaged stock');
$damage->move(2,$av,3,1,'recover',$warehouseActor);
$damage->move(2,$av,3,1,'writeoff',$warehouseActor);
foreach(['quarantine'=>['1','2'],'recover'=>['2','1'],'writeoff'=>['1','0']] as $damageAction=>$expectedDamage){
    $damageAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.damage_'.$damageAction]);
    check(count($damageAudit)===1&&auditPair(json_decode($damageAudit[0]['changes'],true)['damaged_quantity'],$expectedDamage[0],$expectedDamage[1])&&$damageAudit[0]['email']==='other@example.invalid','damage '.$damageAction.' audit');
}
$damageSellableAudits=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.damage_sellable']);
check(count($damageSellableAudits)===2,'quarantine and recover record sellable stock changes');
$damageBeforeFailure=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av]);
try{$damage->move(2,$av,3,1,'quarantine',$userId);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])===$damageBeforeFailure&&count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.damage_sellable']))===2,'foreign actor damage rollback');
check((int)$db->one('SELECT quantity FROM damaged_inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])['quantity']===0,'recover and writeoff preserve separate ledger');
$historic=\KodPazar\Domain\ReportPeriod::fromQuery(['from'=>'2000-01-01','to'=>'2000-01-02']);
$reports=new \KodPazar\Domain\FinancialReports($db);
check($reports->daily(2,$historic->start,$historic->end)===[],'report excludes payments after end');
check((int)$reports->totals(2,$historic->start,$historic->end)['orders']===0,'financial totals respect period end');
check((new \KodPazar\Domain\Analytics($db))->sales(2,$historic->start,'product',$historic->end)===[],'product analytics respect period end');
$reportDetails=(new \KodPazar\Domain\ReportDetails($db,$registry))->read(2,$historic);
check(count($reportDetails['daily'])===2&&array_sum(array_column($reportDetails['daily'],'orders'))===0,'detailed report zero days and historical boundary');
check($reportDetails['breakdowns']['Ürün']===[]&&$reportDetails['returnReport']===[],'detailed report excludes later sales and returns');
check(count($reportDetails['dailyComparison'])===2&&array_sum(array_column($reportDetails['dailyComparison'],'refund'))==0&&array_sum(array_column($reportDetails['dailyComparison'],'previous_returned_quantity'))===0,'historical return comparison excludes later records');
$comparisonEnd=(new DateTimeImmutable('tomorrow'))->format('Y-m-d H:i:s');
$comparisonStart=(new DateTimeImmutable('today'))->modify('-29 days')->format('Y-m-d H:i:s');
$returnPeriod=new \KodPazar\Domain\ReportPeriod($comparisonStart,$comparisonEnd,30);
$returnDetails=(new \KodPazar\Domain\ReportDetails($db,$registry))->read(2,$returnPeriod);
$expectedReturn=$db->one('SELECT COALESCE(SUM(refund_amount),0) refund,COALESCE(SUM(quantity),0) quantity FROM order_returns WHERE tenant_id=? AND created_at>=? AND created_at<?',[2,$comparisonStart,$comparisonEnd]);
check((int)$expectedReturn['quantity']>0,'return comparison fixture has recorded returns');
check(abs(array_sum(array_column($returnDetails['dailyComparison'],'refund'))-(float)$expectedReturn['refund'])<0.001&&array_sum(array_column($returnDetails['dailyComparison'],'returned_quantity'))===(int)$expectedReturn['quantity'],'comparison matches tenant return amounts and quantities');
check(array_sum(array_column($returnDetails['dailyComparison'],'previous_returned_quantity'))===0,'prior period excludes current returns');

$exportRows=\KodPazar\Domain\ReportExport::rows($historic,$reportDetails);
check(in_array(['Günlük satış ve iade'],$exportRows,true)&&in_array(['KDV oranına göre satış ve iade'],$exportRows,true)&&in_array(['Satılmayan aktif ürünler'],$exportRows,true),'advanced export includes report sections');
check(in_array(['2000-01-01',0.0,0.0,0.0,0.0],$exportRows,true),'advanced export preserves zero day');
check(in_array(['2000-01-01','1999-12-30',0.0,0.0,0.0,0.0,0.0,0.0,0.0,0.0],$exportRows,true),'advanced export includes return comparison values');
$sessionStore=new \KodPazar\Core\SessionStore($db);
$stamp=hash('sha256',$accountCredentials->hash($mfaUser));
$sessionToken=$sessionStore->issue($mfaUser,$stamp,'Fixture browser');
check($sessionStore->active($mfaUser,$sessionToken,$stamp),'registered session active');
$sessionRows=$sessionStore->rows($mfaUser,$sessionToken,$stamp);
check(count($sessionRows)===1&&(bool)$sessionRows[0]['current_session'],'own active session visible');
$sessionStore->revoke($userId,(int)$sessionRows[0]['id']);
check($sessionStore->active($mfaUser,$sessionToken,$stamp),'foreign user cannot revoke session');
$sessionStore->revoke($mfaUser,(int)$sessionRows[0]['id']);
check(!$sessionStore->active($mfaUser,$sessionToken,$stamp),'revoked session rejected');
$resetOwnerPassword='OwnerResetFixture123!';
$resetOwnerId=$accountCredentials->createOwner(2,'reset-owner@example.invalid',$resetOwnerPassword);
$resetActor=['id'=>$resetOwnerId,'tenant_id'=>2,'role'=>'owner'];
$resetSecret=\KodPazar\Core\Totp::generate();
$mfa->enable($mfaUser,$mfaPassword,$resetSecret,\KodPazar\Core\Totp::code($resetSecret,intdiv(time(),30)));
$resetStamp=hash('sha256',$accountCredentials->hash($mfaUser));
$resetSession=$sessionStore->issue($mfaUser,$resetStamp,'Staff reset fixture');
$staffReset=new \KodPazar\Core\StaffPasswordReset($db,$config['key']);
try{$staffReset->reset($resetActor,$staff,$resetOwnerPassword,'','ForeignReset123!');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'foreign staff password reset denied');
$staffReset->reset($resetActor,$mfaUser,$resetOwnerPassword,'','NewStaffPassword123!');
check(password_verify('NewStaffPassword123!',$accountCredentials->hash($mfaUser)),'owner reset changes staff credential');
check(!$sessionStore->active($mfaUser,$resetSession,$resetStamp)&&$mfa->enabled($mfaUser),'staff reset revokes sessions but preserves MFA');
$expiry=new \KodPazar\Domain\ReservationExpiry($db);
try{$orders->recordMany(2,'manual','ARCHIVED-ORDER-REJECT',[['variant_id'=>$av,'warehouse_id'=>3,'quantity'=>1,'price'=>'15']],[],'pending');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'archived product rejected for local order');
$operations->active(2,$attributeProduct,true);
$expiryBefore=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av]);
$pendingExpiry=$orders->recordMany(2,'manual','EXPIRY-FIXTURE',[['variant_id'=>$av,'warehouse_id'=>3,'quantity'=>1,'price'=>'15']],['reservation_minutes'=>'5'],'pending');
check(!$expiry->due(2,$pendingExpiry),'reservation not released before deadline');
$db->execute('UPDATE order_reservation_deadlines SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE tenant_id=2 AND order_id=?',[$pendingExpiry]);
check(!$expiry->due(1,$pendingExpiry),'reservation expiry tenant isolated');
try{$orders->transition(2,$pendingExpiry,'pay');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'expired reservation cannot become paid before worker cleanup');
check($expiry->tick()===1&&$expiry->tick()===0,'expired order reservation cancelled once');
$expiryAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.order_payment'])[0];
check((int)$expiryAudit['entity_id']===$pendingExpiry&&$expiryAudit['email']===null&&auditPair(json_decode($expiryAudit['changes'],true)['origin'],null,'expiry'),'automatic cancellation origin audited');
check($db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])===$expiryBefore,'expiry releases reserve without changing physical stock');
$pendingPaid=$orders->recordMany(2,'manual','EXPIRY-PAID-FIXTURE',[['variant_id'=>$av,'warehouse_id'=>3,'quantity'=>1,'price'=>'15']],['reservation_minutes'=>'5'],'pending');
$orders->transition(2,$pendingPaid,'pay');
check(!$db->one('SELECT order_id FROM order_reservation_deadlines WHERE tenant_id=2 AND order_id=?',[$pendingPaid]),'payment clears reservation deadline');
check(!$expiry->due(2,$pendingPaid),'paid order never expired');
$manual=new \KodPazar\Domain\ManualReservations($db);
$beforeTimed=$db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av]);
$timed=$manual->create(2,$av,3,1,5,$warehouseActor);
$timedAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.timed_reservation'])[0];
check((int)$timedAudit['entity_id']===$timed&&$timedAudit['email']==='other@example.invalid'&&auditPair(json_decode($timedAudit['changes'],true)['active'],null,'1'),'timed reservation creation audited');
try{$manual->release(2,$timed,false,$userId);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&$db->one('SELECT released_at FROM manual_reservations WHERE tenant_id=2 AND id=?',[$timed])['released_at']===null,'foreign release actor rollback');
try{(new \KodPazar\Domain\Reservations($db))->adjust(2,$av,3,-1);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'generic release cannot consume timed reserve');
check(!$manual->release(2,$timed,true),'timed reserve not due');
$db->execute('UPDATE manual_reservations SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE id=?',[$timed]);
check($manual->tick()===1&&$manual->tick()===0,'timed reserve expired once');
$expiryAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.timed_reservation_expiry']);
check(count($expiryAudit)===1&&(int)$expiryAudit[0]['entity_id']===$timed&&$expiryAudit[0]['email']===null&&auditPair(json_decode($expiryAudit[0]['changes'],true)['active'],'1','0'),'automatic expiration audited as system');
$manualTimed=$manual->create(2,$av,3,1,5,$warehouseActor);
check($manual->release(2,$manualTimed,false,$warehouseActor)&&!$manual->release(2,$manualTimed,false,$warehouseActor),'manual timed release idempotent');
$releaseAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.timed_reservation'])[0];
check((int)$releaseAudit['entity_id']===$manualTimed&&$releaseAudit['email']==='other@example.invalid'&&auditPair(json_decode($releaseAudit['changes'],true)['active'],'1','0'),'manual timed release audit');
check($db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=2 AND variant_id=? AND warehouse_id=3',[$av])===$beforeTimed,'timed reserve leaves physical stock unchanged');
$refundItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=2 AND order_id=?',[$pendingPaid])['id'];
try{$returnService->record(2,$pendingPaid,$refundItem,1,false,'refund-cap',null,'16.00');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'refund amount exceeds line ceiling');
$partial=$returnService->record(2,$pendingPaid,$refundItem,1,false,'partial-value',null,'5.50');
check($db->one('SELECT refund_amount FROM order_returns WHERE id=?',[$partial])['refund_amount']==='5.50','confirmed partial refund amount stored');
check($partial===$returnService->record(2,$pendingPaid,$refundItem,1,false,'partial-value',null,'5.50'),'partial refund idempotent');
(new \KodPazar\Domain\WarehouseOperations($db))->countStock(2,$av,3,10);
$discountOrder=$orders->recordMany(2,'manual','DISCOUNT-FIXTURE',[['variant_id'=>$av,'warehouse_id'=>3,'quantity'=>1,'price'=>'10','vat_rate'=>'20'],['variant_id'=>$av,'warehouse_id'=>3,'quantity'=>2,'price'=>'10','vat_rate'=>'20']],['discount'=>'3.01','commission'=>'1.01','shipping_cost'=>'2.00'],'paid');
$allocated=$db->one('SELECT SUM(discount) discount,SUM(commission) commission,SUM(shipping_cost) shipping FROM order_line_adjustments WHERE tenant_id=2 AND order_id=?',[$discountOrder]);
$shippingCosts=(new \KodPazar\Domain\ShippingReport($db,$registry))->read(2,$shippingStart,$shippingEnd)['cost'];
$expectedShipping=$db->one("SELECT COALESCE(SUM(d.shipping_cost),0) cost FROM order_details d JOIN orders o ON o.tenant_id=d.tenant_id AND o.id=d.order_id WHERE d.tenant_id=2 AND o.status='paid' AND d.paid_at>=? AND d.paid_at<?",[$shippingStart,$shippingEnd]);
check((float)$shippingCosts['cost']===(float)$expectedShipping['cost']&&(float)$shippingCosts['cost']>=2.0,'shipping costs counted once per paid order');
check($allocated['discount']==='3.01'&&$allocated['commission']==='1.01'&&$allocated['shipping']==='2.00','adjustments distribute every kurus');
check($db->one('SELECT total FROM orders WHERE id=?',[$discountOrder])['total']==='26.99','discounted order total');
$discItem=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=2 AND order_id=? AND quantity=1',[$discountOrder])['id'];
$discRefund=$returnService->record(2,$discountOrder,$discItem,1,false,'discount-refund');
$discLine=$db->one('SELECT discount FROM order_line_adjustments WHERE item_id=?',[$discItem]);
check(\KodPazar\Domain\Money::minor($db->one('SELECT refund_amount FROM order_returns WHERE id=?',[$discRefund])['refund_amount'])===1000-\KodPazar\Domain\Money::minor($discLine['discount']),'refund ceiling includes allocated discount');
$vatReport=(new \KodPazar\Domain\FinanceBreakdown($db,$registry))->vat(2,'2000-01-01','2099-01-01');
check(count($vatReport)>0&&isset($vatReport[0]['net_vat']),'VAT report groups historical rates');
$noticeRole=$roles->save(2,0,'Stock notifications',['inventory.read']);
$roles->assign(2,$mfaUser,$noticeRole);
$noticeActor=['id'=>$mfaUser,'tenant_id'=>2,'role'=>'staff','permissions'=>['inventory.read']];
$prefs=new \KodPazar\Domain\NotificationPreferences($db);
$prefs->save(2,$noticeActor,['stock.low'],['stock.low']);
$db->transaction(fn()=>(new \KodPazar\Domain\Events($db))->emit(2,'stock.low',['variant_id'=>$av,'available'=>1,'minimum'=>2]));
check(count((new \KodPazar\Domain\Notifications($db))->rows(2,$noticeActor))>0,'notification preference retained');
$emails=[];
$mail=new \KodPazar\Domain\NotificationMail($db);
check($mail->tick(function($recipient,$subject,$body)use(&$emails){$emails[]=$recipient;return true;})===1,'opted-in notification accepted by fixture mail transport');
check($mail->tick(fn()=>true)===0&&$emails===[$mfaEmail],'notification delivery not repeated');
if($mode==='saas'){
    $db->execute("UPDATE subscriptions SET ends_at=DATE_ADD(NOW(),INTERVAL 3 DAY) WHERE tenant_id=2");
    $reminders=new \KodPazar\Domain\SubscriptionReminders($db);
    check($reminders->tick()>=1&&$reminders->tick()===0,'subscription expiry reminder idempotent');
}
$customerAuditActor=(int)$db->one("SELECT id FROM account_identities WHERE tenant_id=2 AND email='other@example.invalid'")['id'];
$customerBook=new \KodPazar\Domain\CustomerBook($db);
$customer=$customerBook->save(2,0,['customer_name'=>'Fixture customer','customer_email'=>'customer@example.invalid']);
$address=$customerBook->address(2,$customer,0,['label'=>'Office','billing_address'=>'Old billing','shipping_address'=>'Old delivery']);
$customerOrder=$orders->recordMany(2,'manual','CUSTOMER-FIXTURE',[['variant_id'=>$av,'warehouse_id'=>3,'quantity'=>1,'price'=>'10']],['customer_address_id'=>$address],'pending');
$customerBook->address(2,$customer,$address,['label'=>'Office','billing_address'=>'New billing','shipping_address'=>'New delivery'],$customerAuditActor);
$customerAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.customer_address']);
$addressDiff=json_decode($customerAudit[0]['changes'],true,32,JSON_THROW_ON_ERROR);
check($addressDiff['billing_address']===['redacted'=>true]&&$addressDiff['shipping_address']===['redacted'=>true]&&!str_contains($customerAudit[0]['changes'],'New delivery'),'address audit records change without copying personal data');
$customerBook->save(2,$customer,['customer_name'=>'Fixture customer','customer_email'=>'changed@example.invalid'],$customerAuditActor);
$customerAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.customer']);
check(json_decode($customerAudit[0]['changes'],true)['customer_email']===['redacted'=>true]&&!str_contains($customerAudit[0]['changes'],'changed@example.invalid'),'customer email audit redacted');
$countAddressAudit=count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.customer_address']));
$customerBook->address(2,$customer,$address,['label'=>'Office','billing_address'=>'New billing','shipping_address'=>'New delivery'],$customerAuditActor);
check(count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.customer_address']))===$countAddressAudit,'address no-op does not write audit');
try{$customerBook->address(2,$customer,$address,['label'=>'Office','billing_address'=>'Rollback billing','shipping_address'=>'Rollback delivery'],$staff);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&$customerBook->snapshot(2,$address)['shipping_address']==='New delivery'&&count(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.customer_address']))===$countAddressAudit,'foreign audit actor rolls back address and audit');
check($db->one('SELECT shipping_address FROM order_details WHERE tenant_id=2 AND order_id=?',[$customerOrder])['shipping_address']==='Old delivery','order keeps original customer address snapshot');
try{$customerBook->snapshot(1,$address);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'customer address tenant isolated');
$customerBook->toggle(2,'customer',$customer,$customerAuditActor);
$customerAudit=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.customer']);
$activeDiff=json_decode($customerAudit[0]['changes'],true)['active'];
check($activeDiff['before']==='1'&&$activeDiff['after']==='0','customer deactivation audit');
try{$customerBook->toggle(1,'customer',$customer);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'foreign customer toggle denied');
$brands=new \KodPazar\Domain\Brands($db);
$auditBrand=$brands->save(2,null,'Audit brand old',$customerAuditActor);
$brands->save(2,$auditBrand,'Audit brand new',$customerAuditActor);
$brandHistory=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.brand']);
$brandDiff=json_decode($brandHistory[0]['changes'],true)['name'];
check($brandDiff['before']==='Audit brand old'&&$brandDiff['after']==='Audit brand new','brand change audit recorded');
try{$brands->save(1,$auditBrand,'Foreign rename',$staff);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'foreign brand update denied');
try{$customerBook->snapshot(2,$address);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'inactive customer cannot be selected');
$orders->transition(2,$customerOrder,'cancel');
$retention=new \KodPazar\Core\AuditRetention($db);
$db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail,created_at) VALUES(1,NULL,'fixture.old','old',DATE_SUB(NOW(),INTERVAL 500 DAY))");
$oldAudit=$db->id();
$db->execute("INSERT INTO audit_changes(audit_id,entity,entity_id,changes) VALUES(?, 'product', 1, ?)",[$oldAudit,'{"price":{"before":"1","after":"2"}}']);
check($retention->run(365)['eligible']>=1&&$db->one('SELECT id FROM audit_log WHERE id=?',[$oldAudit])!==null,'audit retention dry run');
try{$retention->run(365,true);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'audit purge requires maintenance');
\KodPazar\Core\Maintenance::set(true);
try{
    try{\KodPazar\Core\Maintenance::enter();$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===503;}
    check($denied,'maintenance blocks entry');
    check($retention->run(365,true)['deleted']>=1&&!$db->one('SELECT id FROM audit_log WHERE id=?',[$oldAudit]),'audit retention applies bounded purge');
    check((bool)$db->one("SELECT id FROM audit_log WHERE action='system.audit_retention'"),'audit purge recorded');
    check(!$db->one('SELECT audit_id FROM audit_changes WHERE audit_id=?',[$oldAudit]),'audit retention cascades change details');
}finally{\KodPazar\Core\Maintenance::set(false);}
$maintenance=\KodPazar\Core\Maintenance::enter();check(is_resource($maintenance),'maintenance disabled permits entry');fclose($maintenance);
$depManifest=['id'=>'dep-base','name'=>'Dependency base','type'=>'marketplace','version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0','entrypoint'=>'adapter.php','capabilities'=>[],'fields'=>[]];
$childManifest=array_replace($depManifest,['id'=>'dep-child','name'=>'Dependency child','dependencies'=>['dep-base'=>['min'=>'1.0.0','max_exclusive'=>'2.0.0']]]);
try{\KodPazar\Modules\Dependencies::candidate($db,$childManifest);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'missing installed dependency rejected');
foreach([$depManifest,$childManifest] as $m){
    \KodPazar\Modules\Dependencies::candidate($db,$m);
    $db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,1,1)',[$m['id'],$m['name'],$m['type'],$m['version'],json_encode($m)]);
    if($mode==='saas')$db->execute('INSERT INTO plan_modules(plan_id,module_id) VALUES(1,?)',[$m['id']]);
}
try{$registry->toggle(1,'dep-child',true);$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'tenant dependency activation order');
$registry->toggle(1,'dep-base',true);$registry->toggle(1,'dep-child',true);
check(in_array('dep-child',array_column($registry->available(1),'id'),true),'entitled active dependency visible');
try{$manager->change('dep-base','deactivate');$denied=false;}catch(Throwable $e){$denied=true;}
check($denied,'active dependent prevents global deactivation');
$lifecycleLock=fopen(\KodPazar\Core\Config::directory().'/modules.lock','c');
check($lifecycleLock&&flock($lifecycleLock,LOCK_EX|LOCK_NB),'fixture owns module lifecycle lock');
try{
    try{$manager->change('dep-child','deactivate');$denied=false;}catch(RuntimeException $e){$denied=str_contains($e->getMessage(),'modül yönetim işlemi');}
    check($denied&&(int)$db->one("SELECT active FROM modules WHERE id='dep-child'")['active']===1,'concurrent lifecycle change cannot mutate active module');
}finally{flock($lifecycleLock,LOCK_UN);fclose($lifecycleLock);}
$registry->toggle(1,'dep-child',false);$registry->toggle(1,'dep-base',false);
$manager->change('dep-child','deactivate');$manager->change('dep-base','deactivate');
$db->execute("UPDATE modules SET installed=0 WHERE id IN ('dep-base','dep-child')");
$backupKey=bin2hex(random_bytes(32));
\KodPazar\Core\Maintenance::set(true);
try{
    $archive=(new \KodPazar\Core\InstallationBackup())->create('ci-fixture',$backupKey);
    check(is_file($archive)&&substr(file_get_contents($archive),0,10)==="KPBACKUP1\n",'encrypted installation backup created');
    $restoredDb='kodpazar_restore_fixture';
    $db->pdo->exec('CREATE DATABASE '.$restoredDb.' CHARACTER SET utf8mb4');
    $restoreConfig=$config;$restoreConfig['database']=$restoredDb;
    $restoreStorage=$storage.'-restore';
    putenv('KODPAZAR_STORAGE='.$restoreStorage);
    try{
        \KodPazar\Core\Maintenance::set(true);
        (new \KodPazar\Core\InstallationBackup())->restore($archive,$restoreConfig,$backupKey);
        $restored=new \KodPazar\Core\Database(\KodPazar\Core\Config::read());
        check(\KodPazar\Core\Config::read()['key']===$config['key'],'backup preserves application encryption key');
        check($restored->one('SELECT COUNT(*) n FROM products')===$db->one('SELECT COUNT(*) n FROM products'),'restored product count matches');
        check($restored->one('SELECT COUNT(*) n FROM order_items')===$db->one('SELECT COUNT(*) n FROM order_items'),'restored order rows match');
        (new \KodPazar\Core\ProviderObservationGuards($restored))->verifyBackup();
        check($restored->all('SELECT tenant_id,connection_id,external_id,job_id,payload_hash FROM provider_order_observations ORDER BY tenant_id,connection_id,external_id,job_id')===$db->all('SELECT tenant_id,connection_id,external_id,job_id,payload_hash FROM provider_order_observations ORDER BY tenant_id,connection_id,external_id,job_id'),'restored observations preserve identities and hashes with database guards');

        check($restored->one('SELECT content FROM fulfillment_files LIMIT 1')===$db->one('SELECT content FROM fulfillment_files LIMIT 1'),'binary document archive preserved');
        check(is_file($restoreStorage.'/module-public.key'),'module public verification key restored');
        check(\KodPazar\Core\Maintenance::enabled(),'restored instance stays in maintenance');
        try{(new \KodPazar\Core\InstallationBackup())->restore($archive,$restoreConfig,$backupKey);$denied=false;}catch(Throwable $e){$denied=true;}
        check($denied,'restore refuses existing installation');
        unset($restored);
    }finally{
        putenv('KODPAZAR_STORAGE='.$storage);
        \KodPazar\Core\BackupFiles::clean($restoreStorage);
        $db->pdo->exec('DROP DATABASE '.$restoredDb);
    }
    unlink($archive);
}finally{\KodPazar\Core\Maintenance::set(false);}
$outbound=new \KodPazar\Domain\OutboundWebhooks($db,$config);
$webhookSecret=$outbound->create(2,'Fixture receiver','https://hooks.example.com/events',['stock.low']);
$webhook=$outbound->rows(2)[0];
check(!isset($webhook['secret'])&&strlen($webhookSecret)===64,'outbound signing key shown once');
$db->transaction(fn()=>(new \KodPazar\Domain\Events($db))->emit(2,'stock.low',['variant_id'=>$av,'available'=>1,'minimum'=>2,'customer_name'=>'not forwarded']));
$delivery=new \KodPazar\Domain\OutboundDelivery($db,$config);$attempts=[];
$transport=function($url,$body,$headers)use(&$attempts,$webhookSecret){
    $map=[];foreach($headers as $h){[$k,$v]=explode(': ',$h,2);$map[$k]=$v;}
    check(hash_equals(\KodPazar\Domain\OutboundDelivery::signature($webhookSecret,$map['X-KP-Timestamp'],$body),$map['X-KP-Signature']),'outbound HMAC signature valid');
    check(!str_contains($body,'customer_name'),'outbound payload strips unknown fields');
    $attempts[]=json_decode($body,true)['delivery_id'];
    return count($attempts)===1?503:204;
};
check($delivery->tick($transport)===0,'temporary webhook failure retried');
$db->execute("UPDATE outbound_deliveries SET available_at=NOW() WHERE tenant_id=2");
check($delivery->tick($transport)===1&&$attempts[0]===$attempts[1],'webhook retry preserves delivery identity');
check($outbound->deliveries(1)===[],'webhook tenant isolation');
$outbound->disable(2,(int)$webhook['id']);
$db->transaction(fn()=>(new \KodPazar\Domain\Events($db))->emit(2,'stock.low',['variant_id'=>$av]));
check($delivery->tick(fn()=>204)===0,'disabled webhook receives no new events');
$obligations=new \KodPazar\Domain\FinanceObligations($db);
$payments=new \KodPazar\Domain\FinancePayments($db);
$obligation=$obligations->create(2,'receivable','FIN-FIXTURE','Fixture customer','100.00','2020-01-01','Independent receivable');
check($obligation===$obligations->create(2,'receivable','FIN-FIXTURE','Fixture customer','100.00','2020-01-01','Independent receivable'),'obligation idempotency');
$payment=$payments->record(2,$obligation,'PAY-FIXTURE','40.00','2020-01-01','bank');
check($payment===$payments->record(2,$obligation,'PAY-FIXTURE','40.00','2020-01-01','bank'),'payment idempotency');
try{$payments->record(2,$obligation,'PAY-OVER','60.01','2020-01-01','cash');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'payment cannot exceed outstanding amount');
try{$payments->record(1,$obligation,'PAY-CROSS','1.00','2020-01-01','cash');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied&&$obligations->rows(1)===[],'finance tenant isolation');
check($obligations->totals(2)[0]['overdue']==='60.00','overdue balance calculated');
$payments->record(2,$obligation,'PAY-FINAL','60.00','2020-01-02','cash');
check($obligations->rows(2)[0]['remaining']==='0.00','partial payments settle obligation');
$payable=$obligations->create(2,'payable','FIN-PAYABLE','Fixture supplier','20.00','2020-01-02','Independent payable');
$payments->record(2,$payable,'PAY-OUT','20.00','2020-01-02','bank');
check(count($payments->rows(2))===3,'receipts and payments recorded independently');
$ledger=new \KodPazar\Domain\FinanceLedger($db);
$ledgerData=$ledger->read(2,['ledger_direction'=>'receivable','ledger_state'=>'settled','ledger_q'=>'FIN-FIXTURE']);
check(count($ledgerData['obligations'])===1&&count($ledgerData['payments'])===2,'ledger filters apply consistently to obligations and payments');
check($ledger->read(1,['ledger_q'=>'FIN-FIXTURE'])['obligations']===[],'ledger tenant isolation');
check($ledger->read(2,['ledger_q'=>'%'])['obligations']===[],'ledger search treats wildcard literally');
$ledgerRows=\KodPazar\Domain\FinanceLedger::exportRows($ledgerData);
check(in_array(['Alacak','FIN-FIXTURE','Fixture customer','2020-01-01',100.0,100.0,0.0],$ledgerRows,true),'ledger export retains numeric amounts');
try{$ledger->read(2,['ledger_state'=>'bad']);$denied=false;}catch(InvalidArgumentException $e){$denied=true;}
check($denied,'ledger invalid filter rejected');

if($mode==='saas'){
    $metrics=new \KodPazar\Domain\SaasMetrics($db,$config);
    $usage=$metrics->usage(1);$other=$metrics->usage(2);
    check((int)$usage['id']===1&&(int)$other['id']===2,'SaaS usage scoped to requested tenant');
    check((int)$usage['products']===(int)$db->one('SELECT COUNT(*) n FROM products WHERE tenant_id=1')['n'],'SaaS product count matches limit contract');
    check((int)$usage['connections']===(int)$db->one('SELECT COUNT(*) n FROM connections WHERE tenant_id=1 AND active=1')['n'],'SaaS active connection count');
    check((int)$other['api_tokens']===(int)$db->one('SELECT COUNT(*) n FROM api_tokens WHERE tenant_id=2 AND revoked_at IS NULL')['n'],'SaaS API usage excludes revoked');
    check(count($metrics->collections())===12,'SaaS collections include empty months');
    $months=$metrics->collections();$last=end($months);
    $expected=$db->one("SELECT COALESCE(SUM(amount),0) amount,COUNT(*) payments FROM subscription_payments WHERE status='confirmed' AND DATE_FORMAT(confirmed_at,'%Y-%m')=?",[$last['month_key']]);
    check((string)$last['amount']===(string)$expected['amount']&&(int)$last['payments']===(int)$expected['payments'],'SaaS collections exclude pending and cancelled');
    check(count($metrics->firms(1))>=1&&(int)$metrics->firms(1)[0]['id']>1,'SaaS firms cursor pagination');
    $usage['product_limit']=0;
    check(\KodPazar\Domain\SaasMetrics::resources($usage)['products']['over'],'SaaS reduced limit displays overage');
    $usage['product_limit']=null;
    check(!\KodPazar\Domain\SaasMetrics::resources($usage)['products']['over'],'SaaS unlimited resource no overage');
    check((int)$metrics->overview()['firms']===(int)$db->one('SELECT COUNT(*) n FROM tenants')['n'],'SaaS overview real firms');
}else{
    try{new \KodPazar\Domain\SaasMetrics($db,$config);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
    check($denied,'SaaS metrics unavailable in personal mode');
}

$auditCategories=new \KodPazar\Domain\Categories($db);
$auditCategory=$auditCategories->save(1,null,'Audit old category',null);
$auditActor=(int)$db->one('SELECT id FROM account_identities WHERE tenant_id=1 ORDER BY id LIMIT 1')['id'];
$auditCategories->save(1,$auditCategory,'Audit new category',null,$auditActor);
$auditRows=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.category']);
$categoryDiff=json_decode($auditRows[0]['changes'],true)['name'];
check($categoryDiff['before']==='Audit old category'&&$categoryDiff['after']==='Audit new category','category audit before and after');
check((int)$db->one('SELECT user_id FROM audit_log WHERE id=?',[$auditRows[0]['id']])['user_id']===$auditActor,'audit actor identity');
$auditCategories->save(1,$auditCategory,'Audit new category',null,$auditActor);
check(count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.category']))===count($auditRows),'no-op has no change audit');
try{$auditCategories->save(1,$auditCategory,'Rollback category',$auditCategory,$auditActor);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
check($denied&&count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.category']))===count($auditRows),'failed category change rolls back audit');
check(\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.category'])===[],'audit change tenant isolation');
$companyHistory=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.company']);
check($companyHistory&&json_decode($companyHistory[0]['changes'],true)['email']===['redacted'=>true],'company changes redact contact content');
$fixtureProduct=$db->one("SELECT * FROM products WHERE tenant_id=1 AND sku='X1'");
$cat->update(1,(int)$fixtureProduct['id'],['price'=>'23.45']+$fixtureProduct,$auditActor);
$history=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.product']);
check(json_decode($history[0]['changes'],true)['price']['after']==='23.45','product price change recorded');
$auditWarehouses=new \KodPazar\Domain\WarehouseOperations($db);
$auditWarehouse=$auditWarehouses->rows(1)[0];
$auditPriority=(int)$auditWarehouse['priority']+1;
$auditWarehouses->save(1,(int)$auditWarehouse['id'],['priority'=>$auditPriority,'phone'=>'fixture-private-phone']+$auditWarehouse,$auditActor);
$warehouseHistory=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.warehouse']);
$warehouseDiff=json_decode($warehouseHistory[0]['changes'],true);
check($warehouseDiff['priority']['after']===(string)$auditPriority&&$warehouseDiff['phone']===['redacted'=>true]&&!str_contains($warehouseHistory[0]['changes'],'fixture-private-phone'),'warehouse audit priority and redaction');
$foreignWarehouseHistory=\KodPazar\Core\Audit::search($db,2,['action_filter'=>'change.warehouse']);
check(!array_filter($foreignWarehouseHistory,static fn($entry)=>(int)$entry['entity_id']===(int)$auditWarehouse['id']),'warehouse audit tenant isolation');
try{$auditWarehouses->save(2,(int)$auditWarehouse['id'],$auditWarehouse);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'foreign warehouse profile write rejected');
$auditVariant=$db->one('SELECT * FROM variants WHERE tenant_id=1 AND product_id=? ORDER BY id LIMIT 1',[$fixtureProduct['id']]);
$cat->updateVariant(1,(int)$fixtureProduct['id'],(int)$auditVariant['id'],['price'=>'24.56']+$auditVariant,$auditActor);
$variantHistory=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.variant']);
check(json_decode($variantHistory[0]['changes'],true)['price']['after']==='24.56','variant price change recorded');
$ops=new \KodPazar\Domain\CatalogOperations($db);
$ops->price(1,[(int)$fixtureProduct['id']],'25.67',$auditActor);
check(json_decode(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.product'])[0]['changes'],true)['price']['after']==='25.67','bulk price product audit');
check(json_decode(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.variant'])[0]['changes'],true)['price']['after']==='25.67','bulk price variant audit');
$priorCount=count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.product']));
try{$ops->price(1,[(int)$fixtureProduct['id'],2147483647],'26.78',$auditActor);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied&&count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.product']))===$priorCount&&$db->one('SELECT price FROM products WHERE tenant_id=1 AND id=?',[$fixtureProduct['id']])['price']==='25.67','bulk rollback restores price and audit');
$auditedAttributes=new \KodPazar\Domain\Attributes($db);
$auditedAttribute=$auditedAttributes->create(1,'Audit attribute old',false);
$auditedAttributes->rename(1,'attribute',$auditedAttribute,'Audit attribute new',$auditActor);
check(json_decode(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.attribute'])[0]['changes'],true)['name']['after']==='Audit attribute new','attribute rename audited');
$apiCatalog=new \KodPazar\Http\ApiResources($db,$config);
$specService=new \KodPazar\Domain\ProductSpecs($db);
$specProduct=(int)$fixtureProduct['id'];
$priorSpecs=$specService->read(1,$specProduct);
$specService->save(1,$specProduct,['vat_rate'=>'20','weight'=>'2.500','desi'=>'4']);
$apiCatalog->mutate(1,'products','PATCH',['id'=>$specProduct,'specs'=>['desi'=>'6']]);
$updatedSpecs=$specService->read(1,$specProduct);
check((float)$updatedSpecs['vat_rate']===20.0&&(float)$updatedSpecs['weight']===2.5&&(float)$updatedSpecs['desi']===6.0,'API partial specs preserve omitted values');
$specService->save(1,$specProduct,$priorSpecs);
$transferVariant=(int)$auditVariant['id'];
$transferBefore=[];
foreach([1,2] as $warehouse)$transferBefore[$warehouse]=(int)($db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=?',[$transferVariant,$warehouse])['quantity']??0);
$manualInventory->adjust(1,$transferVariant,1,2,'manual',$auditActor);
$transferAuditBefore=count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.stock_transfer']));
$manualInventory->transfer(1,$transferVariant,1,2,1,$auditActor);
$transferAudits=\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.stock_transfer']);
check(count($transferAudits)===$transferAuditBefore+2,'transfer records both warehouse changes');
check(str_contains($transferAudits[0]['detail'],'warehouse_id=2')&&auditPair(json_decode($transferAudits[0]['changes'],true)['quantity'],(string)$transferBefore[2],(string)($transferBefore[2]+1)),'transfer destination audit');
check(str_contains($transferAudits[1]['detail'],'warehouse_id=1')&&auditPair(json_decode($transferAudits[1]['changes'],true)['quantity'],(string)($transferBefore[1]+2),(string)($transferBefore[1]+1)),'transfer source audit');
try{$manualInventory->transfer(1,$transferVariant,2,1,1,$warehouseActor);$denied=false;}catch(LogicException $e){$denied=true;}
check($denied&&count(\KodPazar\Core\Audit::search($db,1,['action_filter'=>'change.stock_transfer']))===count($transferAudits)&& (int)$db->one('SELECT quantity FROM inventory WHERE tenant_id=1 AND variant_id=? AND warehouse_id=2',[$transferVariant])['quantity']===$transferBefore[2]+1,'foreign transfer actor leaves both stock and audit unchanged');
$manualInventory->transfer(1,$transferVariant,2,1,1,$auditActor);
$manualInventory->adjust(1,$transferVariant,1,-2,'manual',$auditActor);
if(getenv('KP_BROWSER_FIXTURE')==='1'){
    if($mode==='saas'){
        $adminSecret=\KodPazar\Core\Totp::generate();
        $codes=(new \KodPazar\Core\Mfa($db,$config['key']))->enable($userId,'ChangedPassword123!',$adminSecret,\KodPazar\Core\Totp::code($adminSecret,intdiv(time(),30)));
        file_put_contents($storage.'/admin-browser-code',$codes[0],LOCK_EX);chmod($storage.'/admin-browser-code',0600);
        $accountCredentials->createOwner(1,'tenant@example.invalid','BrowserPassword123!');
        // The HTTP catalog fixture needs room for creation and the duplicate-SKU conflict after limit tests.
        $db->execute('UPDATE plans SET product_limit=product_limit+2 WHERE id=(SELECT plan_id FROM subscriptions WHERE tenant_id=1)');
    }
    $browserToken=(new \KodPazar\Core\ApiTokens($db))->issue(1,'Browser',['products.read']);
    file_put_contents($storage.'/browser-token',$browserToken,LOCK_EX);
    $readScopes=array_values(array_filter(\KodPazar\Core\ApiTokens::SCOPES,fn($s)=>str_ends_with($s,'.read')));
    $fullToken=(new \KodPazar\Core\ApiTokens($db))->issue(1,'HTTP resources',array_merge($readScopes,['products.write','variants.write','categories.write','attributes.write','brands.write','warehouses.write','stock.write','orders.write','returns.write','documents.write','shipments.write']));
    file_put_contents($storage.'/browser-full-token',$fullToken,LOCK_EX);chmod($storage.'/browser-full-token',0600);
    chmod($storage.'/browser-token',0600);
}
// Session 4 regression tests run after prior financial/shipment count assertions.
$coverageService=new \KodPazar\Domain\ShipmentCoverage($db);
$beforePartReturn=$coverageService->rows(1,$partOrder)[0];
check((int)$beforePartReturn['delivered']===2&&(int)$beforePartReturn['remaining']===0,'confirmed delivered package consumes quantity');
$partRefund=$returnService->record(1,$partOrder,$partItem,1,true,'session4-delivered-refund');
check((int)$db->one('SELECT delivered_quantity FROM return_shipment_coverage WHERE return_id=?',[$partRefund])['delivered_quantity']===1,'delivered refund attributed to package coverage');
$afterPartReturn=$coverageService->rows(1,$partOrder)[0];
check((int)$afterPartReturn['delivered_returns']===1&&(int)$afterPartReturn['unshipped_returns']===0&&(int)$afterPartReturn['remaining']===0,'delivered refund not double counted as unshipped');
check($returnService->record(1,$partOrder,$partItem,1,true,'session4-delivered-refund')===$partRefund,'covered refund idempotent');
$inv->adjust(1,$v,1,5,'fixture');
$session4Details=['customer_name'=>'Session four','customer_phone'=>'123','shipping_address'=>'Address','shipping_city'=>'City','shipping_district'=>'District','discount'=>'1.01'];
$session4Lines=[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>4,'price'=>'10','vat_rate'=>'20']];
$session4Order=$orders->recordMany(1,'manual','SESSION4-PARTIAL',$session4Lines,$session4Details,'paid');
check($orders->recordMany(1,'manual','SESSION4-PARTIAL',$session4Lines,$session4Details,'paid')===$session4Order,'same creation fingerprint idempotent');
$conflictLines=$session4Lines;$conflictLines[0]['quantity']=3;
try{$orders->recordMany(1,'manual','SESSION4-PARTIAL',$conflictLines,$session4Details,'paid');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'same reference different order rejected');
$session4Item=(int)$db->one('SELECT id FROM order_items WHERE tenant_id=1 AND order_id=?',[$session4Order])['id'];
$session4Request=$returnWorkflow->create(1,$session4Item,1,'other','Fixture');
check((int)$parts->candidates(1,$session4Order)[0]['remaining']===0,'open return holds shipment candidate');
$returnWorkflow->advance(1,$session4Request,(int)$tariffActor['id'],'reject',false);
check((int)$parts->candidates(1,$session4Order)[0]['remaining']===4,'rejected request releases shipment hold');
try{$parts->create(1,'shipping-fixture',$shipAccount,$session4Order,[$session4Item=>2],'1','0');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'uninstalled carrier cannot create package');
$manager->install($shippingArchive,base64_encode(sodium_crypto_sign_detached(file_get_contents($shippingArchive),sodium_crypto_sign_secretkey($pair))));
$manager->change('shipping-fixture','activate');
$registry->toggle(1,'shipping-fixture',true);
$settings->toggle(1,'shipping-fixture',$shipAccount,true);
$session4Part=$parts->create(1,'shipping-fixture',$shipAccount,$session4Order,[$session4Item=>2],'1','0');
try{$returnService->record(1,$session4Order,$session4Item,3,true,'session4-overlap');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'refund cannot consume unresolved package units');
$session4Return=$returnService->record(1,$session4Order,$session4Item,1,true,'session4-unshipped');
check((int)$parts->candidates(1,$session4Order)[0]['remaining']===1,'unshipped refund excludes units from new packages');
$session4Connection=new Database($config);$session4Connection->pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
$db->pdo->beginTransaction();
try{
    $coverageService->lock(1,$session4Order);
    try{(new \KodPazar\Domain\PartialShipments($session4Connection,new Registry($session4Connection,$config)))->create(1,'shipping-fixture',$shipAccount,$session4Order,[$session4Item=>1],'1','0');$blocked=false;}
    catch(PDOException $e){$blocked=(int)($e->errorInfo[1]??0)===1205;}
    check($blocked,'concurrent package creation shares order stock lock');
}finally{$db->pdo->rollBack();}
check((int)$parts->candidates(1,$session4Order)[0]['remaining']===1,'failed competing shipment preserves capacity');
$orders->recordMany(1,'manual','SESSION4-BAD-ID-TEST',[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>1,'price'=>'1']],[],'pending');
try{$orders->recordMany(1,'manual','SESSION4-BAD-QTY',[['variant_id'=>$v,'warehouse_id'=>1,'quantity'=>'1x','price'=>'1']],[],'pending');$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===422;}
check($denied,'malformed order quantity rejected before stock change');
// Provider observations are immutable and not posted automatically to the accounting ledger.
$tariffSnapshot=$db->one("SELECT desi,gross_price FROM shipping_tariff_snapshots WHERE tenant_id=1 AND connection_id=? AND record_kind='partial' AND record_id=?",[$shipAccount,$session4Part]);
check($tariffSnapshot&&$tariffSnapshot['desi']==='1.00','package has creation-time tariff snapshot');
$tariffs->change($tariffActor,'shipping-fixture',$shipAccount,'1','123.00');
check($db->one("SELECT desi,gross_price FROM shipping_tariff_snapshots WHERE tenant_id=1 AND connection_id=? AND record_kind='partial' AND record_id=?",[$shipAccount,$session4Part])===$tariffSnapshot,'tariff edits do not alter historical estimate');
$observationService=new \KodPazar\Domain\ShippingProviderObservations($db,$registry);
$obsJob=$db->one("SELECT * FROM jobs WHERE tenant_id=1 AND connection_id=? AND operation='partial_shipment_status' AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? ORDER BY id DESC LIMIT 1",[$shipAccount,(string)$part2]);
$obsPayload=json_decode($obsJob['payload'],true);
$remote=$db->one('SELECT external_id FROM partial_shipments WHERE tenant_id=1 AND id=?',[$part2])['external_id'];
$obsResult=['shipping_observation'=>['external_id'=>$remote,'charge'=>['kind'=>'estimate','gross_amount'=>'31.00','currency'=>'TRY']]];
$db->transaction(fn()=>$observationService->record($obsJob,$obsPayload,$obsResult));
$db->transaction(fn()=>$observationService->record($obsJob,$obsPayload,$obsResult));
check(count($observationService->rows(1,'shipping-fixture'))===1,'duplicate carrier observation is idempotent');
$bad=$obsResult;$bad['shipping_observation']['external_id']='wrong';
try{$db->transaction(fn()=>$observationService->record($obsJob,$obsPayload,$bad));$denied=false;}catch(RuntimeException $e){$denied=true;}
check($denied,'carrier observation rejects wrong shipment identity');
$observed=$observationService->rows(1,'shipping-fixture')[0];
try{$observationService->accept($tariffActor,'shipping-fixture',(int)$observed['id']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===404;}
check($denied,'estimate cannot be posted to financial ledger');
$obsResult['shipping_observation']['charge']=['kind'=>'billed','gross_amount'=>'30','currency'=>'TRY','invoice_reference'=>'INV-COST-1','billed_on'=>$chargeDate];
$db->transaction(fn()=>$observationService->record($obsJob,$obsPayload,$obsResult));
$observed=$observationService->rows(1,'shipping-fixture')[0];
$observationService->accept($tariffActor,'shipping-fixture',(int)$observed['id']);
check(count($charges->rows(1,'shipping-fixture'))===3,'matching billed observation does not duplicate booked charge');
$obsResult['shipping_observation']['charge']['gross_amount']='32';
$db->transaction(fn()=>$observationService->record($obsJob,$obsPayload,$obsResult));
try{$observationService->accept($tariffActor,'shipping-fixture',(int)$observed['id']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'stale billed observation cannot be accepted');
$latestObservation=$observationService->rows(1,'shipping-fixture')[0];
try{$observationService->accept($tariffActor,'shipping-fixture',(int)$latestObservation['id']);$denied=false;}catch(\KodPazar\Core\HttpError $e){$denied=$e->status===409;}
check($denied,'changed billed charge requires explicit accounting revision');
$trackingEvent=['reference'=>'EVENT-1','occurred_at'=>gmdate('Y-m-d\\TH:i:s\\Z'),'status'=>'delivered','description'=>'Fixture delivery'];
$trackingResult=['shipping_observation'=>['external_id'=>$remote,'events'=>[$trackingEvent]]];
$db->transaction(fn()=>$observationService->record($obsJob,$obsPayload,$trackingResult));
$db->transaction(fn()=>$observationService->record($obsJob,$obsPayload,$trackingResult));
check(count((new \KodPazar\Domain\ShippingTrackingEvents($db))->rows(1,'shipping-fixture',$registry))===1,'tracking events deduplicated');
$trackingResult['shipping_observation']['events'][0]['description']='Changed';
try{$db->transaction(fn()=>$observationService->record($obsJob,$obsPayload,$trackingResult));$denied=false;}catch(RuntimeException $e){$denied=true;}
check($denied,'changed tracking event requires review');
// Carrier time is distinct from polling time; repeated timestamps are one measurement.
$db->transaction(function()use($db,$part2,$shipAccount,$obsJob,$obsPayload,$remote,$observationService,$shippingReport){
    $db->execute("UPDATE partial_shipments SET status='delivered',created_at=FROM_UNIXTIME(UNIX_TIMESTAMP()-7200) WHERE tenant_id=1 AND id=?",[$part2]);
    $epoch=(int)$db->one('SELECT UNIX_TIMESTAMP(created_at) n FROM partial_shipments WHERE tenant_id=1 AND id=?',[$part2])['n'];
    $result=['shipping_observation'=>['external_id'=>$remote,'delivered_at'=>gmdate('Y-m-d\TH:i:s\Z',$epoch+3600)]];
    $observationService->record($obsJob,$obsPayload,$result);
    $observationService->record($obsJob,$obsPayload,$result);
    $summary=(new \KodPazar\Domain\CarrierDeliveryTimes($db))->summary(1,$shipAccount,'2000-01-01','2099-01-01',false);
    check($summary['carrier_timed_packages']===1&&$summary['carrier_average_hours']===1.0,'carrier UTC delivery time counted once');
    $transit=new \KodPazar\Domain\CarrierTransitTimes($db);
    check($transit->summary(1,$shipAccount,'2000-01-01','2099-01-01',false)['transit_timed_packages']===0,'missing carrier handover never fabricated');
    $result['shipping_observation']['events']=[['reference'=>'CARRIER-HANDOVER','occurred_at'=>gmdate('Y-m-d\TH:i:s\Z',$epoch+1800),'status'=>'handed_over']];
    $observationService->record($obsJob,$obsPayload,$result);
    $actual=$transit->summary(1,$shipAccount,'2000-01-01','2099-01-01',false);
    check($actual['transit_timed_packages']===1&&$actual['transit_average_hours']===0.5,'physical handover to delivery measured separately');
    check($transit->summary(2,$shipAccount,'2000-01-01','2099-01-01',false)['transit_timed_packages']===0,'transit timing tenant isolated');
    unset($result['shipping_observation']['events']);
    check((new \KodPazar\Domain\CarrierDeliveryTimes($db))->summary(2,$shipAccount,'2000-01-01','2099-01-01',false)['carrier_timed_packages']===0,'carrier timing tenant isolated');
    $result['shipping_observation']['delivered_at']=gmdate('Y-m-d\TH:i:s\Z',$epoch+5400);
    $observationService->record($obsJob,$obsPayload,$result);
    $summary=(new \KodPazar\Domain\CarrierDeliveryTimes($db))->summary(1,$shipAccount,'2000-01-01','2099-01-01',false);
    check($summary['carrier_timed_packages']===0&&$summary['carrier_conflicting_packages']===1&&$summary['carrier_average_hours']===null,'conflicting carrier times excluded, never guessed');
    $actual=$transit->summary(1,$shipAccount,'2000-01-01','2099-01-01',false);
    check($actual['transit_timed_packages']===0&&$actual['transit_conflicting_packages']===1,'ambiguous delivery excludes transit SLA');
});

$settings->toggle(1,'shipping-fixture',$shipAccount,false);
$manager->change('shipping-fixture','deactivate');$manager->change('shipping-fixture','uninstall');
$db->pdo->beginTransaction();
try{
    $localCategories=new \KodPazar\Domain\Categories($db);
    $localRoot=$localCategories->save(1,null,'Giyim',null);
    $localLeaf=$localCategories->save(1,null,'Tişört',$localRoot);
    $after=(int)$db->one('SELECT COALESCE(MAX(id),0) n FROM products')['n'];
    // Isolate migration-only source rows from the subscription/operation fixtures.
    $db->execute('INSERT INTO products(tenant_id,category_id,sku,name,description,cost,price) VALUES(1,NULL,?,?,?,?,?)',['MIGRATION-UNMATCHED','Migration unmatched','','1','2']);
    $unmatched=$db->id();
    $db->execute('INSERT INTO products(tenant_id,category_id,sku,name,description,cost,price) VALUES(1,?,?,?,?,?,?)',[$localLeaf,'MIGRATION-MATCHED','Migration matched','','1','2']);
    $matched=$db->id();
    foreach([$unmatched=>'MIGRATION-UNMATCHED',$matched=>'MIGRATION-MATCHED'] as $id=>$sku)$db->execute('INSERT INTO variants(tenant_id,product_id,sku,attributes,price) VALUES(1,?,?,?,?)',[$id,$sku,'{}','2']);
    $page=$matcher->legacy(1,false,$after,1);
    check($page['unmatched']===1&&$page['next_after']===$unmatched,'legacy category cursor advances past unmatched product');
    $page=$matcher->legacy(1,false,$unmatched,1);
    check($page['matched']===1&&$page['next_after']===null&&$page['candidates'][0]['product_id']===$matched,'legacy category preview resumes on next page');
    check(!$db->one('SELECT product_id FROM global_catalog_product_categories WHERE tenant_id=1 AND product_id=?',[$matched]),'legacy category preview is read only');
    $matcher->legacy(1,true,$unmatched,1);
    check((int)$db->one('SELECT category_id FROM global_catalog_product_categories WHERE tenant_id=1 AND product_id=?',[$matched])['category_id']===$globalLeaf&&(int)$db->one('SELECT category_id FROM products WHERE tenant_id=1 AND id=?',[$matched])['category_id']===$localLeaf,'legacy category page preserves original identity');
    check($matcher->legacy(1,true,$unmatched,1)['matched']===0,'legacy category page replay does not overwrite');
}finally{$db->pdo->rollBack();}
require __DIR__.'/core-app-schema.php';
checkCoreApplicationSchema($db);
require __DIR__.'/h06-events-db.php';h06EventsDatabaseFixture($db,$config);
require __DIR__.'/hub-admin-collation.php';hubAdminCollationFixture($db);
// Leave the shared browser-test database without tenant-enabled integration fixtures.
// Individual HTTP suites install and authorize their own modules explicitly.
$db->execute('UPDATE tenant_modules SET active=0 WHERE tenant_id=1 AND active<>0');
echo "MySQL integration suite passed: $mode\n";
