<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{Config,Database,Mode,HttpError};
use KodPazar\Domain\{SaasFinanceRange,SaasFinanceReport,SaasFinanceExport,SaasCashLedger,SaasContractMetrics};

function ensure(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function money($value,string $expected,string $label): void {ensure(number_format((float)$value,2,'.','')===$expected,$label.' got '.(string)$value);}
$config=Config::read();$db=new Database($config);
if(!Mode::packages($config)){
    foreach([SaasFinanceReport::class,SaasCashLedger::class,SaasContractMetrics::class] as $service){
        try{new $service($db);$denied=false;}catch(HttpError $e){$denied=$e->status===404;}
        ensure($denied,'Finance service unavailable outside paid SaaS: '.$service);
    }
    echo "PASS session 9 service isolation\n";exit;
}
$plan=function(string $name,string $price)use($db): int{
    $db->execute('INSERT INTO plans(name,monthly_price) VALUES(?,?)',[$name,$price]);return $db->id();
};
$basic=$plan('Session9 Basic','999');$higher=$plan('Session9 Higher','888');$isolated=$plan('Session9 Unrelated','777');
$tenant=function(string $name)use($db): int{$db->execute('INSERT INTO tenants(name) VALUES(?)',[$name]);return $db->id();};
$a=$tenant('Session9 A');$b=$tenant('Session9 B');$c=$tenant('Session9 C');$d=$tenant('Session9 D');$other=$tenant('Session9 unrelated');
$payment=function(int $t,int $p,string $amount,string $quote,int $months,string $date,string $reference,string $status='confirmed')use($db): int{
    $db->execute('INSERT INTO subscription_payments(tenant_id,plan_id,amount,status,reference,created_at,confirmed_at) VALUES(?,?,?,?,?,?,?)',
        [$t,$p,$amount,$status,$reference,$date,$status==='confirmed'?$date:null]);$id=$db->id();
    $db->execute('INSERT INTO payment_terms(payment_id,months,quoted_price) VALUES(?,?,?)',[$id,$months,$quote]);return $id;
};
$period=function(int $t,int $p,string $amount,string $quote,int $months,string $start,string $end,string $date,string $reference,string $kind='renewal')use($db,$payment): array{
    $id=$payment($t,$p,$amount,$quote,$months,$date,$reference);
    $db->execute('INSERT INTO subscription_periods(tenant_id,plan_id,payment_id,months,starts_at,ends_at,list_price,paid_price) VALUES(?,?,?,?,?,?,?,?)',[$t,$p,$id,$months,$start,$end,$quote,$amount]);
    $periodId=$db->id();
    $db->execute('INSERT INTO subscription_change_history(tenant_id,payment_id,to_plan_id,kind,amount,effective_at,created_at) VALUES(?,?,?,?,?,?,?)',[$t,$id,$p,$kind,$amount,$start,$date]);
    return [$id,$periodId];
};
$start='2025-02-01 00:00:00';$end='2025-03-01 00:00:00';
$period($a,$basic,'80','100',1,'2025-01-10 00:00:00','2025-02-10 00:00:00','2025-01-10 00:00:00','s9-a-start','initial_purchase');
[, $cycle]=$period($a,$basic,'100','100',1,'2025-02-10 00:00:00','2025-03-10 00:00:00','2025-02-09 00:00:00','s9-a-renew');
$upgrade=$payment($a,$higher,'40','160',1,'2025-02-20 00:00:00','s9-a-upgrade');
$db->execute("INSERT INTO subscription_payment_quotes(payment_id,kind,expires_at,period_id,period_price,period_paid) VALUES(?,'upgrade','2025-02-20 00:15:00',?,'100','100')",[$upgrade,$cycle]);
$db->execute("INSERT INTO subscription_change_history(tenant_id,payment_id,from_plan_id,to_plan_id,kind,amount,effective_at,created_at) VALUES(?,?,?,?,'upgrade','40','2025-02-20 00:00:00','2025-02-20 00:00:00')",[$a,$upgrade,$basic,$higher]);
$db->execute("UPDATE subscription_periods SET plan_id=?,list_price='160',paid_price='140' WHERE id=?",[$higher,$cycle]);
$period($b,$basic,'100','100',1,'2025-01-15 00:00:00','2025-02-15 00:00:00','2025-01-15 00:00:00','s9-b-start','initial_purchase');
$period($c,$basic,'1080','1200',12,'2025-01-01 00:00:00','2026-01-01 00:00:00','2025-01-01 00:00:00','s9-c-annual','initial_purchase');
[$initial,$cycleD]=$period($d,$basic,'100','100',1,'2025-02-05 00:00:00','2025-03-05 00:00:00','2025-02-05 00:00:00','s9-d-start','initial_purchase');
$intent=function(string $name,string $state,string $amount,string $reference,?string $paid,?int $tenantId=null,?int $paymentId=null)use($db,$basic): void{
    $db->execute('INSERT INTO purchase_intents(id,email,company,plan_id,months,amount,state,created_at,expires_at,reference,paid_at,tenant_id,payment_id,activated_at) VALUES(?,?,?,?,1,?,?,?,?,?,?,?,?,?)',
        [hash('sha256',$name),$name.'@example.invalid',$name,$basic,$amount,$state,'2025-02-05 00:00:00','2025-02-05 00:30:00',$reference,$paid,$tenantId,$paymentId,$paymentId?'2025-02-05 00:00:00':null]);
};
$intent('Session9 activated','activated','100','s9-d-start','2025-02-05 00:00:00',$d,$initial);
$intent('Session9 paid unactivated','paid','200','s9-e-paid','2025-02-12 00:00:00');
$intent('Session9 failed','failed','300','s9-f-failed',null);
$payment($a,$basic,'999','999',1,'2025-02-24 00:00:00','s9-pending','pending');
$payment($a,$basic,'999','999',1,'2025-02-25 00:00:00','s9-cancelled','cancelled');
// Outside the tested tenant and plan: historic cash, but no verified contract period.
$payment($other,$isolated,'777','777',1,'2025-02-11 00:00:00','s9-unrelated');
$db->execute("INSERT INTO billing_review_events(body_hash,event_hash,reference,amount,reason) VALUES(?,?,?,'9999','fixture rejected')",[hash('sha256','s9-review'),hash('sha256','s9-review-event'),'s9-rejected']);
$range=SaasFinanceRange::read($db,['from'=>'2025-02-01','to'=>'2025-02-28']);
$report=new SaasFinanceReport($db);
$r=$report->read($range);$m=$r['current'];
money($m['mrr'],'350.00','historical MRR');money($m['arr'],'4200.00','annual normalization');
money($m['opening_mrr'],'270.00','opening MRR before upgrade');money($m['churn_rate'],'33.33','cohort churn');
ensure((int)$m['opening_customers']===3&&(int)$m['closing_customers']===3&&(int)$m['churned']===1&&(int)$m['added']===1,'cohort counts');
ensure((int)$m['migrated_out']===1,'package migration not churn');
ensure((int)$m['due']===2&&(int)$m['renewed']===1,'renewals denominator');money($m['renewal_rate'],'50.00','on-time renewal');money($m['renewal_by_close_rate'],'50.00','renewed by cutoff');
money($m['amount'],'1217.00','cash includes unactivated, excludes failed/pending and no double count');
money($m['unactivated_amount'],'200.00','unactivated cash');money($m['upgrade_amount'],'40.00','prorated cash');
ensure((int)$m['payments']===5,'five verified cash records');
money($r['previous']['amount'],'180.00','previous equal duration cash');
ensure(count($r['monthly'])===1,'monthly bucket');money($r['monthly'][0]['mrr'],'350.00','monthly endpoint');
$plans=array_column($r['byPlan'],null,'plan_id');money($plans[$basic]['mrr'],'190.00','basic snapshot');money($plans[$basic]['amount'],'400.00','basic cash');money($plans[$higher]['mrr'],'160.00','upgraded snapshot');
$filter=SaasFinanceRange::read($db,$range->query()+[]);$filter->plan=$basic;
$x=$report->read($filter);money($x['current']['mrr'],'190.00','plan filter');money($x['current']['churn_rate'],'33.33','plan cohort across migrations');
$filter->tenant=$a;
$x=$report->read($filter);money($x['current']['amount'],'100.00','tenant and plan cash');
ensure((int)$x['current']['churned']===0,'plan migration for tenant not churn');
$filter->plan=0;$x=$report->read($filter);money($x['current']['mrr'],'160.00','tenant MRR');money($x['current']['amount'],'140.00','tenant cash');
$before=SaasFinanceRange::read($db,['from'=>'2025-02-11','to'=>'2025-02-19','tenant_id'=>$a]);
money($report->read($before)['current']['mrr'],'100.00','upgrade must not rewrite historical MRR');
$state=SaasFinanceRange::read($db,['from'=>'2025-02-01','to'=>'2025-02-28','payment_state'=>'paid_unactivated']);
$x=$report->read($state);ensure(count($x['payments'])===1&&$x['payments'][0]['state']==='paid_unactivated','payment status filter');
money($x['current']['amount'],'1217.00','history status filter does not distort totals');
$none=SaasFinanceRange::read($db,['from'=>'2024-01-01','to'=>'2024-01-31','plan_id'=>$basic]);
$x=$report->read($none);ensure($x['current']['churn_rate']===null&&$x['current']['renewal_rate']===null,'zero denominator is unknown, not zero');
foreach([['from'=>'2025-02-30','to'=>'2025-02-28'],['from'=>'2024-01-01','to'=>'2025-02-28'],['plan_id'=>'-1'],['tenant_id'=>'999999999'],['payment_state'=>'bad']] as $bad){
    try{SaasFinanceRange::read($db,$bad);$denied=false;}catch(HttpError $e){$denied=$e->status===422;}
    ensure($denied,'invalid filter rejected');
}
$rows=SaasFinanceExport::rows($range,$report->read($range,true));
ensure(count($rows)>25,'full report export');
$numeric=SaasFinanceExport::rows($range,$report->read($range,true),true);
$moneyRow=array_values(array_filter($numeric,static fn($row)=>($row[0]??'')==='MRR (TL)'))[0];
ensure(is_float($moneyRow[1])&&$moneyRow[1]===350.0,'XLSX metrics are numeric');
// A late return after a paid period ended is renewed by cutoff, not on time.
$latePlan=$plan('Session9 Late','250');$lateTenant=$tenant('Session9 late renewal');
$period($lateTenant,$latePlan,'250','250',1,'2025-01-10 00:00:00','2025-02-10 00:00:00','2025-01-10 00:00:00','s9-late-old');
$period($lateTenant,$latePlan,'250','250',1,'2025-02-18 00:00:00','2025-03-18 00:00:00','2025-02-18 00:00:00','s9-late-new');
$lateRange=SaasFinanceRange::read($db,['from'=>'2025-02-01','to'=>'2025-02-28','plan_id'=>$latePlan]);
$late=$report->read($lateRange)['current'];ensure((int)$late['due']===1&&(int)$late['renewed']===0&&(int)$late['renewed_by_close']===1,'late renewal separate from on-time');
money($late['renewal_by_close_rate'],'100.00','late renewal by cutoff');
// Keep browser fixtures' original unfiltered report stable.
$db->execute('UPDATE subscription_change_history SET created_at=DATE_ADD(created_at,INTERVAL 1 YEAR),effective_at=DATE_ADD(effective_at,INTERVAL 1 YEAR) WHERE tenant_id=?',[$lateTenant]);
$db->execute('UPDATE subscription_periods SET starts_at=DATE_ADD(starts_at,INTERVAL 1 YEAR),ends_at=DATE_ADD(ends_at,INTERVAL 1 YEAR) WHERE tenant_id=?',[$lateTenant]);
$db->execute('UPDATE subscription_payments SET created_at=DATE_ADD(created_at,INTERVAL 1 YEAR),confirmed_at=DATE_ADD(confirmed_at,INTERVAL 1 YEAR) WHERE tenant_id=?',[$lateTenant]);
file_put_contents(Config::directory().'/session9-fixture.json',json_encode(compact('basic','higher','a','b','c','d','isolated'),JSON_THROW_ON_ERROR));
echo "PASS session 9 historical MRR ARR, annual/discount/upgrade, cohort churn, renewal, cash dedupe, filters and exports\n";
