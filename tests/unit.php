<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Mode,Security};use KodPazar\Http\{Navigation,View};use KodPazar\Modules\Manifest;use KodPazar\Domain\Catalog;
$count=0;
function check(bool $condition,string $message): void {global $count;if(!$condition)throw new RuntimeException($message);$count++;echo "PASS $message\n";}
function rejects(callable $call): bool {try{$call();return false;}catch(Throwable $e){return true;}}
$owner=['role'=>'owner','tenant_id'=>1,'email'=>'test@example.invalid'];$platform=['role'=>'platform_admin','tenant_id'=>null];
check(Mode::validate('personal')==='personal','personal mode');check(Mode::validate('saas')==='saas','SaaS mode');check(rejects(fn()=>Mode::validate('other')),'invalid mode rejected');
$personal=Navigation::build($owner,false);$serialized=json_encode($personal);check(!str_contains($serialized,'subscription')&&!str_contains($serialized,'plans')&&!str_contains($serialized,'platform'),'personal navigation excludes SaaS');
check(isset($personal['Yönetim']['packages']),'personal owner can install');check(Navigation::build($platform,false)===[],'platform navigation unavailable in personal mode');
$tenant=Navigation::build($owner,true);check(!isset($tenant['Yönetim']['packages'])&&isset($tenant['Hesabım']['subscription']),'SaaS tenant cannot install code');check(isset(Navigation::build($platform,true)['Platform']['packages']),'platform admin can install');
$module=['id'=>'fixture-module','name'=>'Test Fixture','type'=>'marketplace'];$with=Navigation::build($owner,false,[$module]);check(isset($with['Pazaryerleri']['integration:fixture-module']),'new module contributes navigation');check(!isset($personal['Pazaryerleri']),'empty module category absent');check(!isset(Navigation::build(['role'=>'staff'],false,[$module])['Pazaryerleri']),'staff cannot see owner integration settings');
$key=base64_encode(random_bytes(32));$cipher=Security::encrypt('secret-token',$key);check(Security::decrypt($cipher,$key)==='secret-token'&&$cipher!=='secret-token','secret encryption round trip');check(rejects(fn()=>Security::decrypt($cipher,base64_encode(random_bytes(32)))),'wrong key rejected');
$manifest=['id'=>'fixture-module','name'=>'Test Fixture','type'=>'marketplace','version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0','entrypoint'=>'adapter.php','capabilities'=>['publish_product'],'fields'=>['token'=>['label'=>'API key']]];
check(Manifest::validate($manifest)['id']==='fixture-module','valid manifest');check(rejects(fn()=>Manifest::validate(array_replace($manifest,['id'=>'../escape']))),'unsafe module id rejected');check(rejects(fn()=>Manifest::validate(array_replace($manifest,['core_min'=>'99.0.0']))),'incompatible module rejected');check(rejects(fn()=>Manifest::validate(array_replace($manifest,['entrypoint'=>'../adapter.php']))),'unsafe entrypoint rejected');
foreach(['../escape','/absolute','a/../../b','a\\b','C:/bad',"a\0b"] as $path)check(!Manifest::safePath($path),'unsafe archive path rejected '.json_encode($path));
check(Manifest::safePath('src/Adapter.php'),'safe archive path');
$invoicePagination=array_replace($manifest,['type'=>'invoice','capabilities'=>['import_documents'],'auto_pagination'=>['import_documents']]);
check(Manifest::validate($invoicePagination)['auto_pagination']===['import_documents'],'invoice pagination supported');
check(rejects(fn()=>Manifest::validate(array_replace($invoicePagination,['type'=>'marketplace']))),'cross-type pagination denied');
check(rejects(fn()=>\KodPazar\Modules\ImportPagination::cursor("bad\ncursor")),'control characters in cursor denied');check(Catalog::money('1250.25')==='1250.25','decimal money accepted');check(rejects(fn()=>Catalog::money('-1'))&&rejects(fn()=>Catalog::money('1.234')),'invalid money rejected');check(View::e('<script>')==='&lt;script&gt;','HTML escaping');
check(\KodPazar\Domain\ChannelPricing::calculate('100','0','20','10','20')==='176.48','channel pricing rounds upward');
check(rejects(fn()=>\KodPazar\Domain\ChannelPricing::calculate('100','0','20','80','30')),'impossible channel margin rejected');
check(\KodPazar\Core\Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',1)==='287082','RFC TOTP vector');
check(\KodPazar\Core\Totp::match('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ','287082',59,1)===null,'TOTP replay denied');
unset($_SESSION);
set_error_handler(static function(int $severity,string $message): bool {throw new ErrorException($message,0,$severity);});
try {
    ob_start();View::render('error',['status'=>503,'message'=>'Service unavailable']);$errorHtml=ob_get_clean();
    check(!isset($_SESSION)&&str_contains($errorHtml,'Service unavailable'),'503 renders without session or PHP warning');
    $_SESSION=['flash'=>'flash-once','keep'=>42];
    ob_start();View::render('error',['status'=>503,'message'=>'Service unavailable']);$errorHtml=ob_get_clean();
    check($_SESSION===['keep'=>42]&&substr_count($errorHtml,'flash-once')===1,'error view consumes only the one-time flash');
} finally {restore_error_handler();}
$_SESSION=[];ob_start();View::render('dashboard',['title'=>'Test','metrics'=>['Ürünler'=>0],'series'=>[],'modules'=>[],'days'=>30,'route'=>'dashboard'],$personal,$owner);$html=ob_get_clean();check(!str_contains($html,'Etkin entegrasyonlar')&&!str_contains($html,'Abonelik'),'empty dashboard omits modules and SaaS');
ob_start();View::render('dashboard',['title'=>'Test','metrics'=>['Ürünler'=>0],'series'=>[],'modules'=>[['id'=>'fixture-module','name'=>'Test Fixture','type'=>'marketplace','accounts'=>1,'jobs'=>2,'errors'=>0]],'days'=>30,'route'=>'dashboard'],$with,$owner);$html=ob_get_clean();check(str_contains($html,'Test Fixture')&&str_contains($html,'Etkin entegrasyonlar'),'new module dashboard contribution');
$restricted=['role'=>'staff','permissions'=>['orders.read']];
check(\KodPazar\Core\Permissions::allows($restricted,'orders',false),'custom role read permission');
check(!\KodPazar\Core\Permissions::allows($restricted,'orders',true),'custom role cannot mutate');
check(!\KodPazar\Core\Permissions::allows($restricted,'products',false),'custom role cannot view ungranted route');
check(!isset(Navigation::build($restricted,false)['Katalog']),'restricted menu omits unauthorized category');
check(\KodPazar\Domain\Money::includedVat(12000,2000)===2000,'VAT inclusive integer calculation');
check(rejects(fn()=>\KodPazar\Modules\MetricRegistry::validate([['key'=>'unsafe','label'=>'X','aggregate'=>'sql','format'=>'money']])),'arbitrary metric query rejected');
check(\KodPazar\Domain\FinancialReports::csvCell('=1+1')==="'=1+1",'CSV formula injection neutralized');


foreach(['TenantController','TenantContext','CatalogController','InventoryController','OrderController','TenantAdminController','IntegrationController','ReportsController'] as $controller){
    $name='KodPazar\\Http\\'.$controller;
    $reflection=new ReflectionClass($name);
    check(basename($reflection->getFileName())===$controller.'.php','controller file identity: '.$controller);
    check(count(file($reflection->getFileName()))<=200,'controller size: '.$controller);
}

$reportPeriod=\KodPazar\Domain\ReportPeriod::fromQuery(['from'=>'2026-01-01','to'=>'2026-01-03']);
check($reportPeriod->days===3&&$reportPeriod->end==='2026-01-04 00:00:00','inclusive reporting dates');
check(rejects(fn()=>\KodPazar\Domain\ReportPeriod::fromQuery(['from'=>'2026-02-30','to'=>'2026-03-01'])),'invalid report date denied');
check(rejects(fn()=>\KodPazar\Domain\ReportPeriod::fromQuery(['from'=>'2026-02-03','to'=>'2026-02-01'])),'reversed report dates denied');
check(\KodPazar\Domain\AmountAllocation::distribute(301,[1000,2000])===[100,201],'exact discount allocation');
check(\KodPazar\Domain\AmountAllocation::share(99999999999999,99999999999999,99999999999999)===99999999999999,'large amount allocation without overflow');
$markup=\KodPazar\Domain\DescriptionMarkup::sanitize('<p onclick="evil()">Türkçe <b>kalın</b><script>alert(1)</script><img src=x onerror=evil()><svg><script>evil()</script></svg></p>');
check($markup==='<p>Türkçe <b>kalın</b></p>','description allowlist strips active content and attributes');
check(\KodPazar\Domain\DescriptionMarkup::sanitize($markup)===$markup,'rich description sanitization idempotent');
$dep=\KodPazar\Modules\Dependencies::validate('child-module',['base-module'=>['min'=>'1.0.0','max_exclusive'=>'2.0.0']]);
check(\KodPazar\Modules\Dependencies::matches('1.9.0',$dep['base-module'])&&!\KodPazar\Modules\Dependencies::matches('2.0.0',$dep['base-module']),'dependency version bounds');
check(rejects(fn()=>\KodPazar\Modules\Dependencies::validate('base-module',['base-module'=>['min'=>'1.0.0']])),'self dependency denied');
$base=['id'=>'base-module','version'=>'1.0.0','manifest'=>'{}'];
$child=['id'=>'child-module','version'=>'1.0.0','manifest'=>json_encode(['dependencies'=>$dep])];
check(count(\KodPazar\Modules\Dependencies::filter([$base,$child]))===2,'active dependency resolved');
check(\KodPazar\Modules\Dependencies::filter([$child])===[],'missing entitlement hides child');
$base['manifest']=json_encode(['dependencies'=>['child-module'=>['min'=>'1.0.0']]]);
check(\KodPazar\Modules\Dependencies::filter([$base,$child])===[],'cyclic modules fail closed');
$cipherDir=sys_get_temp_dir().'/kp-cipher-'.bin2hex(random_bytes(8));mkdir($cipherDir,0700);
try{
    $bytes=random_bytes(1048593);file_put_contents($cipherDir.'/plain',$bytes);$backupKey=bin2hex(random_bytes(32));
    \KodPazar\Core\BackupCipher::seal($cipherDir.'/plain',$cipherDir.'/encrypted',$backupKey);
    \KodPazar\Core\BackupCipher::open($cipherDir.'/encrypted',$cipherDir.'/restored',$backupKey);
    check(file_get_contents($cipherDir.'/restored')===$bytes,'encrypted multi-block backup round trip');
    check(rejects(fn()=>\KodPazar\Core\BackupCipher::open($cipherDir.'/encrypted',$cipherDir.'/wrong',bin2hex(random_bytes(32))))&&!is_file($cipherDir.'/wrong'),'wrong key rejected without plaintext');
    $bad=file_get_contents($cipherDir.'/encrypted');$bad[100]=chr(ord($bad[100])^1);file_put_contents($cipherDir.'/tampered',$bad);
    check(rejects(fn()=>\KodPazar\Core\BackupCipher::open($cipherDir.'/tampered',$cipherDir.'/bad',$backupKey))&&!is_file($cipherDir.'/bad'),'tampered backup denied');
    file_put_contents($cipherDir.'/truncated',substr($bad,0,-50));
    check(rejects(fn()=>\KodPazar\Core\BackupCipher::open($cipherDir.'/truncated',$cipherDir.'/short',$backupKey)),'truncated backup denied');
}finally{\KodPazar\Core\BackupFiles::clean($cipherDir);}
foreach(['http://example.com','https://127.0.0.1','https://user@example.com','https://example.com:444','https://example.com/?secret=x','https://localhost','https://test.internal'] as $url)check(rejects(fn()=>\KodPazar\Core\WebhookEndpoint::validate($url)),'unsafe webhook URL denied');
foreach(['127.0.0.1','10.0.0.1','169.254.169.254','100.64.0.1','198.18.0.1','224.1.2.3','::1'] as $ip)check(!\KodPazar\Core\WebhookEndpoint::publicIp($ip),'non-public webhook IP denied');
check(\KodPazar\Core\WebhookEndpoint::publicIp('8.8.8.8'),'public webhook IP accepted');
check(rejects(fn()=>\KodPazar\Core\WebhookEndpoint::resolve('example.com',fn()=>['8.8.8.8','10.0.0.1'])),'mixed public/private DNS rejected');
$diff=\KodPazar\Core\AuditChanges::diff('product',['price'=>'10.00','name'=>'A','description'=>'private before'],['price'=>'12.00','name'=>'A','description'=>'private after','token'=>'secret']);
check($diff===['price'=>['before'=>'10.00','after'=>'12.00'],'description'=>['redacted'=>true]],'audit diff allowlist and redaction');
check(\KodPazar\Core\AuditChanges::diff('category',['parent_id'=>1],['parent_id'=>'1'])===[],'audit ignores equivalent identifiers');
check(\KodPazar\Core\AuditChanges::diff('company',['email'=>'old@example.invalid'],['email'=>'new@example.invalid'])===['email'=>['redacted'=>true]],'company audit never stores contact values');
check(\KodPazar\Core\AuditChanges::diff('warehouse',['priority'=>100,'phone'=>'old'],['priority'=>10,'phone'=>'new'])===['priority'=>['before'=>'100','after'=>'10'],'phone'=>['redacted'=>true]],'warehouse audit redacts contact data');
check(\KodPazar\Core\AuditChanges::diff('variant',['price'=>'10.00','barcode'=>'123'],['price'=>'11.00','barcode'=>'456'])===['price'=>['before'=>'10.00','after'=>'11.00'],'barcode'=>['redacted'=>true]],'variant audit allowlist');
echo "$count checks passed\n";

$apiInput=\KodPazar\Http\ApiMutationInput::validate('products',['category_id'=>'2','brand_id'=>null,'specs'=>['weight'=>'1.5']]);
check($apiInput['category_id']===2&&$apiInput['brand_id']===null,'API catalog nullable integer fields');
foreach([['category_id'=>true],['price'=>[]],['active'=>1],['specs'=>['weight'=>false]],['specs'=>['unknown'=>1]]] as $badInput){
    check(rejects(fn()=>\KodPazar\Http\ApiMutationInput::validate('products',$badInput)),'API invalid catalog type rejected');
}
check(rejects(fn()=>\KodPazar\Http\ApiMutationInput::validate('returns',['quantity'=>true])),'API boolean return quantity rejected');
check(rejects(fn()=>\KodPazar\Http\ApiMutationInput::validate('variants',['attributes'=>['Size'=>true]])),'API invalid variant label rejected');

$calendarPeriod=new \KodPazar\Domain\ReportPeriod('2026-01-01 12:00:00','2026-01-04 00:00:00',3);
$calendar=\KodPazar\Domain\ReportSeries::calendar($calendarPeriod,[['day'=>'2026-01-01','total'=>'10.00','orders'=>1],['day'=>'2026-01-03','total'=>'30.00','orders'=>2]],[['day'=>'2026-01-02','refund'=>'5.00','quantity'=>1]]);
check(count($calendar)===3&&$calendar[1]['orders']===0&&$calendar[1]['refund']==='5.00'&&$calendar[2]['orders']===2,'report calendar includes quiet and return-only days with exclusive end');
$openApi=json_decode(file_get_contents(KP_ROOT.'/openapi.json'),true,512,JSON_THROW_ON_ERROR);
$documented=$openApi['paths']['/index.php'];
foreach(\KodPazar\Http\ApiResources::METHODS as $resource=>$verbs){
    foreach(['GET','POST','PATCH','DELETE'] as $verb){
        $operation=$documented[strtolower($verb)];
        $route='api/v1/'.$resource;
        $hasMethod=in_array($verb,$verbs,true);
        check(in_array($route,$operation['parameters'][0]['schema']['enum'],true)===$hasMethod,'OpenAPI route/method parity '.$resource.' '.$verb);
        if($hasMethod){
            $schemaRef=$operation['x-resource-schemas'][$route];
            $schemaName=substr($schemaRef,strlen('#/components/schemas/'));
            check(isset($openApi['components']['schemas'][$schemaName]),'OpenAPI schema exists '.$resource.' '.$verb);
            check(in_array($resource.'.'.($verb==='GET'?'read':'write'),\KodPazar\Core\ApiTokens::SCOPES,true),'OpenAPI token scope exists '.$resource.' '.$verb);
        }
    }
}

$customerDiff=\KodPazar\Core\AuditChanges::diff('customer',['active'=>1,'customer_name'=>'Private name','customer_email'=>'old@example.invalid'],['active'=>0,'customer_name'=>'Other name','customer_email'=>'new@example.invalid']);
check($customerDiff===['active'=>['before'=>'1','after'=>'0'],'customer_name'=>['redacted'=>true],'customer_email'=>['redacted'=>true]],'customer audit stores only status and redacted field markers');
$addressDiff=\KodPazar\Core\AuditChanges::diff('customer_address',['shipping_address'=>'Private address','shipping_city'=>'Old city'],['shipping_address'=>'Other address','shipping_city'=>'New city']);
check($addressDiff===['shipping_address'=>['redacted'=>true],'shipping_city'=>['redacted'=>true]],'customer address audit never stores address values');

check(!Mode::packages(['mode'=>'personal']),'personal has no packages');
check(Mode::packages(['mode'=>'saas']),'legacy SaaS retains packages');
check(!Mode::packages(['mode'=>'saas','packages_enabled'=>false]),'free SaaS has no packages');
check(!isset(Navigation::build($owner,true,[],false)['Hesabım']['subscription']),'free tenant subscription hidden');
check(!isset(Navigation::build($platform,true,[],false)['Platform']['plans']),'free platform plans hidden');

$pageModule=['id'=>'page-fixture','name'=>'Page fixture','type'=>'marketplace','manifest'=>json_encode(['pages'=>[['id'=>'lookup','label'=>'Lookup']]])];
$pageStaff=['role'=>'staff','module_pages'=>['page-fixture'=>0]];
check(isset(Navigation::build($pageStaff,false,[$pageModule])['Pazaryerleri']['module-page:page-fixture:lookup']),'granted module page navigation');
check(!isset(Navigation::build($pageStaff,false,[$pageModule])['Pazaryerleri']['integration:page-fixture']),'staff integration settings hidden');
check(!\KodPazar\Core\Permissions::allows($pageStaff,'module-page:page-fixture:lookup',true),'staff read-only grant');

$pageScopedStaff=['role'=>'staff','module_pages'=>['page-fixture'=>1],'module_page_restrictions'=>['page-fixture'=>['lookup']]];
check(\KodPazar\Core\Permissions::allows($pageScopedStaff,'module-page:page-fixture:lookup',true),'selected page operation allowed');
check(!\KodPazar\Core\Permissions::allows($pageScopedStaff,'module-page:page-fixture:other'),'unselected page denied');
$pageScopedStaff['module_page_restrictions']['page-fixture']=[];
check(!\KodPazar\Core\Permissions::allows($pageScopedStaff,'module-page:page-fixture:lookup'),'empty page allowlist denies');

check(\KodPazar\Domain\ShippingTariffs::desi('3.1')==='3.10','desi normalized exactly');
check(rejects(fn()=>\KodPazar\Domain\ShippingTariffs::desi('0')),'zero desi rejected');
check(rejects(fn()=>\KodPazar\Domain\ShippingTariffs::desi('3.001')),'excess desi precision rejected');

$comparisonPeriod=new \KodPazar\Domain\ReportPeriod('2026-01-03 12:00:00','2026-01-05 12:00:00',2);
$aligned=\KodPazar\Domain\ReportSeries::comparison($comparisonPeriod,[['day'=>'2026-01-04','total'=>'45.00','orders'=>3]],[['day'=>'2026-01-01','total'=>'10.00','orders'=>1]]);
check(count($aligned)===3&&$aligned[0]['day']==='2026-01-03'&&$aligned[0]['previous_day']==='2026-01-01'&&$aligned[0]['previous_gross']==='10.00','comparison aligns partial calendar days');
check($aligned[1]['gross']==='45.00'&&$aligned[1]['orders']===3&&$aligned[1]['previous_orders']===0&&$aligned[2]['gross']==='0.00','comparison fills quiet days');

$returnAligned=\KodPazar\Domain\ReportSeries::comparison($comparisonPeriod,[],[],[['day'=>'2026-01-04','refund'=>'17.50','quantity'=>2]],[['day'=>'2026-01-01','refund'=>'9.25','quantity'=>1]]);
check($returnAligned[0]['previous_refund']==='9.25'&&$returnAligned[0]['previous_returned_quantity']===1&&$returnAligned[0]['refund']==='0.00','prior return aligned without current sales');
check($returnAligned[1]['refund']==='17.50'&&$returnAligned[1]['returned_quantity']===2&&$returnAligned[1]['previous_refund']==='0.00'&&$returnAligned[2]['returned_quantity']===0,'return comparison preserves zero and nonzero days');

check(\KodPazar\Core\AuditChanges::diff('inventory_policy',['minimum_stock'=>2,'safety_stock'=>1],['minimum_stock'=>'2','safety_stock'=>4,'secret'=>'hidden'])===['safety_stock'=>['before'=>'1','after'=>'4']],'inventory policy audit only changed allowlisted values');
check(\KodPazar\Core\AuditChanges::diff('channel_stock_cap',['maximum'=>0],[])===['maximum'=>['before'=>'0','after'=>null]],'zero cap distinct from missing rule');

check(\KodPazar\Core\AuditChanges::diff('inbound_order_policy',['policy'=>'auto','warehouse_id'=>3],['policy'=>'review','warehouse_id'=>null,'token'=>'secret'])===['policy'=>['before'=>'auto','after'=>'review'],'warehouse_id'=>['before'=>'3','after'=>null]],'inbound order policy audit redacts unrelated fields');

check(\KodPazar\Core\AuditChanges::diff('stock_transfer',['quantity'=>5],['quantity'=>2])===['quantity'=>['before'=>'5','after'=>'2']],'stock transfer audit quantity');
check(\KodPazar\Core\AuditChanges::diff('stock_reservation',['reserved'=>1],['reserved'=>0,'quantity'=>9])===['reserved'=>['before'=>'1','after'=>'0']],'manual reservation audit allowlist');

check(\KodPazar\Core\AuditChanges::diff('damage_quarantine',['damaged_quantity'=>0],['damaged_quantity'=>1])===['damaged_quantity'=>['before'=>'0','after'=>'1']],'damaged quantity audit allowlist');
check(\KodPazar\Core\AuditChanges::diff('timed_reservation_expiry',['active'=>1],['active'=>0,'secret'=>'ignored'])===['active'=>['before'=>'1','after'=>'0']],'system timed expiration audit allowlist');

check(\KodPazar\Core\AuditChanges::diff('return_request',['status'=>'approved'],['status'=>'received','description'=>'private note'])===['status'=>['before'=>'approved','after'=>'received']],'return request audit excludes free text');
check(\KodPazar\Core\AuditChanges::diff('order_refund',[],['refund_amount'=>'2.00','reference'=>'private'])===['refund_amount'=>['before'=>null,'after'=>'2.00']],'refund audit excludes external reference');

check(\KodPazar\Core\AuditChanges::diff('order_stage',['stage'=>'new'],['stage'=>'preparing','customer_name'=>'private'])===['stage'=>['before'=>'new','after'=>'preparing']],'order operation audit excludes personal data');

check(\KodPazar\Core\AuditChanges::diff('order_payment',['status'=>'pending'],['status'=>'paid','origin'=>'panel','customer_name'=>'private'])===['status'=>['before'=>'pending','after'=>'paid'],'origin'=>['before'=>null,'after'=>'panel']],'payment audit allowlist');

check(\KodPazar\Core\StaffResourceScope::filter([['warehouse_id'=>1],['warehouse_id'=>2]],[1])===[['warehouse_id'=>1]],'warehouse resource filtering');
check(!\KodPazar\Core\StaffResourceScope::route(['resource_scope'=>['mode'=>'store','ids'=>[]]],'reports',false),'scoped staff denied aggregate report');

check(!\KodPazar\Core\Permissions::financial(['role'=>'staff','permissions'=>['cost.read']]),'profit requires explicit permission');
check(\KodPazar\Core\Permissions::financial(['role'=>'staff','permissions'=>['cost.read','profit.read']]),'explicit financial read permissions');

check(\KodPazar\Core\StaffResourceScope::route(['resource_scope'=>['mode'=>'combined','ids'=>[1],'store_ids'=>[2]]],'returns',true),'combined return route eligible');

check(!\KodPazar\Core\Permissions::invoice(['role'=>'staff'],true),'invoice revision explicit permission');
check(\KodPazar\Core\Permissions::invoice(['role'=>'staff','permissions'=>['return_invoice.revise']],true),'delegated invoice revision permission');
check(!\KodPazar\Modules\WarehouseActionScope::allows(['resource_scope'=>'warehouse'],['mode'=>'store','ids'=>[1]]),'warehouse action requires warehouse scope');

check(!\KodPazar\Core\Permissions::allows(['role'=>'staff'],'orders',true),'unassigned staff has no operational grants');
foreach(['bootstrap.min.css','app.css','bootstrap.bundle.min.js','app.js','vendor/qrcode-generator.js','mfa-qr.js'] as $asset){
    check(\KodPazar\Http\View::asset($asset)==='/assets/'.$asset.'?v='.hash_file('sha256',KP_ROOT.'/assets/'.$asset),'content-versioned asset '.$asset);
}
check(rejects(fn()=>\KodPazar\Http\View::asset('../app/bootstrap.php')),'asset path traversal denied');
check(\KodPazar\Http\View::url('dashboard')==='/panel/?r=dashboard','separate panel entry');
check(\KodPazar\Http\View::url('site-page',['slug'=>'home'])==='/page?slug=home','public entry');
check(\KodPazar\Http\View::url('api/orders')==='/index.php?r=api%2Forders','API URL remains compatible');
check(str_contains(\KodPazar\Http\MenuPresentation::icon('shield'),'width="18" height="18"'),'SVG intrinsic dimensions without CSS');
check(\KodPazar\Http\View::url('login')==='/login','clean owner login');
check(\KodPazar\Http\View::url('personnel-login')==='/personnel/login','clean staff login');
check(\KodPazar\Http\View::url('plans-public')==='/plans','clean plans URL');
check(\KodPazar\Http\View::url('site-home')==='/','clean homepage');
check(\KodPazar\Http\RouteUrl::fromPath('/login')==='login'&&\KodPazar\Http\RouteUrl::fromPath('/personnel/login')==='personnel-login','clean routes map to original access controls');
check(\KodPazar\Http\RouteUrl::fromPath('/not-a-route')===null,'unknown clean route rejected');
check(\KodPazar\Http\AdminLoginPath::url(['admin_login_path'=>'/admin/login'])==='/admin','legacy default canonicalizes');
check(\KodPazar\Http\AdminLoginPath::url(['admin_login_path'=>'/private-admin'])==='/private-admin','custom admin URL preserved');
check(rejects(fn()=>\KodPazar\Http\AdminLoginPath::validate('/panel')),'panel reserved');
check(rejects(fn()=>\KodPazar\Http\AdminLoginPath::validate('/plans')),'public path reserved');
check(\KodPazar\Http\AdminLoginPath::validate('/yonetim/giris/abc/df')==='/yonetim/giris/abc/df','custom nested admin path');
check(rejects(fn()=>\KodPazar\Http\AdminLoginPath::validate('/api/login')),'reserved admin path denied');
check(rejects(fn()=>\KodPazar\Http\AdminLoginPath::validate('//foreign.example')),'invalid admin path denied');

check(\KodPazar\Modules\AuthorizedDispatch::sameManifest(['b'=>['y'=>2,'x'=>1],'a'=>[1,2]],['a'=>[1,2],'b'=>['x'=>1,'y'=>2]]),'manifest object order independent');
check(!\KodPazar\Modules\AuthorizedDispatch::sameManifest(['a'=>[1,2]],['a'=>[2,1]]),'manifest list order preserved');
check(!\KodPazar\Modules\AuthorizedDispatch::sameManifest(['a'=>1],['a'=>'1']),'manifest scalar types preserved');
check(!\KodPazar\Modules\Actions::systemOperation('removed_custom_action'),'unknown legacy actions fail closed');

check(rejects(fn()=>\KodPazar\Modules\ImportPagination::cursor("bad\n")),'cursor control characters rejected');
check(\KodPazar\Modules\ImportPagination::cursor('opaque-cursor')==='opaque-cursor','opaque cursor preserved');

// Session 15: repeated form fields must retain distinct label/control associations.
$firstField=\KodPazar\Http\View::field('session15_repeat','First');
$secondField=\KodPazar\Http\View::field('session15_repeat','Second');
$thirdField=\KodPazar\Http\View::options('session15_repeat','Third',[]);
check(str_contains($firstField,'for="session15_repeat"')&&str_contains($firstField,'id="session15_repeat"'),'first field ID remains stable');
check(str_contains($secondField,'for="session15_repeat--kp-2"')&&str_contains($secondField,'id="session15_repeat--kp-2"')&&str_contains($secondField,'name="session15_repeat"'),'second field has unique label target, unchanged name');
check(str_contains($thirdField,'for="session15_repeat--kp-3"')&&str_contains($thirdField,'id="session15_repeat--kp-3"'),'select shares field ID allocator');


$extendedActions=[];$extendedCaps=[];
for($i=0;$i<80;$i++){
    $op='custom_action_'.$i;$extendedCaps[]=$op;$extendedActions[]=['operation'=>$op,'label'=>$op];
}
check(count(\KodPazar\Modules\Actions::validate($extendedActions,$extendedCaps))===80,'extended action budget');
check(rejects(fn()=>\KodPazar\Modules\Actions::validate(array_fill(0,161,$extendedActions[0]),$extendedCaps)),'action ceiling retained');
$extendedFields=['choice'=>['label'=>'Choice','type'=>'select','options'=>['a'=>'A','b'=>'B']],
    'multiple'=>['label'=>'Multiple','type'=>'multiselect','options'=>['a'=>'A','b'=>'B']],
    'rows'=>['label'=>'Rows','type'=>'rows','fields'=>['quantity'=>['label'=>'Quantity','type'=>'number']]]];
\KodPazar\Modules\ActionFields::validate($extendedFields);
$extendedValues=['choice'=>'a','multiple'=>['a','b'],'rows'=>'[{"quantity":2}]'];
check(\KodPazar\Modules\ActionFields::normalize($extendedFields,$extendedValues)['rows'][0]['quantity']==='2','typed row validation');
check(rejects(fn()=>\KodPazar\Modules\ActionFields::normalize($extendedFields,array_replace($extendedValues,['choice'=>'forged']))),'unknown enum rejected');
check(rejects(fn()=>\KodPazar\Modules\ActionFields::normalize($extendedFields,array_replace($extendedValues,['multiple'=>['a','a']]))),'duplicate selection rejected');
check(rejects(fn()=>\KodPazar\Modules\ActionFields::normalize($extendedFields,array_replace($extendedValues,['rows'=>'[{"quantity":2,"extra":"x"}]']))),'unknown row field rejected');


check(\KodPazar\Domain\ProviderProductMedia::token('key',1,2,3,100)!==\KodPazar\Domain\ProviderProductMedia::token('key',2,2,3,100),'media token binds tenant');
check(\KodPazar\Domain\ProviderProductMedia::token('key',1,2,3,100)!==\KodPazar\Domain\ProviderProductMedia::token('key',1,3,3,100),'media token binds connection');
check(\KodPazar\Domain\ProviderProductMedia::token('key',1,2,3,100)!==\KodPazar\Domain\ProviderProductMedia::token('key',1,2,4,100),'media token binds image');
check(rejects(fn()=>\KodPazar\Modules\ActionFiles::validate('not a PDF','application/pdf')),'invalid PDF rejected');
check(rejects(fn()=>\KodPazar\Modules\ActionFiles::validate('<?php echo 1;','image/png')),'non-image rejected');
\KodPazar\Modules\ActionFiles::validate('^XA^FDTEST^FS^XZ','application/zpl');
check(rejects(fn()=>\KodPazar\Modules\ActionFiles::validate('invalid','application/zpl')),'invalid label rejected');
$oldOrigin=getenv('KODPAZAR_PUBLIC_BASE_URL');
putenv('KODPAZAR_PUBLIC_BASE_URL=https://example.invalid');
check(\KodPazar\Modules\ProviderContext::callback(45)==='https://example.invalid/index.php?r=webhook&connection_id=45','trusted callback construction');
putenv('KODPAZAR_PUBLIC_BASE_URL=http://example.invalid');
check(rejects(fn()=>\KodPazar\Modules\ProviderContext::origin()),'insecure origin denied');
if($oldOrigin===false)putenv('KODPAZAR_PUBLIC_BASE_URL');else putenv('KODPAZAR_PUBLIC_BASE_URL='.$oldOrigin);


$remoteSettlement=['expected_amount'=>'90.00','status'=>'settled','receipts'=>[['amount'=>'90.00']]];
$localSettlement=['total'=>'100.00','commission'=>'10.00','shipping_cost'=>'0','other_cost'=>'0'];
check(\KodPazar\Domain\ProviderSettlementReconciliation::compare($remoteSettlement,$localSettlement)['state']==='matched','settlement minor-unit comparison');
check(\KodPazar\Domain\ProviderSettlementReconciliation::compare($remoteSettlement,null)['state']==='unmatched','missing local order not settled');
check(\KodPazar\Domain\ProviderSettlementReconciliation::compare(array_replace($remoteSettlement,['expected_amount'=>'91.00']),$localSettlement)['state']==='review','mismatched settlement requires review');
check(\KodPazar\Domain\ProviderSettlementReconciliation::compare(array_replace($remoteSettlement,['receipts'=>[['amount'=>'80.00']]]),$localSettlement)['state']==='review','settled without exact receipt amount requires review');
check(\KodPazar\Domain\ProviderSettlementReconciliation::compare(array_replace($remoteSettlement,['status'=>'partial','receipts'=>[['amount'=>'80.00']]]),$localSettlement)['state']==='partial','partial settlement recognized without closing');

\KodPazar\Domain\ProviderProductFields::validate(['origin'=>['label'=>'Origin','type'=>'multiselect','options'=>['tr'=>'TR']]]);
check(rejects(fn()=>\KodPazar\Domain\ProviderProductFields::validate(['file'=>['label'=>'File','type'=>'file','mimes'=>['application/pdf']]])),'persistent product file fields denied');

$providerLines=[['sku'=>'SKU-A','quantity'=>2]];
$providerPackages=['payment_method'=>'card','sales_channel'=>'marketplace','discounts'=>['seller'=>'1.00'],'packages'=>[['id'=>'root','status'=>'superseded'],['id'=>'child-a','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>'SKU-A','quantity'=>1]]],['id'=>'child-b','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>'SKU-A','quantity'=>1]]]]];
check(\KodPazar\Domain\ProviderOrderSnapshot::normalize($providerPackages,$providerLines)['state']==='observed','split package totals match');
$providerPackages['packages'][2]['status']='cancelled';
check(\KodPazar\Domain\ProviderOrderSnapshot::normalize($providerPackages,$providerLines)['state']==='review','partial cancellation requires review');
$providerPackages['packages'][0]['parent_id']='child-a';
check(rejects(fn()=>\KodPazar\Domain\ProviderOrderSnapshot::normalize($providerPackages,$providerLines)),'cyclic package lineage denied');

