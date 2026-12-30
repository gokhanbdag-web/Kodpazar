<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{Config,Database,Mode,AccountCredentials,HttpError};
use KodPazar\Domain\{PublicSite,PublicPlanProfile,PlanTerms};
use KodPazar\Http\AdminLoginPath;

function check14(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); }
$config=Config::read();$db=new Database($config);
$mode=Mode::packages($config)?'saas':(Mode::saas($config)?'saas-free':'personal');
if(($argv[1]??'')==='snapshot'){
    echo json_encode(['tenants'=>(int)$db->one('SELECT COUNT(*) n FROM tenants')['n'],'identities'=>(int)$db->one('SELECT COUNT(*) n FROM account_identities')['n'],'intents'=>Mode::saas($config)?(int)$db->one('SELECT COUNT(*) n FROM purchase_intents')['n']:0],JSON_THROW_ON_ERROR);exit;
}
if(($argv[1]??'')==='premium-mfa-fixture'){
    check14(Mode::saas($config),'SaaS MFA fixture only');
    $email='premium-mfa-'.bin2hex(random_bytes(6)).'@example.invalid';
    $password='PremiumMfaFixture123!';
    $db->transaction(function()use($db,$email,$password){
        $db->execute("INSERT INTO account_identities(tenant_id,email,role,active) VALUES(NULL,?,'platform_admin',1)",[$email]);
        $id=$db->id();
        $db->execute('INSERT INTO platform_admins(user_id,password_hash) VALUES(?,?)',[$id,password_hash($password,PASSWORD_DEFAULT)]);
    });
    echo json_encode(['email'=>$email,'password'=>$password,'adminPath'=>AdminLoginPath::url($config)],JSON_THROW_ON_ERROR);exit;
}
if(str_starts_with($argv[1]??'','marketing-state-')){
    check14(Mode::saas($config),'Marketing fixture SaaS only');
    $id='marketing-ci-state';
    $state=substr($argv[1],strlen('marketing-state-'));
    check14(in_array($state,['active','inactive','blocked','uninstalled','cleanup'],true),'Unknown marketing state');
    if($state==='cleanup'){$db->execute('DELETE FROM modules WHERE id=?',[$id]);echo json_encode(['ok'=>true]);exit;}
    $manifest=\KodPazar\Modules\Manifest::validate(['id'=>$id,'name'=>'CI marketing fixture','type'=>'marketplace','version'=>'1.0.0','core_min'=>'1.0.0','php_min'=>'8.0.0','entrypoint'=>'adapter.php','dependencies'=>$state==='blocked'?['marketing-ci-missing'=>['min'=>'1.0.0']]:[]]);
    $db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE manifest=VALUES(manifest),installed=VALUES(installed),active=VALUES(active)',[$id,$manifest['name'],'marketplace','1.0.0',json_encode($manifest,JSON_THROW_ON_ERROR),(int)($state!=='uninstalled'),(int)in_array($state,['active','blocked'],true)]);
    echo json_encode(['ok'=>true]);exit;
}
check14(($argv[1]??'')==='setup','Unknown phase');
$tables=array_map(fn($row)=>array_values($row)[0],$db->all('SHOW TABLES'));
foreach(['public_site_settings','public_site_pages','public_site_links','public_site_presentation','public_plan_profiles','public_site_sections','public_site_brands','public_site_menus','public_site_navigation','public_site_page_design','public_site_page_drafts','public_site_page_history','public_site_page_routes','public_site_media','public_site_media_uses'] as $table)check14(in_array($table,$tables,true)===Mode::saas($config),'Site schema mode isolation: '.$table);
if(!Mode::saas($config)){
    try{new PublicSite($db,$config);throw new RuntimeException('Personal site service allowed');}catch(HttpError $e){check14($e->status===404,'Personal site service status');}
    echo json_encode(['mode'=>$mode]);exit;
}
$siteDefaults=new PublicSite($db,$config);
check14(str_contains($siteDefaults->page('home')['body'],'İşletmenizin kontrolü tek bir yerde'),'UTF-8 default homepage content');
check14(str_contains($siteDefaults->settings()['tagline'],'İşletmenizin'),'UTF-8 default tagline');
$charset=$db->one("SELECT CHARACTER_SET_NAME AS cs FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='public_site_pages' AND COLUMN_NAME='body'");
check14($charset['cs']==='utf8mb4','Public site text charset');
$admin=$db->one("SELECT id,email,tenant_id,role FROM account_identities WHERE role='platform_admin' AND active=1 ORDER BY id LIMIT 1");
check14($admin!==null,'Admin missing');
$code=bin2hex(random_bytes(10));
$table=(new AccountCredentials($db))->securityTable((int)$admin['id'],'recovery');
$db->execute('INSERT INTO '.$table.'(user_id,code_hash) VALUES(?,?)',[$admin['id'],hash('sha256',$code)]);
$audience=Mode::packages($config)?'paid':'free';
$other=$audience==='paid'?'free':'paid';
$db->execute("INSERT INTO public_site_pages(audience,slug,title,summary,body,published) VALUES(?,'other-mode-fixture','Other mode secret title','','<p>OTHER_MODE_CONTENT</p>',1)",[$other]);
$otherId=$db->id();
$db->execute("INSERT INTO public_site_links(audience,placement,label,target,position) VALUES(?,'header','Other mode link','page:other-mode-fixture',1)",[$other]);
$db->execute("INSERT INTO public_site_brands(audience,category,name,image_mime,image_data) VALUES(?,'marketplace','Other audience media fixture','image/png',?)",[$other,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aKxkAAAAASUVORK5CYII=',true)]);
$otherBrandId=$db->id();
$plans=[];
if($audience==='paid'){
    foreach(['both'=>123,'monthly'=>50,'annual'=>0,'hidden'=>75,'inactive'=>40,'zero'=>0] as $kind=>$price){
        $db->execute('INSERT INTO plans(name,monthly_price,product_limit,connection_limit,active) VALUES(?,?,17,3,?)',['Site14 '.$kind,$price,(int)($kind!=='inactive')]);
        $plans[$kind]=$db->id();
    }
    (new PlanTerms($db))->save($plans['both'],'1234');
    (new PlanTerms($db))->save($plans['annual'],'700');
    (new PublicPlanProfile($db))->save($admin,['plan_id'=>$plans['hidden'],'revision'=>0,'position'=>1,'description'=>'Hidden fixture','listed'=>'0','featured'=>'0']);
}
echo json_encode(['mode'=>$mode,'audience'=>$audience,'other'=>$other,'otherId'=>$otherId,'otherBrandId'=>$otherBrandId,'adminPath'=>AdminLoginPath::url($config),'adminEmail'=>$admin['email'],'code'=>$code,'plans'=>$plans],JSON_THROW_ON_ERROR);
