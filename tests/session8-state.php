<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{Config,Database,Mode,HttpError,ApiTokens};
use KodPazar\Domain\{BillingGuard,PurchaseIntents,SubscriptionLifecycle,SubscriptionPeriods,Registration};

$config=Config::read();$db=new Database($config);$phase=$argv[1]??'';
$mode=Mode::packages($config)?'saas':(Mode::saas($config)?'saas-free':'personal');
function ensure(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function output(array $data): void {echo json_encode($data,JSON_THROW_ON_ERROR);exit;}
function session8FinanceWindow(string $startedAt,DateTimeImmutable $now): array {
    $start=new DateTimeImmutable($startedAt);
    ensure($start<=$now,'finance scenario starts before its snapshot');
    return [$start->format('Y-m-d H:i:s'),$now->modify('+1 second')->format('Y-m-d H:i:s')];
}
if($phase==='setup'){
    $tables=array_map(fn($row)=>array_values($row)[0],$db->all('SHOW TABLES'));
    ensure(in_array('purchase_intents',$tables,true)===($mode!=='personal'),'purchase schema mode isolation');
    if($mode!=='saas'){
        try{(new PurchaseIntents($db))->create('Denied','denied-session8@example.invalid',1,1,'fixture');$denied=false;}catch(HttpError $e){$denied=$e->status===404;}
        ensure($denied,'direct purchase service forbidden outside paid SaaS');
        output(['mode'=>$mode]);
    }
    ensure(SubscriptionPeriods::end('2028-01-31 12:30:00',1)==='2028-02-29 12:30:00','leap month end clamp');
    ensure(SubscriptionPeriods::end('2028-02-29 12:30:00',12)==='2029-02-28 12:30:00','annual leap date clamp');
    ensure(SubscriptionLifecycle::prorate(6000,'2026-01-01 00:00:00','2026-01-31 00:00:00','2026-01-11 12:00:00')===4000,'integer proration');
    $plans=[];
    foreach(['basic'=>100,'higher'=>160,'lower'=>50,'zero'=>0] as $key=>$price){
        $db->execute('INSERT INTO plans(name,monthly_price,product_limit,connection_limit) VALUES(?,?,10,5)',['Session 8 '.$key,(string)$price]);
        $plans[$key]=$db->id();
    }
    (new \KodPazar\Domain\PlanTerms($db))->save($plans['basic'],'1000');
    output(['mode'=>$mode,'plans'=>$plans,'firms'=>(int)$db->one('SELECT COUNT(*) n FROM tenants')['n'],'owners'=>(int)$db->one('SELECT COUNT(*) n FROM account_identities')['n']]);
}
$email='session8@example.invalid';
if($phase==='free-approve'){
    ensure($mode==='saas-free','free approval mode');
    $row=$db->one("SELECT id FROM registration_requests WHERE email='session8-free@example.invalid'");
    (new Registration($db))->approve((int)$row['id']);
    $owner=$db->one("SELECT tenant_id FROM account_identities WHERE email='session8-free@example.invalid'");
    ensure($owner!==null&&!$db->one('SELECT tenant_id FROM subscriptions WHERE tenant_id=?',[$owner['tenant_id']]),'free member has no subscription');
    output(['approved'=>true]);
}
if($phase==='expire-intent'){
    $db->execute('UPDATE purchase_intents SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE id=?',[$argv[2]]);
    output(['expired'=>true]);
}
if($phase==='expire-activation'){
    $db->execute('UPDATE purchase_intents SET activation_expires=DATE_SUB(NOW(),INTERVAL 1 SECOND),activation_sent_at=DATE_SUB(NOW(),INTERVAL 3 MINUTE) WHERE id=?',[$argv[2]]);
    output(['expired'=>true]);
}
if($phase==='race'){
    $id=$argv[2];$code=$argv[3];$other=new Database($config);$other->pdo->exec('SET SESSION innodb_lock_wait_timeout=1');
    $db->pdo->beginTransaction();BillingGuard::lock($db);
    try{
        try{(new PurchaseIntents($other))->activate($id,$code,'Session8Password123!','race-fixture');$denied=false;}catch(PDOException $e){$denied=(int)($e->errorInfo[1]??0)===1205;}
        ensure($denied,'second activation must not pass held billing lock');
        ensure(!$db->one('SELECT id FROM account_identities WHERE email=?',[$email]),'blocked activation cannot create identity');
    }finally{$db->pdo->rollBack();}
    output(['blocked'=>true]);
}
$owner=$db->one('SELECT id,tenant_id FROM account_identities WHERE email=?',[$email]);$tenant=(int)($owner['tenant_id']??0);
if($phase==='finance'){
    ensure($mode==='saas','finance fixture paid mode');
    $plan=(int)($argv[2]??0);
    $scope=$plan?0:$tenant;
    // This is a cumulative scenario, not a report for the current calendar day.
    // Anchor before the first payment; activation retains the intent's original cash timestamp.
    $intent=$db->one('SELECT created_at FROM purchase_intents WHERE email=? ORDER BY created_at,id LIMIT 1',[$email]);
    ensure($intent!==null,'finance scenario requires its initial purchase');
    $stamp=new DateTimeImmutable($db->one('SELECT NOW() stamp')['stamp']);
    [$start,$end]=session8FinanceWindow($intent['created_at'],$stamp);
    $ledger=new \KodPazar\Domain\SaasCashLedger($db);
    $cash=$ledger->totals($start,$end,$plan,$scope);
    $contract=(new \KodPazar\Domain\SaasContractMetrics($db))->movement($start,$end,$plan,$scope);
    // Exercise the same range builder and real ledger across a deterministic month/day boundary.
    // Only existing isolated browser-fixture rows are touched, and always rolled back.
    if($plan===0&&$tenant>0&&$db->one("SELECT id FROM subscription_payments WHERE tenant_id=? AND reference='session8-downgrade' AND status='confirmed'",[$tenant])){
        $db->pdo->beginTransaction();
        try{
            foreach(['session8-purchase'=>'2026-01-31 23:59:58','session8-upgrade'=>'2026-01-31 23:59:59','session8-downgrade'=>'2026-02-01 00:00:00'] as $reference=>$received){
                ensure($db->execute("UPDATE subscription_payments SET confirmed_at=? WHERE tenant_id=? AND reference=? AND status='confirmed'",[$received,$tenant,$reference])->rowCount()===1,'expected isolated midnight payment: '.$reference);
            }
            [$first,$last]=session8FinanceWindow('2026-01-31 23:59:57',new DateTimeImmutable('2026-02-01 00:00:01'));
            $edge='2026-02-01 00:00:00';
            $whole=$ledger->totals($first,$last,0,$tenant);
            $before=$ledger->totals($first,$edge,0,$tenant);
            $after=$ledger->totals($edge,$last,0,$tenant);
            ensure((int)$whole['payments']===3&&(float)$whole['amount']===190.0,'midnight cumulative cash must retain all three receipts');
            ensure((int)$before['payments']===2&&(float)$before['amount']===140.0,'previous day excludes midnight boundary');
            ensure((int)$after['payments']===1&&(float)$after['amount']===50.0,'next day includes midnight boundary once');
        }finally{$db->pdo->rollBack();}
    }
    output($cash+$contract);
}
if($phase==='snapshot'){
    $intent=$db->one('SELECT id,state,tenant_id,payment_id,amount,months,plan_id,activation_hash FROM purchase_intents WHERE email=? ORDER BY created_at DESC LIMIT 1',[$email]);
    if($intent)unset($intent['activation_hash']);
    $reviews=(int)$db->one('SELECT COUNT(*) n FROM billing_review_events')['n'];
    $sub=$tenant?$db->one('SELECT * FROM subscriptions WHERE tenant_id=?',[$tenant]):null;
    $policy=$tenant?$db->one('SELECT * FROM subscription_policies WHERE tenant_id=?',[$tenant]):null;
    $payments=$tenant?$db->all('SELECT b.id,b.plan_id,b.amount,b.reference,b.status,q.kind FROM subscription_payments b LEFT JOIN subscription_payment_quotes q ON q.payment_id=b.id WHERE b.tenant_id=? ORDER BY b.id',[$tenant]):[];
    $periods=$tenant?$db->all('SELECT id,plan_id,starts_at,ends_at,list_price,paid_price FROM subscription_periods WHERE tenant_id=? ORDER BY starts_at',[$tenant]):[];
    output(compact('tenant','intent','sub','policy','payments','periods','reviews')+['firms'=>(int)$db->one('SELECT COUNT(*) n FROM tenants')['n'],'owners'=>(int)$db->one('SELECT COUNT(*) n FROM account_identities')['n']]);
}
ensure($mode==='saas'&&$tenant>0,'paid fixture owner required');
if($phase==='proration-window'){
    $db->transaction(function()use($db,$tenant){
        $now=$db->one('SELECT NOW() stamp')['stamp'];$start=(new DateTimeImmutable($now))->modify('-10 days')->format('Y-m-d H:i:s');$end=(new DateTimeImmutable($now))->modify('+20 days')->format('Y-m-d H:i:s');
        $db->execute('UPDATE subscription_periods SET starts_at=?,ends_at=? WHERE tenant_id=?',[$start,$end,$tenant]);
        $db->execute('UPDATE subscriptions SET ends_at=? WHERE tenant_id=?',[$end,$tenant]);
    });
    $token=(new ApiTokens($db))->issue($tenant,'Session8 HTTP',['products.read','products.write']);
    output(['token'=>$token]);
}
if($phase==='advance-downgrade'){
    $db->transaction(function()use($db,$tenant){
        $s=$db->one('SELECT * FROM subscriptions WHERE tenant_id=? FOR UPDATE',[$tenant]);$old=$s['ends_at'];
        $edge=$db->one('SELECT DATE_SUB(NOW(),INTERVAL 1 SECOND) stamp')['stamp'];
        $db->execute('UPDATE subscription_periods SET ends_at=? WHERE tenant_id=? AND ends_at=?',[$edge,$tenant,$old]);
        $db->execute('UPDATE subscription_periods SET starts_at=?,ends_at=? WHERE tenant_id=? AND starts_at=?',[$edge,SubscriptionPeriods::end($edge,1),$tenant,$old]);
        $db->execute('UPDATE subscriptions SET ends_at=? WHERE tenant_id=?',[$edge,$tenant]);
    });
    output(['advanced'=>true]);
}
if($phase==='expire-subscription'){
    $days=(int)$argv[2];ensure(in_array($days,[1,8],true),'invalid fixture offset');
    $db->execute("UPDATE subscriptions SET ends_at=DATE_SUB(NOW(),INTERVAL $days DAY) WHERE tenant_id=?",[$tenant]);
    output(['expired'=>true]);
}
throw new RuntimeException('Unknown fixture phase.');