check(\KodPazar\Modules\Actions::systemOperation('withdraw_invoice_delivery'),'invoice withdrawal reserved');
check(\KodPazar\Domain\DocumentExchange::TYPES['withdraw_invoice_delivery']==='marketplace','withdrawal marketplace only');

$categorySchema=\KodPazar\Domain\ProviderCategorySchema::normalize(['product_fields'=>['origin'=>['label'=>'Origin','type'=>'multiselect','options'=>['tr'=>'TR','de'=>'DE']]]]);
check(\KodPazar\Modules\ActionFields::normalize($categorySchema['product_fields'],['origin'=>['tr','de']])['origin']===['tr','de'],'multiple category options accepted');
check(rejects(fn()=>\KodPazar\Modules\ActionFields::normalize($categorySchema['product_fields'],['origin'=>['unknown']])),'forged category option denied');
check(rejects(fn()=>\KodPazar\Domain\ProviderCategorySchema::combine(['product_fields'=>$categorySchema['product_fields']],$categorySchema)),'category field collision rejected');
check(rejects(fn()=>\KodPazar\Domain\ProviderCategorySchema::normalize(['product_fields'=>['file'=>['label'=>'File','type'=>'file','mimes'=>['application/pdf']]]])),'remote category cannot declare file fields');

$cancelPackages=[['id'=>'a','status'=>'active','lines'=>[['sku'=>'SKU','quantity'=>1]]],['id'=>'b','status'=>'cancelled','lines'=>[['sku'=>'SKU','quantity'=>1]]]];
$cancelClaim=['id'=>'claim-a','package_id'=>'b','sku'=>'SKU','quantity'=>1,'refund_reference'=>'REF-1','refund_amount'=>'12.50'];
check(count(\KodPazar\Domain\ProviderCancellation::normalize([$cancelClaim],$cancelPackages,[['sku'=>'SKU','quantity'=>2]]))===1,'partial paid cancellation allocation');
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([$cancelClaim,$cancelClaim],$cancelPackages,[['sku'=>'SKU','quantity'=>2]])),'duplicate cancellation rejected');
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([array_replace($cancelClaim,['quantity'=>2])],$cancelPackages,[['sku'=>'SKU','quantity'=>2]])),'excess cancellation rejected');
$invalidParent=$cancelPackages;$invalidParent[1]['parent_id']='a';
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([$cancelClaim],$invalidParent,[['sku'=>'SKU','quantity'=>2]])),'active parent cannot authorize cancellation');
$validSplit=$cancelPackages;$validSplit[0]['parent_id']='root';$validSplit[1]['parent_id']='root';
$validSplit[]=['id'=>'root','status'=>'superseded','lines'=>[['sku'=>'SKU','quantity'=>2]]];
check(count(\KodPazar\Domain\ProviderCancellation::normalize([$cancelClaim],$validSplit,[['sku'=>'SKU','quantity'=>2]]))===1,'superseded parent excluded from cancellation allocation');
$invalidSplit=$validSplit;$invalidSplit[2]['parent_id']='b';
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([$cancelClaim],$invalidSplit,[['sku'=>'SKU','quantity'=>2]])),'cyclic cancellation ancestry rejected');
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([$cancelClaim],array_merge($cancelPackages,[$cancelPackages[0]]),[['sku'=>'SKU','quantity'=>2]])),'duplicate package identity rejected');
$paidTerms=[['sku'=>'SKU','quantity'=>1,'price'=>'20','vat_rate'=>'20'],['sku'=>'SKU','quantity'=>1,'price'=>'21','vat_rate'=>'10']];
$termClaim=$cancelClaim+['line_terms'=>['price'=>'21','vat_rate'=>'10']];
$normalizedClaim=\KodPazar\Domain\ProviderCancellation::normalize([$termClaim],$cancelPackages,$paidTerms)[0];
check($normalizedClaim['line_terms']===['price'=>'21.00','vat_rate'=>'10.00'],'paid cancellation retains exact financial terms');
$invalidTermClaim=$termClaim;$invalidTermClaim['line_terms']['vat_rate']='8';
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([$invalidTermClaim],$cancelPackages,$paidTerms)),'paid cancellation rejects fabricated line terms');
$paidLocal=[['id'=>11,'unit_price'=>'20','vat_rate'=>'20'],['id'=>12,'unit_price'=>'21','vat_rate'=>'10']];
check(\KodPazar\Domain\ProviderReturnLine::choose($paidLocal,$normalizedClaim['line_terms'])===12,'paid return selects exact price and VAT group');
check(rejects(fn()=>\KodPazar\Domain\ProviderReturnLine::choose($paidLocal,null,12)),'mixed price return cannot bypass provider terms with local ID');
check(rejects(fn()=>\KodPazar\Domain\ProviderReturnLine::choose($paidLocal,$normalizedClaim['line_terms'],11)),'wrong local line rejected');
$paidLocal[0]['unit_price']='21';$paidLocal[0]['vat_rate']='10';
check(rejects(fn()=>\KodPazar\Domain\ProviderReturnLine::choose($paidLocal,$normalizedClaim['line_terms'])),'same terms on multiple local lines require explicit selection');
check(\KodPazar\Domain\ProviderReturnLine::choose($paidLocal,$normalizedClaim['line_terms'],12)===12,'explicit matching local line accepted');
$carrierPlan=\KodPazar\Domain\ProviderCustodyPackages::normalize('[{"reference":"B","quantity":1},{"reference":"A","quantity":2}]',3);
check($carrierPlan===[['reference'=>'A','quantity'=>2],['reference'=>'B','quantity'=>1]],'multiple carrier allocations normalized deterministically');
check(rejects(fn()=>\KodPazar\Domain\ProviderCustodyPackages::normalize('[{"reference":"A","quantity":1},{"reference":"A","quantity":1}]',2)),'duplicate carrier package allocation denied');
check(rejects(fn()=>\KodPazar\Domain\ProviderCustodyPackages::normalize('[{"reference":"A","quantity":1}]',2)),'incomplete carrier allocation denied');
check(rejects(fn()=>\KodPazar\Domain\ProviderCustodyPackages::normalize('[broken',2)),'invalid carrier allocation denied');
$batchRaw='[{"item_id":8,"quantity":1,"refund_amount":"11.25"},{"item_id":3,"quantity":2,"refund_amount":"20.00"}]';
check(\KodPazar\Domain\ProviderCancellationBatch::normalize($batchRaw,3,'31.25')===[['item_id'=>3,'quantity'=>2,'refund_amount'=>'20.00'],['item_id'=>8,'quantity'=>1,'refund_amount'=>'11.25']],'multi-line cancellation plan ordered and balanced');
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellationBatch::normalize($batchRaw,4,'31.25')),'batch rejects excess claim quantity');
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellationBatch::normalize($batchRaw,3,'31.26')),'batch rejects unbalanced refund');
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellationBatch::normalize('[{"item_id":8,"quantity":1,"refund_amount":"1"},{"item_id":8,"quantity":1,"refund_amount":"1"}]',2,'2')),'batch rejects repeated local item');
$splitTermsClaim=['id'=>'mixed','package_id'=>'cancel','sku'=>'SKU','quantity'=>2,'refund_reference'=>'MIX-A','refund_amount'=>'41','line_parts'=>[['refund_reference'=>'MIX-A','quantity'=>1,'refund_amount'=>'20','line_terms'=>['price'=>'20','vat_rate'=>'20']],['refund_reference'=>'MIX-B','quantity'=>1,'refund_amount'=>'21','line_terms'=>['price'=>'21','vat_rate'=>'10']]]];
$splitTermsLines=[['sku'=>'SKU','quantity'=>2,'price'=>'20','vat_rate'=>'20'],['sku'=>'SKU','quantity'=>1,'price'=>'21','vat_rate'=>'10']];
$splitTermsPackages=[['id'=>'keep','status'=>'active','lines'=>[['sku'=>'SKU','quantity'=>1]]],['id'=>'cancel','status'=>'cancelled','lines'=>[['sku'=>'SKU','quantity'=>2]]]];
$splitTermsNormalized=\KodPazar\Domain\ProviderCancellation::normalize([$splitTermsClaim],$splitTermsPackages,$splitTermsLines)[0];
check(count($splitTermsNormalized['line_parts'])===2&&$splitTermsNormalized['line_parts'][1]['line_terms']['vat_rate']==='10.00','mixed financial claim parts normalized');
check(\KodPazar\Domain\ProviderCancellation::normalize([$splitTermsNormalized],$splitTermsPackages,$splitTermsLines)[0]===$splitTermsNormalized,'explicit refund parts normalize idempotently');
$badParts=$splitTermsClaim;$badParts['line_parts'][1]['refund_reference']='MIX-A';
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([$badParts],$splitTermsPackages,$splitTermsLines)),'duplicate refund part denied');
$badParts=$splitTermsClaim;$badParts['line_parts'][1]['line_terms']['vat_rate']='8';
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([$badParts],$splitTermsPackages,$splitTermsLines)),'forged mixed financial group denied');
$carrierEvidence=[['reference'=>'PK-B','quantity'=>1],['reference'=>'PK-A','quantity'=>1]];
check(\KodPazar\Domain\ProviderReturnPackages::normalize($carrierEvidence,2)===[['reference'=>'PK-A','quantity'=>1],['reference'=>'PK-B','quantity'=>1]],'return package allocation sorted and balanced');
check(rejects(fn()=>\KodPazar\Domain\ProviderReturnPackages::normalize($carrierEvidence,3)),'return package quantity must balance');
check(rejects(fn()=>\KodPazar\Domain\ProviderReturnPackages::normalize([['reference'=>'PK-A','quantity'=>1],['reference'=>'PK-A','quantity'=>1]],2)),'duplicate return carrier denied');
$packagePart=$splitTermsClaim;$packagePart['line_parts'][0]['carrier_packages']=[['reference'=>'PK-A','quantity'=>1]];
check(\KodPazar\Domain\ProviderCancellation::normalize([$packagePart],$splitTermsPackages,$splitTermsLines)[0]['line_parts'][0]['carrier_packages']===[['reference'=>'PK-A','quantity'=>1]],'claim carries authoritative package allocation');
$packagePart['line_parts'][0]['carrier_reference']='PK-A';
check(rejects(fn()=>\KodPazar\Domain\ProviderCancellation::normalize([$packagePart],$splitTermsPackages,$splitTermsLines)),'ambiguous carrier formats rejected');




