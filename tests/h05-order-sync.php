<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Modules\HubOrderSync;

$check=static function(bool $ok,string $name): void {if(!$ok)throw new RuntimeException($name);echo "PASS H05 order SDK $name\n";};
$deny=static function(callable $action,string $name)use($check):void{try{$action();}catch(RuntimeException $e){$check(true,$name);return;}$check(false,$name);};
$p=['ref'=>str_repeat('1',32),'revision'=>2,'source_version'=>3,'sku'=>'sdk-sku','product_ref'=>'item-37','quantity'=>2,'category_id'=>7,'price_minor'=>12345,'currency'=>'TRY','currency_scale'=>2,
    'policy'=>['target_app_id'=>4,'tariff'=>['category_id'=>6,'version'=>2,'valid_from'=>'2026-01-01 00:00:00','commission_bps'=>400,'vat_bps'=>2000,'vat_mode'=>'exclusive','rounding'=>'half_up_minor']]];
$digest=hash('sha256',json_encode($p,JSON_THROW_ON_ERROR));$projection=['projection'=>$p,'digest'=>$digest];
$ref=hash('sha256','private-order');$orderId=str_repeat('a',32);$terms=HubOrderSync::terms($p);$termsDigest=HubOrderSync::termsDigest($digest,$terms);
$args=['ref'=>$p['ref'],'revision'=>$p['revision'],'digest'=>$digest,'order_ref'=>$ref,'order_revision'=>0,'action'=>'reserve','quantity'=>1];
$eventDigest=hash('sha256',json_encode(['h05.order',$args],JSON_THROW_ON_ERROR));
$pending=['order_id'=>$orderId,'order_ref'=>$ref,'order_revision'=>1,'current_revision'=>1,'action'=>'reserve','event_digest'=>$eventDigest,'prior_state'=>'requested','state'=>'requested','created_at'=>'2026-01-01 00:01:00','confirmed_at'=>null,'pending'=>true,'accepted'=>null,'receipt_ref'=>null,
    'ref'=>$p['ref'],'revision'=>$p['revision'],'digest'=>$digest,'sku'=>$p['sku'],'quantity'=>1,'terms'=>$terms,'terms_digest'=>$termsDigest,'duplicate'=>false];
