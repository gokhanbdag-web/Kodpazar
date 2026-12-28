<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Modules\HubEventEnvelope;

$check=static function(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);echo "PASS H06 $name\n";};
$deny=static function(callable $call,string $name)use($check):void{try{$call();}catch(Throwable $e){$check(true,$name);return;}$check(false,$name);};
$config=['key'=>base64_encode(random_bytes(32))];
$event=['version'=>1,'event_id'=>bin2hex(random_bytes(16)),'app_id'=>7,'tenant_id'=>11,'connection_id'=>13,
    'stream_name'=>'default','sequence'=>1,'event_type'=>'catalog.updated','occurred_at'=>'2026-12-28 10:00:00',
    'payload'=>['product_ref'=>'SKU-17','revision'=>4,'price_minor'=>'12990']];
$signed=HubEventEnvelope::create($config,$event);
$check(HubEventEnvelope::verify($signed['event'],$signed['signature'],$signed['public_key']),'Ed25519 event signature and payload digest verify');
$check(HubEventEnvelope::verifyPinned($signed['event'],$signed['signature'],$signed['public_key'],HubEventEnvelope::keyId($config)),'event signature verifies only against an independently pinned key fingerprint');
$forged=HubEventEnvelope::create($other=['key'=>base64_encode(random_bytes(32))],$event);
$check(!HubEventEnvelope::verifyPinned($forged['event'],$forged['signature'],$forged['public_key'],HubEventEnvelope::keyId($config)),'attacker-supplied inline signing key cannot replace the pinned installation key');
$check(hash_equals($signed['key_id'],hash('sha256',base64_decode($signed['public_key'],true))),'signing key fingerprint is pinned to public key');
$check(HubEventEnvelope::publicKey($config)===base64_decode($signed['public_key'],true),'signing key is deterministic for one installation key');
$changed=$signed['event'];$changed['payload']['price_minor']='1';
$check(!HubEventEnvelope::verify($changed,$signed['signature'],$signed['public_key']),'payload tampering is rejected');
$changed=$signed['event'];$changed['sequence']=2;
$check(!HubEventEnvelope::verify($changed,$signed['signature'],$signed['public_key']),'sequence tampering is rejected');
$other=['key'=>base64_encode(random_bytes(32))];
$check(!HubEventEnvelope::verify($signed['event'],$signed['signature'],base64_encode(HubEventEnvelope::publicKey($other))),'foreign installation key is rejected');
$deny(fn()=>HubEventEnvelope::create($config,array_replace($event,['event_type'=>'../admin'])),'unknown event type rejected');
$deny(fn()=>HubEventEnvelope::create($config,array_replace($event,['sequence'=>0])),'nonpositive sequence rejected');
$deny(fn()=>HubEventEnvelope::create($config,array_replace($event,['payload'=>['large'=>str_repeat('x',65537)]])),'oversized event payload rejected');
$deny(fn()=>HubEventEnvelope::create(['key'=>'invalid'],$event),'missing installation signing key rejected');
