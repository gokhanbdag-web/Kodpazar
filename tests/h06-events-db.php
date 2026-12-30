<?php
declare(strict_types=1);

/** Real MariaDB coverage for the H06 durable outbox and operator recovery lifecycle. */
use KodPazar\Core\Database;
use KodPazar\Core\DatabaseLease;
use KodPazar\Core\HttpError;
use KodPazar\Domain\HubEventOutbox;
use KodPazar\Domain\HubServiceIdentity;
use KodPazar\Modules\HubEventEnvelope;

function h06EventsDatabaseFixture(Database $db,array $config): void
{
    $check=static function(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('H06 MariaDB: '.$name);fwrite(STDOUT,'PASS H06 MariaDB '.$name.PHP_EOL);};
    $deny=static function(callable $call,int $status,string $name)use($check):void{
        try{$call();}catch(HttpError $e){$check($e->status===$status,$name);return;}catch(InvalidArgumentException $e){$check($status===400,$name);return;}catch(LogicException $e){$check($status===500,$name);return;}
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
    // A second tenant has one event while the first tenant has a burst of three.
    $db->execute("INSERT INTO tenants(name) VALUES('H06 fairness fixture')");
    $floodTenant=(int)$db->pdo->lastInsertId();
    $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$floodTenant,$module]);
    $db->execute('INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,?,?,?,1)',[$floodTenant,$module,'H06 fairness','{}']);
    $floodConnection=(int)$db->pdo->lastInsertId();
    $db->execute("INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id,status) VALUES(?,?,?,'active')",[$app,'fairness-'.$floodTenant,$floodTenant]);
    $floodBinding=(int)$db->pdo->lastInsertId();
    $db->execute('INSERT INTO hub_binding_sectors(app_id,binding_id,sector_id,active) VALUES(?,?,?,1)',[$app,$floodBinding,$sector]);
    $db->execute('INSERT INTO hub_connection_bindings(binding_id,tenant_id,connection_id,sector_id,active) VALUES(?,?,?,?,1)',[$floodBinding,$floodTenant,$floodConnection,$sector]);
    $floodPayload=['order_id'=>bin2hex(random_bytes(16)),'order_ref'=>hash('sha256','flood-order-ref'),'order_revision'=>1,'action'=>'reserve',
        'event_digest'=>hash('sha256','flood-event'),'projection_ref'=>bin2hex(random_bytes(16)),'projection_revision'=>1,
        'sku'=>'H06-FLOOD-1','quantity'=>1,'terms_digest'=>hash('sha256','flood-terms')];
    $db->transaction(function()use($queue,$app,$floodTenant,$floodConnection,$floodPayload,&$floodEvent){
        $floodEvent=$queue->enqueue($app,$floodTenant,$floodConnection,'order.stock.requested',$floodPayload,'flood-event-1');
    });
    // The first tenant also owns a second eligible connection/stream. Tenant-level
    // fairness must give the one-stream tenant a turn before either stream drains.
    $db->execute('INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,?,?,?,1)',[$tenant,$module,'H06 second stream','{}']);
    $secondConnection=(int)$db->pdo->lastInsertId();
    $db->execute('INSERT INTO hub_connection_bindings(binding_id,tenant_id,connection_id,sector_id,active) VALUES(?,?,?,?,1)',[$binding,$tenant,$secondConnection,$sector]);
    $secondPayload=['order_id'=>bin2hex(random_bytes(16)),'order_ref'=>hash('sha256','second-stream-order'),'order_revision'=>1,'action'=>'reserve',
        'event_digest'=>hash('sha256','second-stream-event'),'projection_ref'=>bin2hex(random_bytes(16)),'projection_revision'=>1,
        'sku'=>'H06-SECOND-1','quantity'=>1,'terms_digest'=>hash('sha256','second-stream-terms')];
    $db->transaction(function()use($queue,$app,$tenant,$secondConnection,$secondPayload,&$secondEvent){
        $secondEvent=$queue->enqueue($app,$tenant,$secondConnection,'order.stock.requested',$secondPayload,'second-stream-event-1');
    });
    // Keep the fairness fixture out of the isolated expired-lease retry assertion.
    $db->execute("UPDATE hub_event_outbox SET available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND) WHERE event_id=?",[$floodEvent]);
    // Keep the second stream out too: tenant fairness correctly gives it a turn
    // after the first stream's initial lease, so isolate the same-event retry.
    $db->execute("UPDATE hub_event_outbox SET available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND) WHERE event_id=?",[$secondEvent]);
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
    $workerDb=new Database($config);$workerA=new DatabaseLease($db);$workerB=new DatabaseLease($workerDb);
    $blocked=$workerA->run('worker',fn()=>$workerB->run('worker',fn()=>'unexpected concurrent worker','busy'),'busy');
    $runWorker=static function():array{
        $pipes=[];$proc=proc_open([PHP_BINARY,KP_ROOT.'/bin/hub-worker.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('H06 worker process could not start.');
        $stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);
        return [proc_close($proc),$stdout,$stderr];
    };
    [$workerExit,$workerOutput,$workerError]=$runWorker();
    $reacquired=$workerB->run('worker',fn()=>'reacquired','busy');
    [$restartExit,$restartOutput,$restartError]=$runWorker();
    $state=$db->one('SELECT status,attempts,available_at FROM hub_event_outbox WHERE event_id=?',[$eventId]);
    $check($blocked==='busy'&&$workerExit===0&&str_contains($workerOutput,'expired leases recovered 1')&&$workerError===''&&$reacquired==='reacquired'&&
        $restartExit===0&&str_contains($restartOutput,'expired leases recovered 0')&&$restartError===''&&$state['status']==='queued'&&(int)$state['attempts']===1&&
        $db->one('SELECT available_at>UTC_TIMESTAMP() is_delayed FROM hub_event_outbox WHERE event_id=?',[$eventId])['is_delayed']==1,
        'separate CLI worker processes hold/release the maintenance and worker leases, recover once and restart idempotently');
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
    $check(($pulled['event']['event_id']??null)===$eventId&&HubEventEnvelope::verifyPinned($pulled['event'],$pulled['signature'],$pulled['public_key'],HubEventEnvelope::keyId($config)),
        'signed HTTP pull returns the exact immutable event and verifies against the independently pinned Ed25519 key');
    $ackArgs=['event_id'=>$eventId,'sequence'=>1,'payload_digest'=>$pulled['event']['payload_digest'],'lease_token'=>$pulled['lease_token']];
    // Expiry is decided by MariaDB time, and an expired receipt cannot be committed.
    $db->execute("UPDATE hub_event_outbox SET lease_until=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE event_id=?",[$eventId]);
    $deny(fn()=>$signedCall('events-ack',$ackArgs),409,'expired delivery lease cannot create an inbox receipt');
    $check((int)$db->one('SELECT COUNT(*) n FROM hub_event_inbox WHERE app_id=? AND event_id=?',[$app,$eventId])['n']===0,
        'expired delivery lease leaves inbox and checkpoint untouched');
    $check($queue->recoverExpired(100)===1,'expired acknowledgment lease enters capped retry recovery');
    $db->execute("UPDATE hub_event_outbox SET available_at=UTC_TIMESTAMP() WHERE event_id=?",[$eventId]);
    $retried=$signedCall('events-pull',['limit'=>1]);
    $check(($retried['event']['event_id']??null)===$eventId&&$retried['lease_token']!==$pulled['lease_token'],
        'expired event is redelivered with the same identity and a fresh lease token');
    $ackArgs=['event_id'=>$eventId,'sequence'=>1,'payload_digest'=>$retried['event']['payload_digest'],'lease_token'=>$retried['lease_token']];
    $ack=$signedCall('events-ack',$ackArgs);
    $check($ack['acknowledged']===true&&$ack['duplicate']===false,'signed acknowledgment commits inbox receipt and stream checkpoint');
    $again=$signedCall('events-ack',$ackArgs);
    $check($again['acknowledged']===true&&$again['duplicate']===true,'signed acknowledgment replay is idempotent');
    $db->execute("UPDATE hub_event_outbox SET available_at=UTC_TIMESTAMP() WHERE event_id=?",[$secondEvent]);
    $db->execute("UPDATE hub_event_outbox SET available_at=UTC_TIMESTAMP() WHERE event_id=?",[$floodEvent]);
    $floodPull=$signedCall('events-pull',['limit'=>1]);
    $check(($floodPull['event']['event_id']??null)===$floodEvent&&$floodPull['event']['tenant_id']===$floodTenant,
        'per-stream round robin serves another tenant before draining the first tenant burst');
    $floodAck=['event_id'=>$floodEvent,'sequence'=>1,'payload_digest'=>$floodPull['event']['payload_digest'],'lease_token'=>$floodPull['lease_token']];
    $check($signedCall('events-ack',$floodAck)['acknowledged']===true,'fairly scheduled second-tenant event can be acknowledged independently');
    // Hold the second connection's event while proving the original stream resumes
    // at sequence two; it was eligible during the preceding tenant-fairness turn.
    $db->execute("UPDATE hub_event_outbox SET available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND) WHERE event_id=?",[$secondEvent]);
    $next=$signedCall('events-pull',['limit'=>1]);
    $check(($next['event']['event_id']??null)===$requestEvent&&(int)$next['event']['sequence']===2,
        'first tenant resumes at its exact next sequence after fair turn');
    $nextAck=['event_id'=>$requestEvent,'sequence'=>2,'payload_digest'=>$next['event']['payload_digest'],'lease_token'=>$next['lease_token']];
    $check($signedCall('events-ack',$nextAck)['acknowledged']===true,'second event advances only its own stream checkpoint');
    $thirdDigest=$db->one('SELECT payload_digest FROM hub_event_outbox WHERE event_id=?',[$thirdEvent])['payload_digest'];
    $deny(fn()=>$signedCall('events-ack',['event_id'=>$thirdEvent,'sequence'=>3,'payload_digest'=>$thirdDigest,'lease_token'=>bin2hex(random_bytes(16))]),409,
        'out-of-order or unleased event acknowledgment is rejected');
    $db->execute("UPDATE hub_event_outbox SET available_at=UTC_TIMESTAMP() WHERE event_id=?",[$secondEvent]);
    $secondPull=$signedCall('events-pull',['limit'=>1]);
    $check(($secondPull['event']['event_id']??null)===$secondEvent&&$secondPull['event']['tenant_id']===$tenant&&
        $secondPull['event']['connection_id']===$secondConnection,
        'tenant with multiple connections resumes its second stream after other tenant receives its fair turn');

    // H08 final acceptance: two synthetic applications own independent tenants,
    // service keys, connections and event streams. Cross-app pull/ack/write must fail closed.
    $db->execute("INSERT INTO tenants(name) VALUES('H08 second synthetic app fixture')");
    $tenantB=(int)$db->pdo->lastInsertId();
    $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenantB,$module]);
    $db->execute('INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,?,?,?,1)',[$tenantB,$module,'H08 app B connection','{}']);
    $connectionB=(int)$db->pdo->lastInsertId();
    $appBKey='h08-app-b-'.bin2hex(random_bytes(8));
    $db->execute("INSERT INTO hub_applications(app_key,name,contract_version,source_kind,status) VALUES(?,?,'1.0','sector_erp','active')",[$appBKey,'H08 synthetic app B']);
    $appB=(int)$db->pdo->lastInsertId();
    $db->execute("INSERT INTO hub_sector_profiles(namespace,schema_version,active) VALUES(?,'1.0',1)",['h08.fixture.'.bin2hex(random_bytes(4))]);
    $sectorB=(int)$db->pdo->lastInsertId();
    $db->execute('INSERT INTO hub_application_sectors(app_id,sector_id,active) VALUES(?,?,1)',[$appB,$sectorB]);
    $db->execute("INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id,status) VALUES(?,?,?,'active')",[$appB,'h08-app-b-tenant',$tenantB]);
    $bindingB=(int)$db->pdo->lastInsertId();
    $db->execute('INSERT INTO hub_binding_sectors(app_id,binding_id,sector_id,active) VALUES(?,?,?,1)',[$appB,$bindingB,$sectorB]);
    $db->execute('INSERT INTO hub_connection_bindings(binding_id,tenant_id,connection_id,sector_id,active) VALUES(?,?,?,?,1)',[$bindingB,$tenantB,$connectionB,$sectorB]);
    $servicePairB=sodium_crypto_sign_keypair();
    $serviceSecretB=sodium_crypto_sign_secretkey($servicePairB);
    $serviceKeyIdB=bin2hex(random_bytes(16));
    $db->execute('INSERT INTO hub_service_keys(app_id,key_id,public_key,expires_at) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 3600 SECOND))',
        [$appB,$serviceKeyIdB,sodium_crypto_sign_publickey($servicePairB)]);
    $payloadB=['order_id'=>bin2hex(random_bytes(16)),'order_ref'=>hash('sha256','h08-app-b-order'),'order_revision'=>1,'action'=>'reserve',
        'event_digest'=>hash('sha256','h08-app-b-event'),'projection_ref'=>bin2hex(random_bytes(16)),'projection_revision'=>1,
        'sku'=>'H08-APP-B-1','quantity'=>1,'terms_digest'=>hash('sha256','h08-app-b-terms')];
    $db->transaction(function()use($queue,$appB,$tenantB,$connectionB,$payloadB,&$eventB){
        $eventB=$queue->enqueue($appB,$tenantB,$connectionB,'order.stock.requested',$payloadB,'h08-app-b-order-request');
    });
    $eventBRow=$db->one('SELECT sequence,payload_digest FROM hub_event_outbox WHERE app_id=? AND event_id=?',[$appB,$eventB]);
    $check((int)$eventBRow['sequence']===1,'H08 app B event is persisted in its own sequence');
    $deny(fn()=>$db->transaction(fn()=>$queue->enqueue($app,$tenantB,$connectionB,'order.stock.requested',$payloadB,'h08-cross-app-write')),
        403,'H08 app A cannot enqueue against app B tenant or connection');
    $db->execute('UPDATE hub_event_streams SET paused=1 WHERE app_id=?',[$app]);
    $isolatedPull=$signedCall('events-pull',['limit'=>1]);
    $check(($isolatedPull['event']??null)===null,'H08 app A pull cannot observe app B event while its own streams are paused');
    $crossAck=['event_id'=>$eventB,'sequence'=>(int)$eventBRow['sequence'],'payload_digest'=>$eventBRow['payload_digest'],'lease_token'=>bin2hex(random_bytes(16))];
    $deny(fn()=>$signedCall('events-ack',$crossAck),404,'H08 app A cannot acknowledge app B event');
    $signedCallB=static function(string $action,array $args)use($db,$queue,$appBKey,$audience,$serviceKeyIdB,$serviceSecretB):array{
        $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
        $operation=$action==='events-pull'?'events.pull':'events.ack';
        $payload=json_encode(['h06.events.v1',$action,$args],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $claim=['issuer'=>$appBKey,'audience'=>$audience,'key_id'=>$serviceKeyIdB,'nonce'=>bin2hex(random_bytes(32)),
            'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$operation,'payload_hash'=>hash('sha256',$payload)];
        $signature=sodium_crypto_sign_detached(HubServiceIdentity::message($claim),$serviceSecretB);
        return $queue->signed($claim,$signature,$action,$args);
    };
    $pullB=$signedCallB('events-pull',['limit'=>1]);
    $check(($pullB['event']['event_id']??null)===$eventB&&($pullB['event']['app_id']??null)===$appB&&
        ($pullB['event']['tenant_id']??null)===$tenantB&&($pullB['event']['connection_id']??null)===$connectionB,
        'H08 app B can pull only its own signed tenant and connection event');
    $ackB=['event_id'=>$eventB,'sequence'=>1,'payload_digest'=>$pullB['event']['payload_digest'],'lease_token'=>$pullB['lease_token']];
    $check($signedCallB('events-ack',$ackB)['acknowledged']===true,'H08 app B commits its own signed inbox receipt');
    $deny(fn()=>$signedCallB('events-ack',['event_id'=>$eventId,'sequence'=>1,'payload_digest'=>$pulled['event']['payload_digest'],'lease_token'=>bin2hex(random_bytes(16))]),
        404,'H08 app B cannot acknowledge app A event');
    $db->execute('UPDATE hub_event_streams SET paused=0 WHERE app_id=?',[$app]);

    // H06 uses real module/connection rows to exercise the outbox, but those
    // temporary providers must not leak into later browser navigation fixtures.
    $db->execute('UPDATE tenant_modules SET active=0 WHERE module_id=? AND tenant_id IN (?,?,?)',[$module,$tenant,$floodTenant,$tenantB]);
    $db->execute('UPDATE connections SET active=0 WHERE module_id=?',[$module]);
    $db->execute('UPDATE modules SET active=0 WHERE id=?',[$module]);
}