$receipt=['order_id'=>$orderId,'order_revision'=>1,'event_digest'=>$eventDigest,'terms_digest'=>$termsDigest,'receipt_ref'=>hash('sha256','local-durable-receipt'),'accepted'=>true];
$confirmed=array_replace($pending,['pending'=>false,'accepted'=>true,'receipt_ref'=>$receipt['receipt_ref'],'confirmed_at'=>'2026-01-01 00:02:00','state'=>'reserved']);
$check(HubOrderSync::targetRequest(static function($action,$body)use($args,$pending){if($action!=='order-request'||$body!==$args)throw new RuntimeException('canonical mismatch');return $pending;},$projection,$ref,0,'reserve',1)===$pending,'canonical target request validates exact projection and event');
$deny(fn()=>HubOrderSync::targetRequest(fn()=>$pending,array_replace($projection,['digest'=>str_repeat('0',64)]),$ref,0,'reserve',1),'corrupted projection denied before send');
$badTerms=$terms;$badTerms['price_minor']=999;
$bad=array_replace($pending,['terms'=>$badTerms,'terms_digest'=>HubOrderSync::termsDigest($digest,$badTerms)]);
$deny(fn()=>HubOrderSync::targetRequest(fn()=>$bad,$projection,$ref,0,'reserve',1),'different commercial terms denied even with self-consistent digest');
$deny(fn()=>HubOrderSync::validate(array_replace($pending,['quantity'=>2]),$p['sku']),'tampered quantity invalidates request digest');
$deny(fn()=>HubOrderSync::validate(array_replace($pending,['accepted'=>true]),$p['sku']),'pending response cannot claim acceptance');
$deny(fn()=>HubOrderSync::validate(array_replace($confirmed,['receipt_ref'=>null]),$p['sku']),'confirmed response cannot omit durable receipt');
$writes=0;$acks=0;$applied=false;$localReceipt=null;$hub=$pending;
$commit=static function(array $e)use(&$writes,&$applied,&$localReceipt,$receipt){$writes++;if(!$applied){$localReceipt=$receipt;$applied=true;}return $localReceipt;};
$call=static function(string $action,array $body)use(&$hub,&$acks,$confirmed,$receipt){
    if($action==='source-order-event')return $hub;
    if($action==='source-order-confirm'){if($body!==array_intersect_key($receipt,array_flip(['order_id','order_revision','event_digest','receipt_ref','accepted'])))throw new RuntimeException('wrong ack');$acks++;$hub=$confirmed;return $hub;}
    throw new RuntimeException('unexpected action');
};
$deny(fn()=>HubOrderSync::settle(static function($action,$body)use($call){if($action==='source-order-confirm')throw new RuntimeException('simulated lost link before ack');return $call($action,$body);},$commit,$pending,$p['sku']),'transport failure after local commit is not fabricated as rejection');
$check($applied&&$writes===1&&$acks===0,'local commit retained and remote not acknowledged after failure');
$check(HubOrderSync::settle($call,$commit,$pending,$p['sku'])===$confirmed&&$writes===2&&$acks===1,'retry uses persisted receipt, no duplicate mutation');
$check(HubOrderSync::settle($call,$commit,$pending,$p['sku'])===$confirmed&&$writes===2&&$acks===1,'already confirmed historical event never calls commit again');
$deny(fn()=>HubOrderSync::settle(fn()=>$bad,$commit,$pending,$p['sku']),'changed event on reread denied before commit');
$deny(fn()=>HubOrderSync::sourcePage(fn()=>['orders'=>[$pending,array_replace($pending,['order_id'=>str_repeat('b',32),'quantity'=>2])],'next_after'=>null],$commit,$p['sku']), 'entire page validates before applying any event');
$check($writes===2,'invalid second page row caused no local work');
$deny(fn()=>HubOrderSync::sourcePage(fn()=>['orders'=>[$pending,$pending],'next_after'=>null],$commit,$p['sku']),'duplicate or nonadvancing page denied');
$deny(fn()=>HubOrderSync::sourcePage(fn()=>['orders'=>[$pending],'next_after'=>str_repeat('c',32)],$commit,$p['sku'],'',1),'incorrect continuation cursor denied');
$check(HubOrderSync::targetRead(fn($action,$body)=>$action==='order-event'&&$body['order_revision']===1?$confirmed:[], $projection,$ref,1,1)===$confirmed,'target historical receipt validates exact terms and identity');
$check(HubOrderSync::reconcileReceipt($call,$pending,$receipt,$p['sku'])===$confirmed&&$writes===2&&$acks===1,'local durable receipt independently reconciles exact confirmed history');
$deny(fn()=>HubOrderSync::reconcileReceipt($call,$pending,array_replace($receipt,['receipt_ref'=>str_repeat('e',64)]),$p['sku']),'disagreeing receipt after recovery fails closed');
$deny(fn()=>HubOrderSync::reconcileReceipt(fn()=>throw new RuntimeException('history absent'),$pending,$receipt,$p['sku']),'missing remote history never creates new order');

$deny(fn()=>HubOrderSync::validate(array_replace($pending,['created_at'=>'2026-02-29 12:00:00']),$p['sku']),'nonexistent calendar day rejected');
$deny(fn()=>HubOrderSync::validate(array_replace($confirmed,['confirmed_at'=>'2026-01-01 24:00:00']),$p['sku']),'impossible confirmation time rejected');
$invalidTariff=$terms;$invalidTariff['tariff']['valid_from']='2026-04-31 00:00:00';
$deny(fn()=>HubOrderSync::termsDigest($digest,$invalidTariff),'invalid tariff effective date rejected');
HubOrderSync::validate(array_replace($pending,['created_at'=>'2024-02-29 23:59:59']),$p['sku']);
$reads=0;
$sparse=static function($action)use(&$reads,$pending,$confirmed){
    if($action==='source-order-list')return ['orders'=>[1=>$pending],'next_after'=>null];
    $reads++;return $confirmed;
};
$deny(fn()=>HubOrderSync::sourcePage($sparse,$commit,$p['sku']),'sparse order page rejected');
$check($reads===0&&$writes===2,'malformed list rejected before reread or ERP commit');