$pendingAmounts=['reference'=>'PENDING-1','discount'=>'1.00','commission'=>'2.00','shipping_cost'=>'0','other_cost'=>'0'];
$normalizedClean=\KodPazar\Domain\ProviderOrderSnapshot::normalize(['packages'=>[['id'=>'only','status'=>'active','lines'=>[['sku'=>'SKU','quantity'=>1]]]]],[['sku'=>'SKU','quantity'=>1]]);
check(\KodPazar\Domain\ProviderOrderSnapshot::normalize($normalizedClean['data'],[['sku'=>'SKU','quantity'=>1]])===$normalizedClean,'normalized optional provider fields support review replay');
check(\KodPazar\Domain\ProviderOrderSnapshot::canonicalEvidence(['b'=>1,'a'=>['x'=>true]])===\KodPazar\Domain\ProviderOrderSnapshot::canonicalEvidence(['a'=>['x'=>true],'b'=>1]),'provider evidence ignores object key order');
check(\KodPazar\Domain\ProviderOrderSnapshot::canonicalEvidence(['b'=>1])!==\KodPazar\Domain\ProviderOrderSnapshot::canonicalEvidence(['b'=>'1']),'provider evidence does not coerce types');
$pendingSnapshot=\KodPazar\Domain\ProviderOrderSnapshot::normalize(['packages'=>$validSplit,'pending_revision'=>$pendingAmounts],[['sku'=>'SKU','quantity'=>2]]);
check($pendingSnapshot['state']==='review'&&$pendingSnapshot['data']['pending_revision']['remaining']['SKU']===1,'pending revision requires explicit review with reduced allocation');
check(rejects(fn()=>\KodPazar\Domain\ProviderOrderSnapshot::normalize(['packages'=>$invalidParent,'pending_revision'=>$pendingAmounts],[['sku'=>'SKU','quantity'=>2]])),'pending revision rejects invalid lineage');
check(rejects(fn()=>\KodPazar\Domain\ProviderOrderSnapshot::normalize(['packages'=>$validSplit,'pending_revision'=>['reference'=>'PENDING-1']],[['sku'=>'SKU','quantity'=>2]])),'pending revision requires complete revised amounts');
$multiPackages=[['id'=>'kept','status'=>'active','lines'=>[['sku'=>'SKU','quantity'=>1]]],['id'=>'removed','status'=>'cancelled','lines'=>[['sku'=>'SKU','quantity'=>1],['sku'=>'REMOVE','quantity'=>1]]]];
$multiOrderLines=[['sku'=>'SKU','quantity'=>1],['sku'=>'SKU','quantity'=>1],['sku'=>'REMOVE','quantity'=>1]];
$multiRevision=\KodPazar\Domain\ProviderOrderSnapshot::normalize(['packages'=>$multiPackages,'pending_revision'=>$pendingAmounts],$multiOrderLines);
check($multiRevision['data']['pending_revision']['remaining']===['SKU'=>1],'complete SKU cancellation and repeated SKU quantity normalize');
$multiLocal=[['sku'=>'SKU','quantity'=>1,'reserved'=>1,'unit_price'=>'20','vat_rate'=>'20'],['sku'=>'SKU','quantity'=>1,'reserved'=>1,'unit_price'=>'20','vat_rate'=>'20'],['sku'=>'REMOVE','quantity'=>1,'reserved'=>1,'unit_price'=>'5','vat_rate'=>'20']];
check(\KodPazar\Domain\ProviderPendingRevision::reservationPlan($multiLocal,['SKU'=>1])===[1,0,0],'retain deterministic first reservation and release other lines');
$multiLocal[1]['unit_price']='21';
check(rejects(fn()=>\KodPazar\Domain\ProviderPendingRevision::reservationPlan($multiLocal,['SKU'=>1])),'ambiguous price allocation requires line evidence');
$termLines=[['sku'=>'SKU','quantity'=>1,'price'=>'20','vat_rate'=>'20'],['sku'=>'SKU','quantity'=>1,'price'=>'21','vat_rate'=>'10'],['sku'=>'REMOVE','quantity'=>1,'price'=>'5','vat_rate'=>'20']];
$termInput=$pendingAmounts+['remaining_terms'=>[['sku'=>'SKU','quantity'=>1,'price'=>'21','vat_rate'=>'10']]];
$terms=\KodPazar\Domain\ProviderOrderSnapshot::normalize(['packages'=>$multiPackages,'pending_revision'=>$termInput],$termLines)['data']['pending_revision'];
$multiLocal[1]['vat_rate']='10';
check(\KodPazar\Domain\ProviderPendingRevision::reservationPlan($multiLocal,$terms['remaining'],$terms['remaining_terms'])===[0,1,0],'explicit price and VAT terms retain the correct line');
$invalidTerms=$termInput;$invalidTerms['remaining_terms'][0]['vat_rate']='8';
check(rejects(fn()=>\KodPazar\Domain\ProviderOrderSnapshot::normalize(['packages'=>$multiPackages,'pending_revision'=>$invalidTerms],$termLines)),'forged VAT terms rejected');
$invalidTerms=$termInput;$invalidTerms['remaining_terms'][0]['quantity']=2;
check(rejects(fn()=>\KodPazar\Domain\ProviderOrderSnapshot::normalize(['packages'=>$multiPackages,'pending_revision'=>$invalidTerms],$termLines)),'excess retained terms rejected');

