<?php
declare(strict_types=1);
use KodPazar\Core\{AccountCredentials,Database,HttpError,SessionStore};
use KodPazar\Domain\{HubServiceIdentity,HubDelegation,HubCredentialVault};

function checkHubSecurity(Database $db,array $operator,array $owner,int $app,int $other,int $binding,int $sector,int $connection): void
{
    $check=static function(bool $ok,string $label):void {
        if(!$ok)throw new RuntimeException('H02 '.$label);
        echo "PASS H02 $label\n";
    };
    $deny=static function(callable $call,int $status,string $label)use($check):void {
        try{$call();}catch(HttpError $e){$check($e->status===$status,$label);return;}
        $check(false,$label);
    };
    $session=$_SESSION??[];
    $db->pdo->exec('SAVEPOINT h02_fixture');
    try{
        $service=new HubServiceIdentity($db,'hub-fixture');
        $delegation=new HubDelegation($db,$service);
        $kp=sodium_crypto_sign_keypair();
        $pk=sodium_crypto_sign_publickey($kp);$sk=sodium_crypto_sign_secretkey($kp);
        $kid=$service->rotate($operator,$app,$pk);
        $issuer=$db->one('SELECT app_key FROM hub_applications WHERE id=?',[$app])['app_key'];
        $sign=static function(string $operation,string $payload,array $overrides=[],?string $key=null)use($db,$issuer,$kid,$sk):array{
            $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
            $claim=array_replace(['issuer'=>$issuer,'audience'=>'hub-fixture','key_id'=>$kid,'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>$operation,'payload_hash'=>hash('sha256',$payload)],$overrides);
            return [$claim,sodium_crypto_sign_detached(HubServiceIdentity::message($claim),$key??$sk)];
        };
        $subject='verified-owner-fixture';
        $_SESSION=[];
        $deny(fn()=>$delegation->approve($app,$binding,$sector,$connection,$subject,'credential.write'),403,'missing owner session denied');
        $oid=(int)$owner['id'];
        $stamp=hash('sha256',(new AccountCredentials($db))->hash($oid));
        $sessionToken=(new SessionStore($db))->issue($oid,$stamp,'H02 fixture');
        $_SESSION=['uid'=>$oid,'account_role'=>'owner','credential_stamp'=>$stamp,'session_token'=>$sessionToken];
        $write=$delegation->approve($app,$binding,$sector,$connection,$subject,'credential.write');
        $read=$delegation->approve($app,$binding,$sector,$connection,$subject,'connection.read');
        $revoke=$delegation->approve($app,$binding,$sector,$connection,$subject,'credential.revoke');
        $refresh=$delegation->approve($app,$binding,$sector,$connection,$subject,'credential.refresh');
        $authenticate=$delegation->approve($app,$binding,$sector,$connection,$subject,'connection.authenticate');
        $check(strlen($write)===32&&$write!==$read,'separate scoped short-lived grants');
        $deny(fn()=>$delegation->approve($other,$binding,$sector,$connection,$subject,'credential.write'),403,'cross app approval denied');
        $deny(fn()=>$delegation->approve($app,$binding,$sector,$connection+100000,$subject,'credential.write'),403,'foreign connection denied');
        $deny(fn()=>$delegation->approve($app,$binding,$sector,$connection,$subject,'credential.write',301),422,'excess grant TTL denied');
        $key=random_bytes(32);$key2=random_bytes(32);
        $vault=new HubCredentialVault($db,$delegation,['v1'=>$key],'v1');
        $payload=static fn(string $grant,string $subject,string $body):string=>json_encode([$grant,$subject,hash('sha256',$body)],JSON_THROW_ON_ERROR);
        $secret=['api_key'=>'fixture-secret-'.bin2hex(random_bytes(24))];
        $body=json_encode(['api_key',hash('sha256',json_encode($secret,JSON_THROW_ON_ERROR)),0],JSON_THROW_ON_ERROR);
        [$claim,$sig]=$sign('credential.write',$payload($write,$subject,$body));
        $deny(fn()=>$vault->put($claim,$sig,$write,$subject,'unknown',$secret,0),422,'unknown credential kind rejected');
        $deny(fn()=>$vault->put($claim,$sig,$write,$subject,'api_key',$secret,-1),422,'negative credential revision rejected');
        $deny(fn()=>$vault->put($claim,$sig,$write,$subject,'api_key',['api_key'=>['nested-secret']],0),422,'non-string credential value rejected');
        $check(!$db->one('SELECT connection_id FROM hub_vault_credentials WHERE connection_id=?',[$connection]),'invalid credential inputs do not create vault row');
        $result=$vault->put($claim,$sig,$write,$subject,'api_key',$secret,0);
        $check($result===['configured'=>true,'kind'=>'api_key','revision'=>1],'write-only API key metadata');
        $deny(fn()=>$vault->put($claim,$sig,$write,$subject,'api_key',$secret,0),409,'successful signed request replay denied');
        [$stale,$staleSig]=$sign('credential.write',$payload($write,$subject,$body));
        $deny(fn()=>$vault->put($stale,$staleSig,$write,$subject,'api_key',$secret,0),409,'fresh signed stale vault revision denied');
        $check((int)$db->one('SELECT revision FROM hub_vault_credentials WHERE connection_id=?',[$connection])['revision']===1,'stale vault write preserves committed credential revision');
        $row=$db->one('SELECT * FROM hub_vault_credentials WHERE connection_id=?',[$connection]);
        $check($row!==null&&!str_contains($row['ciphertext'],$secret['api_key'])&&$row['key_version']==='v1','vault ciphertext not plaintext');
        $check(!$db->one('SELECT id FROM audit_log WHERE detail LIKE ?',['%'.$secret['api_key'].'%']),'audit excludes raw secret');
        $authPayload=$payload($authenticate,$subject,'');
        [$ok,$okSig]=$sign('connection.authenticate',$authPayload);
        $check($vault->authenticate($ok,$okSig,$authenticate,$subject,fn($kind,$value)=>$kind==='api_key'&&hash_equals($secret['api_key'],$value))===['authenticated'=>true],'trusted API key authentication metadata only');
        [$bad,$badSig]=$sign('connection.authenticate',$payload($read,$subject,''));
        $deny(fn()=>$vault->authenticate($bad,$badSig,$read,$subject,fn($k,$v)=>throw new RuntimeException('must not run')),403,'metadata grant cannot authenticate');
        [$bad,$badSig]=$sign('connection.authenticate',$authPayload);
        $deny(fn()=>$vault->authenticate($bad,$badSig,$authenticate,$subject,fn($k,$v)=>$v),502,'adapter cannot return raw credential');
        [$bad,$badSig]=$sign('connection.authenticate',$authPayload);
        $deny(fn()=>$vault->authenticate($bad,$badSig,$authenticate,$subject,fn($k,$v)=>throw new RuntimeException($v)),502,'adapter exception containing credential is sanitized');
        ob_start();var_dump($vault);$dump=(string)ob_get_clean();
        $check(!str_contains($dump,$secret['api_key'])&&!str_contains($dump,base64_encode($key))&&str_contains($dump,'redacted'),'vault debug output redacted');
        try{serialize($vault);$check(false,'vault serialization refused');}catch(LogicException $e){$check($e->getMessage()==='Vault serialization forbidden.','vault serialization refused');}
        $statusPayload=$payload($read,$subject,'');
        foreach([
            ['audience'=>'wrong'],
            ['issuer'=>'wrong-app'],
            ['operation'=>'credential.write'],
            ['issued_at'=>1,'expires_at'=>2],
            ['expires_at'=>time()+500],
            ['payload_hash'=>str_repeat('0',64)]
        ] as $i=>$overrides){
            [$bad,$badSig]=$sign('connection.read',$statusPayload,$overrides);
            $deny(fn()=>$vault->status($bad,$badSig,$read,$subject),403,'negative assertion '.$i);
        }
        [$bad,$badSig]=$sign('connection.read',$statusPayload,[],sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $deny(fn()=>$vault->status($bad,$badSig,$read,$subject),403,'foreign signature denied');
        [$bad,$badSig]=$sign('connection.read',$payload($write,$subject,''));
        $deny(fn()=>$vault->status($bad,$badSig,$write,$subject),403,'write grant cannot read');
        [$bad,$badSig]=$sign('connection.read',$payload($read,'other-subject',''));
        $deny(fn()=>$vault->status($bad,$badSig,$read,'other-subject'),403,'different delegated subject denied');
        [$ok,$okSig]=$sign('connection.read',$statusPayload);
        $check($vault->status($ok,$okSig,$read,$subject)===['configured'=>true,'kind'=>'api_key','revision'=>1],'status returns metadata only');
        $previousKeys=getenv('KODPAZAR_HUB_VAULT_KEYS');$previousVersion=getenv('KODPAZAR_HUB_VAULT_VERSION');
        putenv('KODPAZAR_HUB_VAULT_KEYS='.json_encode(['v1'=>base64_encode($key)],JSON_THROW_ON_ERROR));
        putenv('KODPAZAR_HUB_VAULT_VERSION=v1');
        try{
            $environmentVault=HubCredentialVault::fromEnvironment($db,$delegation);
            [$environmentClaim,$environmentSig]=$sign('connection.read',$statusPayload);
            $check($environmentVault->status($environmentClaim,$environmentSig,$read,$subject)===['configured'=>true,'kind'=>'api_key','revision'=>1],'environment keyring loads from server environment');
        }finally{
            $previousKeys===false?putenv('KODPAZAR_HUB_VAULT_KEYS'):putenv('KODPAZAR_HUB_VAULT_KEYS='.$previousKeys);
            $previousVersion===false?putenv('KODPAZAR_HUB_VAULT_VERSION'):putenv('KODPAZAR_HUB_VAULT_VERSION='.$previousVersion);
        }
        $next=new HubCredentialVault($db,$delegation,['v1'=>$key,'v2'=>$key2],'v2');
        $next->reencrypt($connection,1);
        $rotated=$db->one('SELECT * FROM hub_vault_credentials WHERE connection_id=?',[$connection]);
        $check($rotated['key_version']==='v2'&&(int)$rotated['revision']===2&&$rotated['ciphertext']!==$row['ciphertext'],'vault key rotation');
        $db->execute('UPDATE hub_vault_credentials SET ciphertext=? WHERE connection_id=?',[$row['ciphertext'],$connection]);
        try{$next->reencrypt($connection,2);$check(false,'tamper denied');}catch(RuntimeException $e){$check($e->getMessage()==='Vault credential unavailable.','tamper and revision substitution denied');}
        $db->execute('UPDATE hub_vault_credentials SET ciphertext=? WHERE connection_id=?',[$rotated['ciphertext'],$connection]);
        $oauth=['access_token'=>'fixture-access-'.bin2hex(random_bytes(16)),'refresh_token'=>'fixture-refresh-'.bin2hex(random_bytes(16))];
        $oauthBody=json_encode(['oauth',hash('sha256',json_encode($oauth,JSON_THROW_ON_ERROR)),2],JSON_THROW_ON_ERROR);
        [$ok,$okSig]=$sign('credential.write',$payload($write,$subject,$oauthBody));
        $check($next->put($ok,$okSig,$write,$subject,'oauth',$oauth,2)===['configured'=>true,'kind'=>'oauth','revision'=>3],'OAuth bundle replacement write-only');
        [$ok,$okSig]=$sign('connection.authenticate',$authPayload);
        $check($next->authenticate($ok,$okSig,$authenticate,$subject,fn($kind,$value)=>$kind==='oauth'&&hash_equals($oauth['access_token'],$value))===['authenticated'=>true],'trusted OAuth access token authentication metadata only');
        $refreshBody=json_encode([3],JSON_THROW_ON_ERROR);
        [$bad,$badSig]=$sign('credential.refresh',$payload($write,$subject,$refreshBody));
        $deny(fn()=>$next->refresh($bad,$badSig,$write,$subject,3,fn($t)=>throw new RuntimeException('must not run')),403,'write scope cannot refresh');
        [$ok,$okSig]=$sign('credential.refresh',$payload($refresh,$subject,$refreshBody));
        $called=0;
        $deny(fn()=>$next->refresh($ok,$okSig,$refresh,$subject,3,function($token)use($oauth){throw new RuntimeException($oauth['refresh_token']);}),502,'provider failure sanitized');
        $check((int)$db->one('SELECT revision FROM hub_vault_credentials WHERE connection_id=?',[$connection])['revision']===3,'failed refresh preserves vault revision');
        // An authenticated but malformed stored OAuth bundle must never reach the provider callback.
        $oauthRow=$db->one('SELECT * FROM hub_vault_credentials WHERE connection_id=?',[$connection]);
        $badStoredPlain=json_encode(['access_token'=>'fixture-access-only'],JSON_THROW_ON_ERROR);
        $badStoredNonce=random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $badStoredAad="kodpazar/h02/vault/v1\n".json_encode([(int)$oauthRow['binding_id'],(int)$oauthRow['tenant_id'],(int)$oauthRow['sector_id'],(int)$oauthRow['connection_id'],'oauth','v2',3],JSON_THROW_ON_ERROR);
        $badStoredCipher=$badStoredNonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($badStoredPlain,$badStoredAad,$badStoredNonce,$key2);
        $db->execute('UPDATE hub_vault_credentials SET ciphertext=? WHERE connection_id=?',[$badStoredCipher,$connection]);
        [$badStoredClaim,$badStoredSig]=$sign('credential.refresh',$payload($refresh,$subject,$refreshBody));
        $malformedStoredCalls=0;
        $deny(fn()=>$next->refresh($badStoredClaim,$badStoredSig,$refresh,$subject,3,function($token)use(&$malformedStoredCalls){
            $malformedStoredCalls++;
            return ['access_token'=>'should-not-run','refresh_token'=>'should-not-run'];
        }),502,'malformed stored OAuth bundle rejected before provider call');
        $check($malformedStoredCalls===0,'malformed stored OAuth bundle never reaches provider adapter');
        $check((int)$db->one('SELECT revision FROM hub_vault_credentials WHERE connection_id=?',[$connection])['revision']===3,'malformed stored OAuth bundle preserves credential revision');
        $db->execute('UPDATE hub_vault_credentials SET ciphertext=? WHERE connection_id=?',[$oauthRow['ciphertext'],$connection]);
        [$malformed,$malformedSig]=$sign('credential.refresh',$payload($refresh,$subject,$refreshBody));
        $deny(fn()=>$next->refresh($malformed,$malformedSig,$refresh,$subject,3,fn($token)=>['access_token'=>'bad-shape-access','refresh_token'=>'bad-shape-refresh','unexpected'=>'extra']),502,'refresh rejects unexpected token fields');
        $check((int)$db->one('SELECT revision FROM hub_vault_credentials WHERE connection_id=?',[$connection])['revision']===3,'malformed refresh response preserves vault revision');
        $deny(fn()=>$next->refresh($ok,$okSig,$refresh,$subject,3,fn($t)=>throw new RuntimeException('must not run')),409,'failed refresh also spends signed nonce');
        [$ok,$okSig]=$sign('credential.refresh',$payload($refresh,$subject,$refreshBody));
        $metadata=$next->refresh($ok,$okSig,$refresh,$subject,3,function($token)use(&$called,$oauth,$check){
            $called++;
            $check(hash_equals($oauth['refresh_token'],$token),'trusted refresh adapter receives bound token');
            return ['access_token'=>'rotated-access-'.bin2hex(random_bytes(16)),'refresh_token'=>'rotated-refresh-'.bin2hex(random_bytes(16))];
        });
        $check($metadata===['configured'=>true,'kind'=>'oauth','revision'=>4]&&$called===1,'refresh replaces encrypted tokens, metadata only');
        $deny(fn()=>$next->refresh($ok,$okSig,$refresh,$subject,3,fn($t)=>throw new RuntimeException('must not run')),409,'refresh replay denied');
        [$bad,$badSig]=$sign('credential.refresh',$payload($refresh,$subject,$refreshBody));
        $deny(fn()=>$next->refresh($bad,$badSig,$refresh,$subject,3,fn($t)=>throw new RuntimeException('must not run')),409,'stale refresh revision denied before exchange');
        $check(!$db->one('SELECT id FROM audit_log WHERE detail LIKE ? OR detail LIKE ?',['%'.$oauth['access_token'].'%','%'.$oauth['refresh_token'].'%']),'OAuth tokens absent from audit');
        $db->execute('UPDATE hub_delegations SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=?',[$read]);
        [$bad,$badSig]=$sign('connection.read',$statusPayload);
        $deny(fn()=>$next->status($bad,$badSig,$read,$subject),403,'expired delegation denied');
        $read=$delegation->approve($app,$binding,$sector,$connection,$subject,'connection.read');
        $delegation->revoke($read);
        [$bad,$badSig]=$sign('connection.read',$payload($read,$subject,''));
        $deny(fn()=>$next->status($bad,$badSig,$read,$subject),403,'owner revoked delegation denied');
        [$ok,$okSig]=$sign('credential.revoke',$payload($revoke,$subject,json_encode([4],JSON_THROW_ON_ERROR)));
        $next->revoke($ok,$okSig,$revoke,$subject,4);
        $check(!$db->one('SELECT connection_id FROM hub_vault_credentials WHERE connection_id=?',[$connection]),'connection credential revoked');
        [$bad,$badSig]=$sign('credential.write',$payload($write,$subject,$body));
        $deny(fn()=>$next->put($bad,$badSig,$write,$subject,'api_key',$secret,0),403,'revocation invalidates old write grant');
        $read=$delegation->approve($app,$binding,$sector,$connection,$subject,'connection.read');
        (new SessionStore($db))->revokeToken($oid,$sessionToken);
        [$bad,$badSig]=$sign('connection.read',$payload($read,$subject,''));
        $deny(fn()=>$vault->status($bad,$badSig,$read,$subject),403,'owner session revocation invalidates live delegation');
        $sessionToken=(new SessionStore($db))->issue($oid,$stamp,'H02 renewed fixture');
        $_SESSION['session_token']=$sessionToken;
        $read=$delegation->approve($app,$binding,$sector,$connection,$subject,'connection.read');
        $newKey=sodium_crypto_sign_keypair();$newId=$service->rotate($operator,$app,sodium_crypto_sign_publickey($newKey));
        [$bad,$badSig]=$sign('connection.read',$payload($read,$subject,''));
        $deny(fn()=>$vault->status($bad,$badSig,$read,$subject),403,'rotated service key denied');
        [$bad,$badSig]=$sign('connection.read',$payload($read,$subject,''),['key_id'=>$newId],sodium_crypto_sign_secretkey($newKey));
        $deny(fn()=>$vault->status($bad,$badSig,$read,$subject),403,'rotation invalidates old delegation');
        $fresh=$delegation->approve($app,$binding,$sector,$connection,$subject,'connection.read');
        [$valid,$validSig]=$sign('connection.read',$payload($fresh,$subject,''),['key_id'=>$newId],sodium_crypto_sign_secretkey($newKey));
        $check($vault->status($valid,$validSig,$fresh,$subject)===['configured'=>false],'new key and fresh delegation valid after rotation');
        $db->execute('UPDATE hub_service_keys SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE app_id=? AND key_id=?',[$app,$newId]);
        [$expired,$expiredSig]=$sign('connection.read',$payload($fresh,$subject,''),['key_id'=>$newId],sodium_crypto_sign_secretkey($newKey));
        $deny(fn()=>$vault->status($expired,$expiredSig,$fresh,$subject),403,'expired service key denied');
        $service->revoke($operator,$app);
        [$bad,$badSig]=$sign('connection.read',$payload($read,$subject,''),['key_id'=>$newId],sodium_crypto_sign_secretkey($newKey));
        $deny(fn()=>$vault->status($bad,$badSig,$read,$subject),403,'revoked service key denied');
        // Another registered application's valid signature may not use this app's delegation.
        $registry=new \KodPazar\Domain\CoreApplicationRegistry($db);
        $foreignApp=$registry->register($operator,'h02-foreign-service','Foreign service','1');
        $registry->status($operator,$foreignApp,1,'active');
        $foreignKey=sodium_crypto_sign_keypair();
        $foreignKid=$service->rotate($operator,$foreignApp,sodium_crypto_sign_publickey($foreignKey));
        [$bad,$badSig]=$sign('connection.read',$payload($read,$subject,''),['issuer'=>'h02-foreign-service','key_id'=>$foreignKid],sodium_crypto_sign_secretkey($foreignKey));
        $deny(fn()=>$vault->status($bad,$badSig,$read,$subject),403,'valid foreign application signature cannot use delegation');
        // A genuine owner session of another tenant cannot approve the existing binding.
        $db->execute("INSERT INTO tenants(name) VALUES('H02 foreign owner fixture')");$foreignTenant=$db->id();
        $foreignOwner=(new AccountCredentials($db))->createOwner($foreignTenant,'h02-foreign@example.invalid','H02FixturePassword123!');
        $foreignStamp=hash('sha256',(new AccountCredentials($db))->hash($foreignOwner));
        $foreignToken=(new SessionStore($db))->issue($foreignOwner,$foreignStamp,'H02 foreign fixture');
        $_SESSION=['uid'=>$foreignOwner,'account_role'=>'owner','credential_stamp'=>$foreignStamp,'session_token'=>$foreignToken];
        $deny(fn()=>$delegation->approve($app,$binding,$sector,$connection,$subject,'connection.read'),403,'authenticated foreign tenant owner cannot delegate');
        $_SESSION=['uid'=>$oid,'account_role'=>'owner','credential_stamp'=>$stamp,'session_token'=>$sessionToken];
        // Signed first-use provisioning is restricted to approved free SaaS service owners.
        $newPair=sodium_crypto_sign_keypair();$newKid=$service->rotate($operator,$app,sodium_crypto_sign_publickey($newPair));
        $signNew=fn(string $operation,string $body)=>$sign($operation,$body,['key_id'=>$newKid],sodium_crypto_sign_secretkey($newPair));
        $config=\KodPazar\Core\Config::read()??[];
        $autoProvision=new \KodPazar\Domain\CoreApplicationProvisioning($db);
        $external='h02-service-owned';$serviceSubject='h02-bound-owner';$company='H02 service tenant';$request='h02-auto-1';
        $autoPayload=json_encode([$sector,$external,$serviceSubject,$company,$request],JSON_THROW_ON_ERROR);
        if(\KodPazar\Core\Mode::saas($config)&&!\KodPazar\Core\Mode::packages($config)){
            $autoProvision->approve($operator,$app,true);
            [$signed,$signature]=$signNew('provision.owner',$autoPayload);
            $autoBinding=$delegation->provision($signed,$signature,$sector,$external,$serviceSubject,$company,$request);
            $autoTenant=(int)$db->one('SELECT tenant_id FROM hub_service_tenants WHERE binding_id=?',[$autoBinding])['tenant_id'];
            $check($autoBinding>0&&$autoTenant!==(int)$owner['tenant_id'],'signed service owner provisions distinct tenant');
            $deny(fn()=>$delegation->provision($signed,$signature,$sector,$external,$serviceSubject,$company,$request),409,'signed provisioning replay denied');
            $db->execute("INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,'core-app-test',1)",[$autoTenant]);
            $db->execute("INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,'core-app-test','H02 service fixture','',1)",[$autoTenant]);$autoConnection=$db->id();
            (new \KodPazar\Domain\CoreApplicationConnections($db))->attach($operator,$app,$autoBinding,$sector,$autoConnection);
            $_SESSION=[];
            $scopePayload=json_encode([$autoBinding,$sector,$autoConnection,$serviceSubject,'connection.read',300],JSON_THROW_ON_ERROR);
            [$signed,$signature]=$signNew('delegate',$scopePayload);
            $serviceGrant=$delegation->approveService($signed,$signature,$autoBinding,$sector,$autoConnection,$serviceSubject,'connection.read');
            [$signed,$signature]=$signNew('connection.read',$payload($serviceGrant,$serviceSubject,''));
            $check($vault->status($signed,$signature,$serviceGrant,$serviceSubject)===['configured'=>false],'signed bound service owner delegation without second account');
            $badPayload=json_encode([$autoBinding,$sector,$autoConnection,'foreign-subject','connection.read',300],JSON_THROW_ON_ERROR);
            [$signed,$signature]=$signNew('delegate',$badPayload);
            $deny(fn()=>$delegation->approveService($signed,$signature,$autoBinding,$sector,$autoConnection,'foreign-subject','connection.read'),403,'signed wrong owner subject denied');
            [$signed,$signature]=$signNew('delegate.revoke',json_encode([$serviceGrant,$serviceSubject],JSON_THROW_ON_ERROR));
            $delegation->revokeService($signed,$signature,$serviceGrant,$serviceSubject);
            [$signed,$signature]=$signNew('connection.read',$payload($serviceGrant,$serviceSubject,''));
            $deny(fn()=>$vault->status($signed,$signature,$serviceGrant,$serviceSubject),403,'signed service owner revocation denies grant');
        }else{
            [$signed,$signature]=$signNew('provision.owner',$autoPayload);
            $deny(fn()=>$delegation->provision($signed,$signature,$sector,$external,$serviceSubject,$company,$request),403,'signed automatic provisioning respects paid and personal mode');
        }

    }finally{
        $_SESSION=$session;
        $db->pdo->exec('ROLLBACK TO SAVEPOINT h02_fixture');
        $db->pdo->exec('RELEASE SAVEPOINT h02_fixture');
    }
}
