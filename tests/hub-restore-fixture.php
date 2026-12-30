<?php
declare(strict_types=1);
use KodPazar\Core\Database;

/** Disposable CI fixture: real encrypted row in a populated installation backup. */
function seedHubBackupFixture(Database $db,int $owner,string $stamp,string $token): array
{
    return $db->transaction(function()use($db,$owner,$stamp,$token){
        $tenant=(int)$db->one('SELECT tenant_id FROM account_identities WHERE id=?',[$owner])['tenant_id'];
        $db->execute("INSERT INTO hub_applications(app_key,name,contract_version,status) VALUES('h02-backup','H02 backup fixture','1','active')");$app=$db->id();
        $db->execute("INSERT INTO hub_sector_profiles(namespace,schema_version,active) VALUES('h02-backup','1',1)");$sector=$db->id();
        $db->execute('INSERT INTO hub_application_sectors(app_id,sector_id,active) VALUES(?,?,1)',[$app,$sector]);
        $db->execute("INSERT INTO hub_tenant_bindings(app_id,external_tenant_id,tenant_id,status) VALUES(?,'h02-backup',?,'active')",[$app,$tenant]);$binding=$db->id();
        $db->execute('INSERT INTO hub_binding_sectors(app_id,binding_id,sector_id,active) VALUES(?,?,?,1)',[$app,$binding,$sector]);
        $db->execute("INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES('h02-backup-fixture','H02 backup fixture','marketplace','1.0.0','{}',1,1)");
        $db->execute("INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,'h02-backup-fixture',1)",[$tenant]);
        $db->execute("INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,'h02-backup-fixture','H02 backup','',1)",[$tenant]);$connection=$db->id();
        $db->execute('INSERT INTO hub_connection_bindings(binding_id,tenant_id,connection_id,sector_id,active) VALUES(?,?,?,?,1)',[$binding,$tenant,$connection,$sector]);
        $kid=bin2hex(random_bytes(16));$pk=sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
        $db->execute('INSERT INTO hub_service_keys(app_id,key_id,public_key,expires_at) VALUES(?,?,?,UTC_TIMESTAMP()+INTERVAL 1 DAY)',[$app,$kid,$pk]);
        $grant=bin2hex(random_bytes(16));
        $db->execute("INSERT INTO hub_delegations(id,app_id,binding_id,tenant_id,sector_id,connection_id,owner_id,owner_session_hash,owner_stamp,subject_hash,scope_name,app_revision,binding_revision,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,'connection.read',1,1,UTC_TIMESTAMP()+INTERVAL 5 MINUTE)",[$grant,$app,$binding,$tenant,$sector,$connection,$owner,hash('sha256',$token),$stamp,hash('sha256','h02-backup-owner')]);
        $secret='h02-backup-secret-'.bin2hex(random_bytes(32));$vaultKey=random_bytes(32);
        $aad="kodpazar/h02/vault/v1\n".json_encode([$binding,$tenant,$sector,$connection,'api_key','backup-v1',1],JSON_THROW_ON_ERROR);
        $nonce=random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $blob=$nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(json_encode(['api_key'=>$secret],JSON_THROW_ON_ERROR),$aad,$nonce,$vaultKey);
        $db->execute("INSERT INTO hub_vault_credentials(connection_id,binding_id,tenant_id,sector_id,credential_kind,key_version,ciphertext) VALUES(?,?,?,?,'api_key','backup-v1',?)",[$connection,$binding,$tenant,$sector,$blob]);
        // Preserve populated H04 routing intent but require explicit reapproval after restore.
        $digest=hash('sha256','h04-backup');
        $db->execute("INSERT INTO global_catalog_releases(source,source_version,locale,content_sha256,status) VALUES('h04-backup','1','tr',?,'approved')",[$digest]);$release=$db->id();
        $db->execute("INSERT INTO global_catalog_categories(source,source_key,name,active,selectable,release_id) VALUES('h04-backup','fixture','H04 backup category',1,1,?)",[$release]);$category=$db->id();
        $profileJson=json_encode([$category],JSON_THROW_ON_ERROR);
        $db->execute("INSERT INTO hub_catalog_selection_profiles(owner_scope,profile_key,revision,name,category_ids_json) VALUES(?,'h05-backup-profile',1,'H05 backup profile',?)",[$tenant,$profileJson]);
        $db->execute("INSERT INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at) VALUES(?,'h05-backup-profile',1,1,'created',?,UTC_TIMESTAMP())",[$tenant,hash('sha256',$profileJson)]);
        $db->execute("INSERT INTO global_catalog_provider_categories(provider,category_id,external_id,schema_hash,schema_json,status,provenance,verified_at) VALUES('h02-backup-fixture',?,'h04-backup',?,'{}','verified','CI fixture',UTC_TIMESTAMP())",[$category,$digest]);$mapping=$db->id();
        $db->execute('INSERT INTO hub_category_targets(binding_id,tenant_id,connection_id,sector_id,category_id,mapping_id,schema_hash,approval_digest,policy_digest,app_revision,binding_revision,approved_at) VALUES(?,?,?,?,?,?,?,?,?,1,1,UTC_TIMESTAMP())',[$binding,$tenant,$connection,$sector,$category,$mapping,$digest,$digest,$digest]);
        // H05: preserved pending remote hold is a safety obligation, not available stock after restore.
        $db->execute("UPDATE hub_connection_bindings SET authority_pool_ref='backup-pool' WHERE connection_id=?",[$connection]);
        $db->execute("INSERT INTO hub_source_pool_reviews(tenant_id,pool_ref,binding_id,connection_id,sector_id) VALUES(?,'backup-pool',?,?,?)",[$tenant,$binding,$connection,$sector]);
        $db->execute("INSERT INTO hub_stock_authorities(tenant_id,pool_ref,binding_id,connection_id,sector_id) VALUES(?,'backup-pool',?,?,?)",[$tenant,$binding,$connection,$sector]);
        $db->execute("INSERT INTO hub_stock_recovery_reviews(review_ref,tenant_id,pool_ref,context_digest,reviewed_at) VALUES(? ,?,'backup-pool',?,UTC_TIMESTAMP())",[str_repeat('a',32),$tenant,$digest]);
        $db->execute("INSERT INTO hub_stock_snapshots(tenant_id,pool_ref,sku,source_version,offered_quantity,category_id,product_type,country,payload_digest,policy_digest,app_revision,binding_revision,received_at) VALUES(?,'backup-pool','backup-sku',1,5,?,'shipping','tr',?,?,1,1,UTC_TIMESTAMP())",[$tenant,$category,$digest,$digest]);
        $db->execute("INSERT INTO hub_stock_recovery_floors(tenant_id,pool_ref,sku,minimum_version) VALUES(?,'backup-pool','backup-sku',1)",[$tenant]);
        $db->execute("INSERT INTO hub_applications(app_key,name,contract_version,source_kind,status) VALUES('h05-backup-target','H05 backup target','1','web_panel','active')");$targetApp=$db->id();
        $db->execute("INSERT INTO hub_projection_targets(target_app_id,module_id) VALUES(?,'h02-backup-fixture')",[$targetApp]);
        $db->execute('INSERT INTO hub_application_sectors(app_id,sector_id,active) VALUES(?,?,1)',[$targetApp,$sector]);
        $db->execute('INSERT INTO hub_catalog_receipts(target_app_id,snapshot_token,key_id,target_app_revision,selected_count,node_count,attribute_count,value_count,acknowledged_at) VALUES(?,?,?,1,1,1,0,0,UTC_TIMESTAMP())',[$targetApp,$digest,$kid]);
        $db->execute('INSERT INTO hub_projection_categories(target_app_id,category_id) VALUES(?,?)',[$targetApp,$category]);
        $db->execute('INSERT INTO hub_projection_tariffs(target_app_id,category_id,revision,valid_from,commission_bps,vat_bps,inherit_children) VALUES(?,?,1,UTC_TIMESTAMP(),400,2000,0)',[$targetApp,$category]);
        $db->execute("INSERT INTO hub_target_recovery_state(target_app_id,barrier_revision,state,recovered_revision,recovered_at) VALUES(?,1,'recovered',2,UTC_TIMESTAMP())",[$targetApp]);
        $db->execute("INSERT INTO hub_target_tariff_floors(target_app_id,category_id,minimum_revision) VALUES(?,?,1)",[$targetApp,$category]);
        $db->execute("INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,'h02-backup-fixture','H05 backup target','',1)",[$tenant]);$targetConnection=$db->id();
        $db->execute('INSERT INTO hub_connection_bindings(binding_id,tenant_id,connection_id,sector_id,active) VALUES(?,?,?,?,1)',[$binding,$tenant,$targetConnection,$sector]);
        $projection=bin2hex(random_bytes(16));$payload=json_encode(['ref'=>$projection,'quantity'=>3,'tariff'=>400],JSON_THROW_ON_ERROR);$payloadHash=hash('sha256',$payload);
        $db->execute("INSERT INTO hub_stock_projections(ref,tenant_id,pool_ref,sku,binding_id,sector_id,target_connection_id,target_app_id,revision,quantity,state) VALUES(?,?,'backup-pool','backup-sku',?,?,?,?,1,3,'held')",[$projection,$tenant,$binding,$sector,$targetConnection,$targetApp]);
        $db->execute('INSERT INTO hub_projection_versions(projection_ref,revision,source_version,source_grant,app_revision,binding_revision,target_app_revision,source_policy_digest,target_policy_digest,request_digest,payload_digest,payload_json,created_at) VALUES(?,1,1,?,1,1,1,?,?,?,?,?,UTC_TIMESTAMP())',[$projection,$grant,$digest,$digest,$digest,$payloadHash,$payload]);
        // H06 activeBinding's projection-target fallback must enforce the same
        // connection, sector and profile activity gates as projection delivery.
        $targetEventQueue=new \KodPazar\Domain\HubEventOutbox($db,\KodPazar\Core\Config::read()??[],
            new \KodPazar\Domain\HubServiceIdentity($db,'h06.restore'));
        $targetRequest=['order_id'=>bin2hex(random_bytes(16)),'order_ref'=>$digest,'order_revision'=>1,'action'=>'reserve',
            'event_digest'=>$digest,'projection_ref'=>$projection,'projection_revision'=>1,'sku'=>'backup-sku',
            'quantity'=>1,'terms_digest'=>$digest];
        $targetEventQueue->enqueue($targetApp,$tenant,$targetConnection,'order.stock.requested',$targetRequest,'restore-fixture-target-request');
        $db->execute('UPDATE connections SET active=0 WHERE id=?',[$targetConnection]);
        try{$targetEventQueue->enqueue($targetApp,$tenant,$targetConnection,'order.stock.requested',$targetRequest,'restore-fixture-inactive-connection');
            throw new RuntimeException('H06 target fallback accepted an inactive connection.');
        }catch(\KodPazar\Core\HttpError $e){if($e->status!==403)throw $e;}
        $db->execute('UPDATE connections SET active=1 WHERE id=?',[$targetConnection]);
        $db->execute('UPDATE hub_application_sectors SET active=0 WHERE app_id=? AND sector_id=?',[$targetApp,$sector]);
        try{$targetEventQueue->enqueue($targetApp,$tenant,$targetConnection,'order.stock.requested',$targetRequest,'restore-fixture-inactive-sector');
            throw new RuntimeException('H06 target fallback accepted an inactive application sector.');
        }catch(\KodPazar\Core\HttpError $e){if($e->status!==403)throw $e;}
        $db->execute('UPDATE hub_application_sectors SET active=1 WHERE app_id=? AND sector_id=?',[$targetApp,$sector]);
        $db->execute('UPDATE hub_sector_profiles SET active=0 WHERE id=?',[$sector]);
        try{$targetEventQueue->enqueue($targetApp,$tenant,$targetConnection,'order.stock.requested',$targetRequest,'restore-fixture-inactive-profile');
            throw new RuntimeException('H06 target fallback accepted an inactive sector profile.');
        }catch(\KodPazar\Core\HttpError $e){if($e->status!==403)throw $e;}
        $db->execute('UPDATE hub_sector_profiles SET active=1 WHERE id=?',[$sector]);
        $db->execute("INSERT INTO hub_projection_variant_keys(tenant_id,pool_ref,target_connection_id,product_ref,variant_digest,projection_ref) VALUES(?,'backup-pool',?,'backup-product',?,?)",[$tenant,$targetConnection,$digest,$projection]);
        $orderId=bin2hex(random_bytes(16));
        $db->execute("INSERT INTO hub_order_reservations(id,target_app_id,target_order_ref,projection_ref,projection_revision,source_connection_id,quantity,order_revision,state,pending_action) VALUES(?,?,?,?,1,?,1,1,'requested','reserve')",[$orderId,$targetApp,$digest,$projection,$connection]);
        $db->execute("INSERT INTO hub_order_events(order_id,revision,action,request_digest,prior_state,source_connection_id,created_at) VALUES(?,1,'reserve',?,'requested',?,UTC_TIMESTAMP())",[$orderId,$digest,$connection]);

        // H06: a leased immutable event must survive encrypted backup but never resume delivery after restore.
        $eventPayload=['order_id'=>$orderId,'order_ref'=>$digest,'order_revision'=>1,'action'=>'reserve',
            'event_digest'=>$digest,'projection_ref'=>$projection,'projection_revision'=>1,'sku'=>'backup-sku',
            'quantity'=>1,'terms_digest'=>$digest];
        $eventQueue=new \KodPazar\Domain\HubEventOutbox($db,\KodPazar\Core\Config::read()??[],
            new \KodPazar\Domain\HubServiceIdentity($db,'h06.restore'));
        $eventId=$eventQueue->enqueue($app,$tenant,$connection,'order.stock.requested',$eventPayload,'restore-fixture-order-request');
        $leaseToken=bin2hex(random_bytes(16));
        $db->execute("UPDATE hub_event_outbox SET status='leased',attempts=3,lease_token=?,lease_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 SECOND) WHERE event_id=?",[$leaseToken,$eventId]);
        $eventRow=$db->one('SELECT signature,payload_digest FROM hub_event_outbox WHERE event_id=?',[$eventId]);
        return compact('app','sector','binding','tenant','connection','kid','grant','secret','vaultKey','blob','release','category','mapping','digest','targetApp','targetConnection','projection','payloadHash','orderId','eventId')+[
            'eventSignature'=>$eventRow['signature'],'eventDigest'=>$eventRow['payload_digest'],'leaseToken'=>$leaseToken
        ];
    });
}

