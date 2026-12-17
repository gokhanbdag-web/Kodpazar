<?php
declare(strict_types=1);
use KodPazar\Core\{AccountCredentials,Config,Database,HttpError,Mode,SessionStore};
use KodPazar\Domain\{CoreApplicationRegistry,CoreApplicationBindings,CoreApplicationConnections,HubServiceIdentity,HubDelegation,HubCapabilities};

require_once __DIR__.'/h03-fixtures.php';

function checkH03Policy(Database $db,array $operator,array $owner): void
{
    $check=static function(bool $ok,string $label):void {
        if(!$ok)throw new RuntimeException('H03 '.$label);
        echo "PASS H03 $label\n";
    };
    $deny=static function(callable $call,int $status,string $label)use($check):void{
        try{$call();}catch(HttpError $e){$check($e->status===$status,$label);return;}
        $check(false,$label);
    };
    $original=Config::read();$session=$_SESSION??[];
    $tenant=(int)$owner['tenant_id'];$oid=(int)$owner['id'];
    $mode=Mode::packages($original)?'saas':(Mode::saas($original)?'saas-free':'personal');
    $db->pdo->exec('SAVEPOINT h03_fixture');
    try{
        $stamp=hash('sha256',(new AccountCredentials($db))->hash($oid));
        $_SESSION=['uid'=>$oid,'account_role'=>'owner','credential_stamp'=>$stamp,'session_token'=>(new SessionStore($db))->issue($oid,$stamp,'H03 fixture')];
        $registry=new CoreApplicationRegistry($db);$bindings=new CoreApplicationBindings($db);
        $connections=new CoreApplicationConnections($db);$identity=new HubServiceIdentity($db,'h03-fixture');
        $delegation=new HubDelegation($db,$identity);$hub=new HubCapabilities($db,$delegation);
        $config=$original;$config['universal_sdk']=['registry'=>h03Registry(),'grants'=>[]];
        foreach(['shipping','invoice'] as $type){
            $m=h03Module($type);
            $db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,1,1)',[$m['id'],$m['name'],$type,$m['version'],json_encode($m,JSON_THROW_ON_ERROR)]);
            $db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,1)',[$tenant,$m['id']]);
            if($mode==='saas'){
                $plan=(int)$db->one('SELECT plan_id FROM subscriptions WHERE tenant_id=?',[$tenant])['plan_id'];
                $db->execute('INSERT INTO plan_modules(plan_id,module_id) VALUES(?,?)',[$plan,$m['id']]);
            }
        }
        $contexts=[];$subject='h03-owner-fixture';
        foreach(['jewelry','food'] as $sector){
            $sid=$registry->sector($operator,$sector,'1');
            $appKey='h03-'.$sector;
            $app=$registry->register($operator,$appKey,'H03 '.$sector,'1');
            $registry->status($operator,$app,1,'active');$registry->grant($operator,$app,$sid,true);
            $binding=$bindings->bind($operator,$app,$sid,'h03-business-'.$sector,$oid,'h03-request-'.$sector);
            $kp=sodium_crypto_sign_keypair();$sk=sodium_crypto_sign_secretkey($kp);
            $kid=$identity->rotate($operator,$app,sodium_crypto_sign_publickey($kp));
            $sign=static function(string $grant,string $body,string $asSubject='h03-owner-fixture')use($db,$appKey,$kid,$sk):array{
                $now=(int)$db->one('SELECT UNIX_TIMESTAMP() n')['n'];
                $signed=json_encode([$grant,$asSubject,hash('sha256',$body)],JSON_THROW_ON_ERROR);
                $claim=['issuer'=>$appKey,'audience'=>'h03-fixture','key_id'=>$kid,'nonce'=>bin2hex(random_bytes(32)),'issued_at'=>$now,'expires_at'=>$now+30,'operation'=>'connection.read','payload_hash'=>hash('sha256',$signed)];
                return [$claim,sodium_crypto_sign_detached(HubServiceIdentity::message($claim),$sk)];
            };
            $attached=[];
            foreach(['shipping','invoice'] as $type){
                $mid='h03-'.$type;
                $db->execute('INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,?,?,?,1)',[$tenant,$mid,'H03 '.$sector.' '.$type,'']);
                $connection=$db->id();
                $connections->attach($operator,$app,$binding,$sid,$connection);
                $attached[$type]=$connection;
            }
            // All attachments revise the binding; issue grants only after the last attachment.
            foreach($attached as $type=>$connection){
                $grant=$delegation->approve($app,$binding,$sid,$connection,$subject,'connection.read');
                $write=$delegation->approve($app,$binding,$sid,$connection,$subject,'credential.write');
                $key=implode(':',[$app,$binding,$tenant,$sid,$connection]);
                $policy=['module'=>'h03-'.$type,'module_version'=>'1.0.0','application'=>['read_item','other_item'],'sector'=>['read_item','other_item'],
                    'tenant'=>['read_item','other_item'],'role'=>['read_item'],'provider'=>['read_item','other_item'],'countries'=>['tr'],
                    'products'=>['shipping'],'categories'=>['standard'],'mode'=>$mode,'quota'=>20];
                $config['universal_sdk']['grants'][$key]=$policy;
                $contexts[$sector][$type]=compact('grant','write','key','connection','sign','sid','app','binding');
            }
        }
        $discover=static function(array $c,string $version='1')use($hub,$subject):array{
            [$claim,$sig]=$c['sign']($c['grant'],json_encode(['sdk.discovery',$version],JSON_THROW_ON_ERROR));
            return $hub->discover($claim,$sig,$c['grant'],$subject,$version);
        };
        $validate=static function(array $c,string $op,string $body)use($hub,$subject):array{
            [$claim,$sig]=$c['sign']($c['grant'],json_encode(['sdk.validate','1',$op,hash('sha256',$body)],JSON_THROW_ON_ERROR));
            return $hub->validate($claim,$sig,$c['grant'],$subject,'1',$op,$body);
        };
        $c=$contexts['jewelry']['shipping'];
        $deny(fn()=>$discover($c),403,'unconfigured universal registry denies even valid H02 read grant');
        Config::write($config);
        foreach($contexts as $sector=>$byType)foreach($byType as $type=>$entry){
            $meta=$discover($entry);
            $check($meta['module']==='h03-'.$type&&$meta['sector']===$sector&&$meta['schema_version']==='1'&&$meta['quota']===20&&$meta['health']==='unknown'&&
                array_keys($meta['operations'])===['read_item']&&$meta['fields']['api_key']['write_only']===true&&$meta['auth']===($type==='shipping'?'api_key':'oauth'),'isolated '.$sector.' '.$type.' metadata and capability intersection');
            $body=h03Envelope($sector);
            $check($validate($entry,'read_item',$body)===['validated'=>true,'digest'=>hash('sha256',$body),'operation'=>'read_item'],'signed '.$sector.' '.$type.' envelope validation no dispatch');
        }
        $deny(fn()=>$validate($c,'other_item',h03Envelope('jewelry')),403,'operation not granted rejected despite installed manifest');
        $deny(fn()=>$validate($c,'not_installed',h03Envelope('jewelry')),403,'unknown installed operation denied');
        $deny(fn()=>$validate($c,'read_item',h03Envelope('food')),422,'cross-sector schema rejected at signed boundary');
        $deny(fn()=>$validate($c,'read_item',str_replace('"shipping"','"invoice"',h03Envelope('jewelry'))),403,'provider product permission enforced');
        $deny(fn()=>$validate($c,'read_item',str_replace('"standard"','"premium"',h03Envelope('jewelry'))),403,'provider category permission enforced');
        $deny(fn()=>$validate($c,'read_item',str_replace('"tr"','"de"',h03Envelope('jewelry'))),403,'provider country permission enforced');
        $deny(fn()=>$validate($c,'read_item',str_repeat(' ',17000).h03Envelope('jewelry')),422,'signed operation size cap');
        $deny(fn()=>$discover($c,'0.9'),403,'old renderer client denied');
        $body=json_encode(['sdk.discovery','1'],JSON_THROW_ON_ERROR);
        [$claim,$sig]=$c['sign']($c['grant'],$body);
        $check($hub->discover($claim,$sig,$c['grant'],$subject,'1')['sector']==='jewelry','exact signed discovery');
        $deny(fn()=>$hub->discover($claim,$sig,$c['grant'],$subject,'1'),409,'H02 replay protection retained');
        $food=$contexts['food']['shipping'];
        [$claim,$sig]=$food['sign']($c['grant'],$body);
        $deny(fn()=>$hub->discover($claim,$sig,$c['grant'],$subject,'1'),403,'other app cannot use jewelry grant');
        [$claim,$sig]=$c['sign']($c['write'],$body);
        $deny(fn()=>$hub->discover($claim,$sig,$c['write'],$subject,'1'),403,'credential write grant cannot discover SDK');
        [$claim,$sig]=$c['sign']($c['grant'],$body);
        $deny(fn()=>$hub->discover($claim,$sig,$c['grant'],$subject,'2'),403,'client-version substitution breaks signature');
        foreach(['application','sector','tenant','role','provider','countries','products','categories'] as $layer){
            $bad=$config;$bad['universal_sdk']['grants'][$c['key']][$layer]=[];
            Config::write($bad);
            $deny(fn()=>$discover($c),403,'default deny missing '.$layer.' permission');
        }
        $wrong=$config;$wrong['universal_sdk']['grants'][$c['key']]['mode']=$mode==='personal'?'saas':'personal';Config::write($wrong);
        $deny(fn()=>$discover($c),403,'installation mode mismatch denied');
        Config::write($config);
        $db->execute('UPDATE connections SET active=0 WHERE id=?',[$c['connection']]);
        $deny(fn()=>$discover($c),403,'disabled connection immediate deny');
        $db->execute('UPDATE connections SET active=1 WHERE id=?',[$c['connection']]);
        $db->execute("UPDATE tenant_modules SET active=0 WHERE tenant_id=? AND module_id='h03-shipping'",[$tenant]);
        $deny(fn()=>$discover($c),403,'disabled module immediate deny');
        $db->execute("UPDATE tenant_modules SET active=1 WHERE tenant_id=? AND module_id='h03-shipping'",[$tenant]);
        if($mode==='saas'){
            $plan=(int)$db->one('SELECT plan_id FROM subscriptions WHERE tenant_id=?',[$tenant])['plan_id'];
            $db->execute("DELETE FROM plan_modules WHERE plan_id=? AND module_id='h03-shipping'",[$plan]);
            $deny(fn()=>$discover($c),403,'paid package removed immediate deny');
            $db->execute("INSERT INTO plan_modules(plan_id,module_id) VALUES(?,'h03-shipping')",[$plan]);
        }
        $db->execute("UPDATE modules SET version='2.0.0' WHERE id='h03-shipping'");
        $deny(fn()=>$discover($c),403,'unapproved installed version denied');
        $db->execute("UPDATE modules SET version='1.0.0' WHERE id='h03-shipping'");
        $db->execute("INSERT INTO connections(tenant_id,module_id,name,credentials,active) VALUES(?,'h03-shipping','Independent owner','',1)",[$tenant]);
        $local=$db->id();$localKey=implode(':',[0,0,$tenant,$c['sid'],$local]);
        $config['universal_sdk']['grants'][$localKey]=$config['universal_sdk']['grants'][$c['key']];Config::write($config);
        $check($hub->discoverLocal($local,'jewelry','1')['operations']===$discover($c)['operations'],'independent local owner uses identical capability intersection');
        $deny(fn()=>$hub->discoverLocal($c['connection'],'jewelry','1'),403,'local owner cannot bypass attached application connection');
        $delegation->revoke($c['grant']);
        $deny(fn()=>$discover($c),403,'revoked H02 delegation immediately denies SDK');
        $_SESSION=[];
        $deny(fn()=>$hub->discoverLocal($local,'jewelry','1'),403,'local owner authentication required');
    }finally{
        Config::write($original);$_SESSION=$session;
        $db->pdo->exec('ROLLBACK TO SAVEPOINT h03_fixture');
        $db->pdo->exec('RELEASE SAVEPOINT h03_fixture');
    }
}
