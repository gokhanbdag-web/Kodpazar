<?php
declare(strict_types=1);

/** Real MariaDB coverage for the H06 durable outbox and operator recovery lifecycle. */
use KodPazar\Core\Database;
use KodPazar\Core\HttpError;
use KodPazar\Domain\HubEventOutbox;
use KodPazar\Domain\HubServiceIdentity;
use KodPazar\Modules\HubEventEnvelope;

function h06EventsDatabaseFixture(Database $db,array $config): void
{
    $check=static function(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('H06 MariaDB: '.$name);fwrite(STDOUT,'PASS H06 MariaDB '.$name.PHP_EOL);};
    $deny=static function(callable $call,int $status,string $name)use($check):void{
        try{$call();}catch(HttpError $e){$check($e->status===$status,$name);return;}catch(LogicException $e){$check($status===500,$name);return;}catch(InvalidArgumentException $e){$check($status===400,$name);return;}
        $check(false,$name.' (unexpected success)');
    };
    $tenantRow=$db->one('SELECT id FROM tenants ORDER BY id LIMIT 1');
    if(!$tenantRow){$db->execute("INSERT INTO tenants(name) VALUES('H06 isolated event fixture')");$tenant=(int)$db->pdo->lastInsertId();}
    else $tenant=(int)$tenantRow['id'];
    $module='h06-fixture-'.bin2hex(random_bytes(4));
    $db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,1,1)',
        [$module,'H06 fixture','provider','1.0.0',json_encode(['fixture'=>true],JSON_THROW_ON_ERROR)]);
    $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenant,$module]);
    $db->execute('INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,?,?,?,1)',[$tenant,$module,'H06 fixture','{}']);
    $connection=(int)$db->pdo->lastInsertId();
    $appKey='h06-fixture-'.bin2hex(random_bytes(8));
    $db->execute("INSERT INTO hub_applications(app_key,name,contract_version,source_kind,status) VALUES(?,?,'1.0','sector_erp','active')",[$appKey,'H06 fixture']);
    $app=(int)$db->pdo->lastInsertId();
    $db->execute("INSERT INTO hub_sector_profiles(namespace,schema_version,active) VALUES(?,'1.0',1)",['h06.fixture.'.bin2hex(random_bytes(4))]);
    $sector=(int)$db->pdo->lastInsertId();
    $db->execute('INSERT INTO hub_application_sectors(app_id,sector_id,active) VALUES(?,?,1)',[$app,$sector]);
    $db->execute("INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id,status) VALUES(?,?,?,'active')",[$app,'fixture-'.$app,$tenant]);
    $binding=(int)$db->pdo->lastInsertId();
    $db->execute('INSERT INTO hub_binding_sectors(app_id,binding_id,sector_id,active) VALUES(?,?,?,1)',[$app,$binding,$sector]);
    $db->execute('INSERT INTO hub_connection_bindings(binding_id,tenant_id,connection_id,sector_id,active) VALUES(?,?,?,?,1)',[$binding,$tenant,$connection,$sector]);
    $audience='h06.fixture';
    $queue=new HubEventOutbox($db,$config,new HubServiceIdentity($db,$audience));
    $payload=['order_id'=>bin2hex(random_bytes(16)),'order_ref'=>hash('sha256','external-order-fixture-0'),'order_revision'=>1,'action'=>'reserve',
        'event_digest'=>hash('sha256','h05-order-request-fixture-0'),'projection_ref'=>bin2hex(random_bytes(16)),'projection_revision'=>1,
        'sku'=>'H06-FIXTURE-1','quantity'=>2,'terms_digest'=>hash('sha256','h05-terms-fixture-0')];
    $db->transaction(function()use($queue,$app,$tenant,$connection,$payload,&$eventId){
        $eventId=$queue->enqueue($app,$tenant,$connection,'order.stock.requested',$payload,'fixture-order-request-0');
    });
    $check(is_string($eventId)&&preg_match('/\A[a-f0-9]{32}\z/D',$eventId)===1,'transactional enqueue persists opaque event ID');

    $orderId=bin2hex(random_bytes(16));$orderRef=hash('sha256','external-order-fixture');
    $eventDigest=hash('sha256','h05-order-request-fixture');$termsDigest=hash('sha256','h05-terms-fixture');
    $request=['order_id'=>$orderId,'order_ref'=>$orderRef,'order_revision'=>1,'action'=>'reserve','event_digest'=>$eventDigest,
        'projection_ref'=>$payload['projection_ref'],'projection_revision'=>1,'sku'=>'H06-FIXTURE-1','quantity'=>1,'terms_digest'=>$termsDigest];
    $db->transaction(function()use($queue,$app,$tenant,$connection,$request,&$requestEvent){
        $requestEvent=$queue->enqueue($app,$tenant,$connection,'order.stock.requested',$request,'fixture-order-request-1');
    });
    $thirdRequest=['order_id'=>bin2hex(random_bytes(16)),'order_ref'=>hash('sha256','external-order-fixture-2'),'order_revision'=>1,'action'=>'reserve',
        'event_digest'=>hash('sha256','h05-order-request-fixture-2'),'projection_ref'=>$payload['projection_ref'],'projection_revision'=>1,
        'sku'=>'H06-FIXTURE-1','quantity'=>1,'terms_digest'=>hash('sha256','h05-terms-fixture-2')];
    $db->transaction(function()use($queue,$app,$tenant,$connection,$thirdRequest,&$thirdEvent){
        $thirdEvent=$queue->enqueue($app,$tenant,$connection,'order.stock.requested',$thirdRequest,'fixture-order-request-2');
    });
    $ordered=array_map(static fn($row)=>['sequence'=>(int)$row['sequence'],'event_type'=>$row['event_type']],$db->all('SELECT sequence,event_type FROM hub_event_outbox WHERE app_id=? AND tenant_id=? AND connection_id=? ORDER BY sequence',[$app,$tenant,$connection]));
    $check($ordered=== [['sequence'=>1,'event_type'=>'order.stock.requested'],['sequence'=>2,'event_type'=>'order.stock.requested'],['sequence'=>3,'event_type'=>'order.stock.requested']],
        'H06 source request events preserve strict per-connection sequence');
    $db->transaction(function()use($queue,$app,$tenant,$connection,$payload,$eventId,&$duplicate){
        $duplicate=$queue->enqueue($app,$tenant,$connection,'order.stock.requested',$payload,'fixture-order-request-0');
    });
    $check($duplicate===$eventId&&(int)$db->one('SELECT COUNT(*) n FROM hub_event_outbox WHERE event_id=?',[$eventId])['n']===1,'same dedupe key and payload returns one immutable event');
    $changed=$payload;$changed['quantity']=3;
    $deny(fn()=>$db->transaction(fn()=>$queue->enqueue($app,$tenant,$connection,'order.stock.requested',$changed,'fixture-order-request-0')),409,'dedupe key cannot be reused with changed payload');
    $deny(fn()=>$queue->enqueue($app,$tenant,$connection,'order.stock.requested',$payload,'outside-transaction'),500,'enqueue outside business transaction rejected');
    $queue->pauseStream($app,$tenant,$connection,true);
    $deny(fn()=>$db->transaction(fn()=>$queue->enqueue($app,$tenant,$connection,'order.stock.requested',$payload,'paused-stream')),409,'paused stream blocks new business events');
    $queue->resumeStream($app,$tenant,$connection,true);
    $db->execute("UPDATE hub_event_outbox SET status='leased',attempts=1,lease_until=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE event_id=?",[$eventId]);
    $recovered=$queue->recoverExpired(10);
    $state=$db->one('SELECT status,attempts,available_at FROM hub_event_outbox WHERE event_id=?',[$eventId]);
    $check($recovered===1&&$state['status']==='queued'&&(int)$state['attempts']===1&&$db->one('SELECT available_at>UTC_TIMESTAMP() delayed FROM hub_event_outbox WHERE event_id=?',[$eventId])['delayed']==1,'expired lease returns same event to bounded delayed retry queue with attempts retained');
    $db->execute("UPDATE hub_event_outbox SET status='review',attempts=10,lease_token=NULL,lease_until=NULL WHERE event_id=?",[$eventId]);
    $queue->pauseStream($app,$tenant,$connection,true);
    $deny(fn()=>$queue->resumeStream($app,$tenant,$connection,true),409,'review event prevents stream resume');
    $deny(fn()=>$queue->replay($eventId,false),400,'replay requires explicit operator confirmation');
    $db->execute("UPDATE hub_event_outbox SET status='review' WHERE event_id=?",[$requestEvent]);
    $deny(fn()=>$queue->replay($requestEvent,true),409,'later sequence cannot be replayed before its predecessor is acknowledged');
    $db->execute("UPDATE hub_event_outbox SET status='queued' WHERE event_id=?",[$requestEvent]);
    $saved=$db->one('SELECT signature FROM hub_event_outbox WHERE event_id=?',[$eventId])['signature'];
    $db->execute('UPDATE hub_event_outbox SET signature=? WHERE event_id=?',[random_bytes(SODIUM_CRYPTO_SIGN_BYTES),$eventId]);
    $deny(fn()=>$queue->replay($eventId,true),409,'tampered event signature blocks operator replay');
    $db->execute('UPDATE hub_event_outbox SET signature=? WHERE event_id=?',[$saved,$eventId]);
    $queue->replay($eventId,true);
    $state=$db->one('SELECT status,attempts,signature,payload_digest FROM hub_event_outbox WHERE event_id=?',[$eventId]);
    $check($state['status']==='queued'&&(int)$state['attempts']===0&&strlen($state['signature'])===SODIUM_CRYPTO_SIGN_BYTES&&hash_equals($state['payload_digest'],hash('sha256',json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))),'approved replay preserves event identity, digest and signature');
    $queue->resumeStream($app,$tenant,$connection,true);
    $check((int)$db->one("SELECT paused FROM hub_event_streams WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default'",[$app,$tenant,$connection])['paused']===0,'stream resumes only after review reconciliation');

    $servicePair=sodium_crypto_sign_keypair();$servicePublic=sodium_crypto_sign_publickey($servicePair);
    $serviceSecret=sodium_crypto_sign_secretkey($servicePair);$serviceKeyId=bin2hex(random_bytes(16));
    $db->execute('INSERT INTO hub_service_keys(app_id,key_id,public_key,expires_at) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3600 SECOND))',[$app,$serviceKeyId,$servicePublic]);
    $signedCall=static function(string $action,array $args)use($db,$queue,$appKey,$audience,$serviceKeyId,$serviceSecret):array{
        $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
        $operation=$action==='events-pull'?'events.pull':'events.ack';
        $payload=json_encode(['h06.events.v1',$action,$args],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $claim=['issuer'=>$appKey,'audience'=>$audience,'key_id'=>$serviceKeyId,'nonce'=>bin2hex(random_bytes(32)),
            'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$operation,'payload_hash'=>hash('sha256',$payload)];
        $signature=sodium_crypto_sign_detached(HubServiceIdentity::message($claim),$serviceSecret);
        return $queue->signed($claim,$signature,$action,$args);
    };
    $pulled=$signedCall('events-pull',['limit'=>1]);
    $check(($pulled['event']['event_id']??null)===$eventId&&HubEventEnvelope::verify($pulled['event'],$pulled['signature'],$pulled['public_key']),
        'signed HTTP pull returns the exact immutable event and verifiable Ed25519 envelope');
    $ackArgs=['event_id'=>$eventId,'sequence'=>1,'payload_digest'=>$pulled['event']['payload_digest'],'lease_token'=>$pulled['lease_token']];
    $ack=$signedCall('events-ack',$ackArgs);
    $check($ack['acknowledged']===true&&$ack['duplicate']===false,'signed acknowledgment commits inbox receipt and stream checkpoint');
    $again=$signedCall('events-ack',$ackArgs);
    $check($again['acknowledged']===true&&$again['duplicate']===true,'signed acknowledgment replay is idempotent');
    $next=$signedCall('events-pull',['limit'=>1]);
    $check(($next['event']['event_id']??null)===$requestEvent&&(int)$next['event']['sequence']===2,
        'next event is withheld until prior acknowledgment and then delivered in sequence');
    $thirdDigest=$db->one('SELECT payload_digest FROM hub_event_outbox WHERE event_id=?',[$thirdEvent])['payload_digest'];
    $deny(fn()=>$signedCall('events-ack',['event_id'=>$thirdEvent,'sequence'=>3,'payload_digest'=>$thirdDigest,'lease_token'=>bin2hex(random_bytes(16))]),409,
        'out-of-order or unleased event acknowledgment is rejected');
}