function clearHubBackupFixture(Database $db,array $f): void
{
    $db->transaction(function()use($db,$f){
        $db->execute("DELETE FROM hub_catalog_selection_profile_events WHERE owner_scope=? AND profile_key='h05-backup-profile'",[$f['tenant']]);
        $db->execute("DELETE FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key='h05-backup-profile'",[$f['tenant']]);
        foreach([
            ['DELETE FROM hub_event_inbox WHERE app_id=?',$f['app']],
            ['DELETE FROM hub_event_outbox WHERE app_id=?',$f['app']],
            ['DELETE FROM hub_event_streams WHERE app_id=?',$f['app']],
            ['DELETE FROM hub_event_tenant_fairness WHERE app_id=?',$f['app']],
            ['DELETE FROM hub_event_outbox WHERE app_id=?',$f['targetApp']],
            ['DELETE FROM hub_event_inbox WHERE app_id=?',$f['targetApp']],
            ['DELETE FROM hub_event_streams WHERE app_id=?',$f['targetApp']],
            ['DELETE FROM hub_event_tenant_fairness WHERE app_id=?',$f['targetApp']],
            ['DELETE FROM hub_order_events WHERE order_id=?',$f['orderId']],
            ['DELETE FROM hub_order_reservations WHERE id=?',$f['orderId']],
            ['DELETE FROM hub_projection_variant_keys WHERE projection_ref=?',$f['projection']],
            ['DELETE FROM hub_projection_versions WHERE projection_ref=?',$f['projection']],
            ['DELETE FROM hub_stock_projections WHERE ref=?',$f['projection']],
            ['DELETE FROM hub_target_tariff_floors WHERE target_app_id=?',$f['targetApp']],
            ['DELETE FROM hub_target_recovery_state WHERE target_app_id=?',$f['targetApp']],
            ['DELETE FROM hub_projection_tariffs WHERE target_app_id=?',$f['targetApp']],
            ['DELETE FROM hub_projection_categories WHERE target_app_id=?',$f['targetApp']],
            ['DELETE FROM hub_catalog_receipts WHERE target_app_id=?',$f['targetApp']],
            ['DELETE FROM hub_projection_targets WHERE target_app_id=?',$f['targetApp']],
            ['DELETE FROM hub_application_sectors WHERE app_id=?',$f['targetApp']],
            ['DELETE FROM hub_applications WHERE id=?',$f['targetApp']],
            ['DELETE FROM hub_stock_recovery_floors WHERE tenant_id=?',$f['tenant']],
            ['DELETE FROM hub_stock_recovery_reviews WHERE tenant_id=?',$f['tenant']],
            ['DELETE FROM hub_stock_cutoffs WHERE tenant_id=? AND pool_ref=\'backup-pool\'',$f['tenant']],
            ['DELETE FROM hub_stock_snapshots WHERE tenant_id=? AND pool_ref=\'backup-pool\'',$f['tenant']],
            ['DELETE FROM hub_stock_authorities WHERE connection_id=?',$f['connection']],
            ['DELETE FROM hub_source_pool_reviews WHERE connection_id=?',$f['connection']],
            ['DELETE FROM hub_connection_bindings WHERE connection_id=?',$f['targetConnection']],
            ['DELETE FROM connections WHERE id=?',$f['targetConnection']],
            ['DELETE FROM hub_category_targets WHERE connection_id=?',$f['connection']],
            ['DELETE FROM global_catalog_provider_categories WHERE id=?',$f['mapping']],
            ['DELETE FROM global_catalog_categories WHERE id=?',$f['category']],
            ['DELETE FROM global_catalog_releases WHERE id=?',$f['release']],
            ['DELETE FROM hub_vault_credentials WHERE connection_id=?',$f['connection']],
            ['DELETE FROM hub_delegations WHERE id=?',$f['grant']],
            ['DELETE FROM hub_service_keys WHERE app_id=?',$f['app']],
            ['DELETE FROM hub_connection_bindings WHERE binding_id=?',$f['binding']],
            ['DELETE FROM hub_binding_sectors WHERE binding_id=?',$f['binding']],
            ['DELETE FROM hub_tenant_bindings WHERE id=?',$f['binding']],
            ['DELETE FROM hub_application_sectors WHERE app_id=?',$f['app']],
            ['DELETE FROM hub_sector_profiles WHERE id=?',$f['sector']],
            ['DELETE FROM hub_applications WHERE id=?',$f['app']],
            ['DELETE FROM connections WHERE id=?',$f['connection']]
        ] as [$query,$id])$db->execute($query,[$id]);
        $db->execute("DELETE FROM tenant_modules WHERE tenant_id=? AND module_id='h02-backup-fixture'",[$f['tenant']]);
        $db->execute("DELETE FROM modules WHERE id='h02-backup-fixture'");
    });
}