check(rejects(fn()=>\KodPazar\Domain\ProviderPendingRevision::reservationPlan($multiLocal,['SKU'=>3])),'reservation revision cannot increase quantity');

check(\KodPazar\Domain\ReservationExpiry::minutes(['reservation_minutes'=>'10'],'connection:1','pending')===10,'explicit provider reservation deadline accepted');
check(rejects(fn()=>\KodPazar\Domain\ReservationExpiry::minutes(['reservation_minutes'=>'10'],'connection:1','paid')),'paid order cannot receive reservation deadline');



$refundCheck=\KodPazar\Domain\ProviderSettlementReconciliation::compare(['expected_amount'=>'70.00','status'=>'settled','receipts'=>[['amount'=>'70.00']]],['total'=>'100.00','commission'=>'10.00','refund_amount'=>'20.00']);
check($refundCheck['state']==='matched'&&$refundCheck['local_net']==='70.00','completed refunds reduce net settlement');


// Exercise the actual CLI. Only temporary key paths are passed to the child.
(function (): void {
    $dir = sys_get_temp_dir().'/kp-sign-'.bin2hex(random_bytes(12));
    if (!mkdir($dir, 0700)) throw new RuntimeException('Signing fixture directory');
    $key = $dir.'/key';
    $file = $dir.'/package.zip';
    $run = static function (string $path) use ($key): array {
        $proc = proc_open([PHP_BINARY, dirname(__DIR__).'/bin/sign-module.php', $path, $key],
            [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('Cannot start signer');
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($proc), $out, $err];
    };
    try {
        $pair = sodium_crypto_sign_keypair();
        file_put_contents($key, base64_encode(sodium_crypto_sign_secretkey($pair)).PHP_EOL);
        touch($file);
        foreach (['missing'=>$dir.'/absent', 'directory'=>$dir, 'empty'=>$file] as $case=>$path) {
            [$code,$out,$err] = $run($path);
            check($code===1 && $out==='' && str_contains($err,'module package'), "signer rejects $case package without signature");
        }
        $bytes = "PK\x05\x06".str_repeat("\0",18);
        file_put_contents($file, $bytes);
        [$code,$out,$err] = $run($file);
        check($code===0 && $err==='' && sodium_crypto_sign_verify_detached(base64_decode(trim($out),true),$bytes,sodium_crypto_sign_publickey($pair)), 'signer verifies exact binary package');
        file_put_contents($key, 'invalid!');
        [$code,$out,$err] = $run($file);
        check($code===1 && $out==='' && str_contains($err,'Invalid signing key'), 'signer rejects malformed key');
    } finally {
        if (is_file($file)) unlink($file);
        if (is_file($key)) unlink($key);
        rmdir($dir);
    }
})();
