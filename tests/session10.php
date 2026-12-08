<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,Mode,AccountCredentials,Roles,HttpError};
use KodPazar\Domain\{NotificationEvents,Notifications,NotificationMail,NotificationPreferences,ReportPdf,DashboardPreferences,DashboardComponents,ReportPeriod};
use KodPazar\Modules\Registry;

function ensure10(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
$config=Config::read();$db=new Database($config);$registry=new Registry($db,$config);
$owner=$db->one("SELECT id,tenant_id,role,email FROM account_identities WHERE email=? AND role='owner' AND active=1",[Mode::packages($config)?'tenant@example.invalid':(Mode::saas($config)?'free@example.invalid':'owner@example.invalid')]);
ensure10($owner!==null,'fixture owner');$tenant=(int)$owner['tenant_id'];
$db->pdo->beginTransaction();
try{
    $accounts=new AccountCredentials($db);$roles=new Roles($db);
    $ids=[];$actors=[];
    foreach(['a','b'] as $key){
        $ids[$key]=$accounts->createStaff($tenant,'session10-'.$key.'@example.invalid','Session10Password123!');
        $role=$roles->save($tenant,0,'Session10 '.$key,['dashboard.read','inventory.read','reports.read']);
        $roles->assign($tenant,$ids[$key],$role);$actors[$key]=['id'=>$ids[$key],'tenant_id'=>$tenant,'role'=>'staff'];$actors[$key]['permissions']=['dashboard.read','inventory.read','reports.read'];
    }
    $prefs=new NotificationPreferences($db);$events=new NotificationEvents($db);$notify=new Notifications($db);$mail=new NotificationMail($db);
    $prefs->save($tenant,$actors['a'],['stock.low'],['stock.low']);
    $prefs->save($tenant,$actors['b'],['stock.low'],[]);
    $baseline=$notify->unreadCount($tenant,$actors['a']);
    for($i=0;$i<105;$i++)$events->record($tenant,'stock.low',json_encode(['variant_id'=>123456,'available'=>$i,'minimum'=>200],JSON_THROW_ON_ERROR));
    $event=$db->id();
    ensure10($notify->unreadCount($tenant,$actors['a'])===$baseline+105,'unread count is not capped at 100');
    $first=$notify->page($tenant,$actors['a'],'unread','stock.low',0,50);
    $second=$notify->page($tenant,$actors['a'],'unread','stock.low',$first['next'],50);
    ensure10(count($first['rows'])===50&&count($second['rows'])===50&&!array_intersect(array_column($first['rows'],'id'),array_column($second['rows'],'id')),'keyset pages never overlap');
    $id=(int)$first['rows'][0]['id'];$notify->read($tenant,$actors['a'],$id);
    ensure10($notify->unreadCount($tenant,$actors['a'])===$baseline+104,'single read');
    ensure10($notify->unreadCount($tenant,$actors['b'])>=$baseline+105,'read state per user');
    $notify->readAll($tenant,$actors['a']);ensure10($notify->unreadCount($tenant,$actors['a'])===0,'bulk read beyond page');
    try{$notify->read($tenant+99999,$actors['a'],$id);$denied=false;}catch(HttpError $e){$denied=$e->status===404;}
    ensure10($denied,'foreign tenant rejected');
    // Keep a single test delivery queued and use the rest to verify interrupted handoff semantics.
    $db->execute("UPDATE notification_deliveries SET status='skipped' WHERE status='queued' AND (user_id<>? OR event_id<>?)",[$ids['a'],$id]);
    $delivery=(int)$db->one('SELECT id FROM notification_deliveries WHERE user_id=? AND event_id=?',[$ids['a'],$id])['id'];
    $calls=0;
    $transport=function($recipient,$subject,$body)use(&$calls){
        if($recipient!=='session10-a@example.invalid')return false;
        $calls++;ensure10(!str_contains($body,'123456')&&!str_contains($body,'@example.invalid'),'mail contains no event details');return false;
    };
    for($i=1;$i<=3;$i++){
        $mail->tick($transport);
        $row=$db->one('SELECT status,attempts FROM notification_deliveries WHERE id=?',[$delivery]);
        ensure10((int)$row['attempts']===$i&&$row['status']===($i===3?'failed':'queued'),'bounded retry');
        $db->execute('UPDATE notification_deliveries SET available_at=NOW() WHERE id=?',[$delivery]);
    }
    ensure10($calls===3,'only three attempts');$mail->tick($transport);ensure10($calls===3,'terminal not retried');
    $db->execute("UPDATE notification_deliveries SET status='sending',available_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE id=?",[$delivery]);
    ensure10($mail->recoverStale()>=1,'stale sending recovered');$mail->tick($transport);ensure10($calls===3,'ambiguous handoff not retried');
    $db->execute("UPDATE notification_deliveries SET status='queued',attempts=0,available_at=NOW() WHERE id=?",[$delivery]);
    $prefs->save($tenant,$actors['a'],['stock.low'],[]);
    $mail->tick($transport);ensure10($calls===3&&$db->one('SELECT status FROM notification_deliveries WHERE id=?',[$delivery])['status']==='skipped','revoked preference prevents queued delivery');
    $prefs->save($tenant,$actors['a'],['stock.low'],['stock.low']);
    $db->execute("UPDATE notification_deliveries SET status='queued',attempts=0,available_at=NOW() WHERE id=?",[$delivery]);
    $db->execute('UPDATE account_identities SET active=0 WHERE id=?',[$ids['a']]);
    $mail->tick($transport);ensure10($calls===3&&$db->one('SELECT status FROM notification_deliveries WHERE id=?',[$delivery])['status']==='skipped','inactive account skipped');
    $db->execute('UPDATE account_identities SET active=1 WHERE id=?',[$ids['a']]);
    $db->execute("UPDATE notification_deliveries SET status='queued',attempts=0,available_at=NOW() WHERE id=?",[$delivery]);
    ensure10($mail->tick()===1&&$db->one('SELECT status FROM notification_deliveries WHERE id=?',[$delivery])['status']==='accepted','configured local mail transport accepted');
    $captured=file_get_contents(Config::directory().'/session8-mail.log');
    ensure10(str_contains($captured,'session10-a@example.invalid')&&str_contains($captured,'Kritik stok eşiği')&&!str_contains($captured,'123456'),'captured MTA notification body');
    if(!Mode::saas($config)){
        try{new \KodPazar\Domain\PlatformDashboardPreferences($db);$denied=false;}catch(HttpError $e){$denied=$e->status===404;}
        ensure10($denied,'platform dashboard service unavailable in personal mode');
    }else{
        try{(new \KodPazar\Domain\PlatformDashboardPreferences($db))->read((int)$owner['id']);$denied=false;}catch(HttpError $e){$denied=$e->status===403;}
        ensure10($denied,'tenant owner cannot read platform dashboard preferences');
    }
    $layout=new DashboardPreferences($db);$components=new DashboardComponents($db,$registry);
    $items=$components->items($actors['a'],$components->modules($tenant,$actors['a'],ReportPeriod::fromQuery([])));
    ensure10(array_column($items,'id')===['core:sales','core:orders'],'staff cannot request financial or module cards');
    $layout->save($tenant,$ids['a'],array_column($items,'id'),['core:orders','core:finance'],['core:sales'],['core:orders'=>'12','core:finance'=>'12']);
    ensure10($layout->read($tenant,$ids['a'])===['order'=>['core:orders'],'hidden'=>['core:sales'],'widths'=>['core:orders'=>'12']],'only allowed layout stored');
    ensure10($layout->read($tenant,$ids['b'])===[],'layout is user-specific');
    ensure10(in_array('subscription.expiring',$prefs->allowed($owner),true)===Mode::packages($config),'billing reminder preference mode isolation');
}finally{$db->pdo->rollBack();}
$pdf=ReportPdf::build('KodPazar - Türkçe rapor',array_merge([['İşletme','Çağrı','Ölçüm','Şişli','Güçlü','(x) \\ /']],array_fill(0,90,['Satış','123.45'])));
ensure10(str_starts_with($pdf,'%PDF-1.4')&&str_ends_with($pdf,"%%EOF\n"),'PDF structure');
ensure10(str_contains($pdf,'/Count 3'),'PDF multi-page');
preg_match('/startxref\n(\d+)\n%%EOF/',$pdf,$match);ensure10(substr($pdf,(int)$match[1],4)==='xref','PDF cross-reference exact');
file_put_contents(Config::directory().'/session10-report.pdf',$pdf);
echo "PASS session 10 notification audience, unread pagination, mail retry/skip/recovery, layout scope and PDF structure\n";