function checkHubBackupArchive(string $archive,string $key,string $root,array $f): void
{
    $path=$root.'/hub-inspect.zip';
    \KodPazar\Core\BackupCipher::open($archive,$path,$key);
    $zip=new ZipArchive();
    try{
        check12($zip->open($path,ZipArchive::RDONLY)===true,'H02 backup ZIP unavailable');
        $rows=$zip->getFromName('rows/hub_vault_credentials.jsonl');
        check12(is_string($rows),'H02 vault backup rows missing');
        $row=json_decode(trim($rows),true,16,JSON_THROW_ON_ERROR);
        check12(base64_decode($row['ciphertext'],true)===$f['blob'],'H02 backup did not preserve encrypted bytes');
        // Check both raw and base64-encoded forms; DB row encoding must not hide a plaintext leak.
        foreach(['installation.json','rows/hub_vault_credentials.jsonl','rows/connections.jsonl','rows/audit_log.jsonl'] as $entry){
            $bytes=$zip->getFromName($entry);
            check12(is_string($bytes)&&!str_contains($bytes,$f['secret'])&&!str_contains($bytes,base64_encode($f['secret']))&&!str_contains($bytes,base64_encode($f['vaultKey'])),'H02 secret/key exposed in backup');
        }
        echo "PASS H02 populated encrypted backup excludes provider secret and separate vault key\n";
        $target=json_decode(trim((string)$zip->getFromName('rows/hub_category_targets.jsonl')),true,16,JSON_THROW_ON_ERROR);
        check12((int)base64_decode($target['mapping_id'],true)===$f['mapping']&&(int)base64_decode($target['active'],true)===1&&base64_decode($target['approval_digest'],true)===$f['digest'],'H04 populated target not archived');
        echo "PASS H04 target and approval digest included in encrypted backup\n";
        $profile=json_decode(trim((string)$zip->getFromName('rows/hub_catalog_selection_profiles.jsonl')),true,16,JSON_THROW_ON_ERROR);
        check12(base64_decode($profile['profile_key'],true)==='h05-backup-profile'&&(int)base64_decode($profile['revision'],true)===1&&base64_decode($profile['category_ids_json'],true)===json_encode([$f['category']],JSON_THROW_ON_ERROR),'H05 profile backup data mismatch');
        echo "PASS H05 exact reviewed selection profile archived\n";
        $p=json_decode(trim((string)$zip->getFromName('rows/hub_stock_projections.jsonl')),true,16,JSON_THROW_ON_ERROR);
        $v=json_decode(trim((string)$zip->getFromName('rows/hub_projection_versions.jsonl')),true,16,JSON_THROW_ON_ERROR);
        check12(base64_decode($p['ref'],true)===$f['projection']&&base64_decode($p['state'],true)==='held'&&base64_decode($v['payload_digest'],true)===$f['payloadHash'],'H05 held projection history not archived');
        $order=json_decode(trim((string)$zip->getFromName('rows/hub_order_reservations.jsonl')),true,16,JSON_THROW_ON_ERROR);
        $event=json_decode(trim((string)$zip->getFromName('rows/hub_order_events.jsonl')),true,16,JSON_THROW_ON_ERROR);
        check12(base64_decode($order['id'],true)===$f['orderId']&&base64_decode($order['pending_action'],true)==='reserve'&&base64_decode($event['request_digest'],true)===$f['digest'],'H05 pending order evidence missing from encrypted archive');
        echo "PASS H05 encrypted backup preserves pending order evidence\n";
        $eventRows=array_map(static fn($line)=>json_decode($line,true,16,JSON_THROW_ON_ERROR),array_filter(explode("\n",trim((string)$zip->getFromName('rows/hub_event_outbox.jsonl')))));
        $h06=null;foreach($eventRows as $candidate)if(base64_decode($candidate['event_id'],true)===$f['eventId']){$h06=$candidate;break;}
        $streamRows=array_map(static fn($line)=>json_decode($line,true,16,JSON_THROW_ON_ERROR),array_filter(explode("\n",trim((string)$zip->getFromName('rows/hub_event_streams.jsonl')))));
        $stream=null;foreach($streamRows as $candidate)if((int)base64_decode($candidate['app_id'],true)===$f['app']&&(int)base64_decode($candidate['connection_id'],true)===$f['connection']){$stream=$candidate;break;}
        check12($h06&&base64_decode($h06['status'],true)==='leased'&&base64_decode($h06['signature'],true)===$f['eventSignature'],'H06 encrypted backup preserves exact leased event and signature');
        check12($stream&&(int)base64_decode($stream['paused'],true)===0&&(int)base64_decode($stream['acknowledged_sequence'],true)===0,'H06 backup preserves unacknowledged stream checkpoint');
        echo "PASS H05 encrypted backup preserves held allocation and version digest\n";
    }finally{$zip->close();if(is_file($path))unlink($path);}
}

function checkHubRestoredFixture(Database $db,array $f): void
{
    $row=$db->one('SELECT active,ciphertext,revision FROM hub_vault_credentials WHERE connection_id=?',[$f['connection']]);
    check12($row!==null&&(int)$row['active']===0&&$row['ciphertext']===$f['blob']&&(int)$row['revision']===1,'H02 restored vault not quarantined');
    check12((int)$db->one('SELECT active FROM hub_service_keys WHERE app_id=? AND key_id=?',[$f['app'],$f['kid']])['active']===0,'H02 restored service key active');
    check12((int)$db->one('SELECT revoked FROM hub_delegations WHERE id=?',[$f['grant']])['revoked']===1,'H02 restored grant active');
    echo "PASS H02 restore preserves ciphertext but disables old keys grants and credentials\n";
    $target=$db->one('SELECT active,revision,mapping_id,approval_digest FROM hub_category_targets WHERE connection_id=? AND category_id=?',[$f['connection'],$f['category']]);
    check12($target!==null&&(int)$target['active']===0&&(int)$target['revision']===2&&(int)$target['mapping_id']===$f['mapping']&&$target['approval_digest']===$f['digest'],'H04 restored target not quarantined');
    echo "PASS H04 restored approval evidence preserved; old routing intent disabled\n";
    $profile=$db->one("SELECT revision,category_ids_json FROM hub_catalog_selection_profiles WHERE owner_scope=? AND profile_key='h05-backup-profile'",[$f['tenant']]);
    check12($profile&&(int)$profile['revision']===1&&$profile['category_ids_json']===json_encode([$f['category']],JSON_THROW_ON_ERROR),'H05 reviewed profile lost on restore');
    echo "PASS H05 reviewed selection profile retained on restore without granting scope\n";
    $receipt=$db->one('SELECT active,snapshot_token,selected_count FROM hub_catalog_receipts WHERE target_app_id=?',[$f['targetApp']]);
    check12($receipt&&(int)$receipt['active']===0&&$receipt['snapshot_token']===$f['digest']&&(int)$receipt['selected_count']===1,'H05 restored catalog receipt lost or active');
    echo "PASS H05 restored catalog receipt history retained and quarantined\n";
    $hold=$db->one('SELECT state,quantity FROM hub_stock_projections WHERE ref=?',[$f['projection']]);
    $version=$db->one('SELECT payload_digest,closed_at FROM hub_projection_versions WHERE projection_ref=?',[$f['projection']]);
    check12($hold&&$hold['state']==='held'&&(int)$hold['quantity']===3&&$version&&$version['payload_digest']===$f['payloadHash']&&$version['closed_at']===null,'H05 restore released or lost unconfirmed allocation');
    check12($db->one("SELECT tenant_id FROM hub_stock_cutoffs WHERE tenant_id=? AND pool_ref='backup-pool'",[$f['tenant']])!==null&&(int)$db->one('SELECT active FROM hub_projection_targets WHERE target_app_id=?',[$f['targetApp']])['active']===0,'H05 restore reactivated outdated projection');
    check12($db->one('SELECT projection_ref FROM hub_projection_variant_keys WHERE projection_ref=? AND product_ref=\'backup-product\'',[$f['projection']])!==null,'H05 restore lost product/variant association');
    check12((int)$db->one('SELECT active FROM hub_stock_recovery_reviews WHERE tenant_id=? AND review_ref=?',[$f['tenant'],str_repeat('a',32)])['active']===0,'H05 restore reactivated old source recovery review');
    check12((int)$db->one("SELECT minimum_version FROM hub_stock_recovery_floors WHERE tenant_id=? AND pool_ref='backup-pool' AND sku='backup-sku'",[$f['tenant']])['minimum_version']===1,'H05 restore lost stock recovery version floor');
    echo "PASS H05 restore quarantines outstanding recovery review and retains version floor\n";
    $recovery=$db->one('SELECT state,recovered_revision,recovered_at FROM hub_target_recovery_state WHERE target_app_id=?',[$f['targetApp']]);
    $scope=$db->one('SELECT active,revision FROM hub_projection_categories WHERE target_app_id=? AND category_id=?',[$f['targetApp'],$f['category']]);
    $floor=$db->one('SELECT minimum_revision FROM hub_target_tariff_floors WHERE target_app_id=? AND category_id=?',[$f['targetApp'],$f['category']]);
    check12($recovery&&$recovery['state']==='quarantined'&&$recovery['recovered_revision']===null&&$recovery['recovered_at']===null&&$scope&&(int)$scope['active']===0&&(int)$scope['revision']===2&&$floor&&(int)$floor['minimum_revision']===1,'H05 restore reactivated old target scope or lost historical tariff barrier');
    echo "PASS H05 restore quarantines previous target recovery cycle and retains tariff floor\n";
    $order=$db->one('SELECT state,pending_action FROM hub_order_reservations WHERE id=?',[$f['orderId']]);
    $event=$db->one('SELECT confirmed_at,receipt_ref,request_digest FROM hub_order_events WHERE order_id=? AND revision=1',[$f['orderId']]);
    check12($order&&$order['state']==='requested'&&$order['pending_action']==='reserve'&&$event&&$event['confirmed_at']===null&&$event['receipt_ref']===null&&$event['request_digest']===$f['digest'],'H05 restore fabricated order confirmation or lost pending event');
    echo "PASS H05 restore preserves unacknowledged order without inventing ERP receipt\n";
    $h06=$db->one('SELECT status,attempts,lease_token,lease_until,signature,payload_digest FROM hub_event_outbox WHERE event_id=?',[$f['eventId']]);
    $stream=$db->one('SELECT paused,acknowledged_sequence FROM hub_event_streams WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name=?',[$f['app'],$f['tenant'],$f['connection'],'default']);
    check12($h06&&$h06['status']==='review'&&(int)$h06['attempts']===3&&$h06['lease_token']===null&&$h06['lease_until']===null&&$h06['signature']===$f['eventSignature']&&$h06['payload_digest']===$f['eventDigest'],
        'H06 restore preserves immutable event evidence but clears stale delivery lease into review');
    check12($stream&&(int)$stream['paused']===1&&(int)$stream['acknowledged_sequence']===0,
        'H06 restore pauses stream and never advances an unacknowledged checkpoint');
    echo "PASS H06 restore quarantines leased event and requires explicit reconciliation before delivery\n";
    echo "PASS H05 restore preserves unconfirmed holds and disables old source and target\n";
}
