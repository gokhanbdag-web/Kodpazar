<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
use KodPazar\Core\{Config,Database,Migrations,AccountIdentityMigration,AccountCredentials,Mfa,Security,Totp};
function verify(bool $condition,string $label): void {if(!$condition)throw new RuntimeException($label);echo "PASS ".$label."\n";}
$config=Config::read();
if(!$config)throw new RuntimeException('Install the fixture first.');
$main=new Database($config);
$name='kp_upgrade_'.bin2hex(random_bytes(6));
$main->pdo->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4');
try{
    $config['database']=$name;
    $db=new Database($config);
    foreach(['core.sql',...($config['mode']==='saas'?['saas.sql']:[])] as $file){
        foreach(explode(';',(string)file_get_contents(KP_ROOT.'/db/'.$file)) as $sql)if(trim($sql)!=='')$db->pdo->exec($sql);
    }
    $db->execute("INSERT INTO schema_versions(version) VALUES('1.0.0')");
    $db->execute("INSERT INTO tenants(name) VALUES('Upgrade fixture')");
    $hash=password_hash('UpgradePassword123!',PASSWORD_DEFAULT);
    $db->execute("INSERT INTO users(id,tenant_id,email,password_hash,role) VALUES(101,1,'owner@upgrade.invalid',?,'owner'),(102,1,'staff@upgrade.invalid',?,'staff')",[$hash,$hash]);
    if($config['mode']==='saas')$db->execute("INSERT INTO users(id,tenant_id,email,password_hash,role) VALUES(103,NULL,'admin@upgrade.invalid',?,'platform_admin')",[$hash]);
    $migrations=new Migrations($db,$config['mode']);
    // Recreate the historical schema using the real definitions, before the account split.
    $method=new ReflectionMethod(Migrations::class,'definitions');$method->setAccessible(true);
    $definitions=$method->invoke($migrations);
    foreach($definitions as $version=>$file){
        if(in_array($version,['3.40.0-core','3.41.0-core','3.42.0-core','3.43.0-core','3.44.0-core','3.45.0-core','3.46.0-core','3.47.0-core','3.48.0-core'],true))continue;
        foreach(explode(';',(string)file_get_contents($file)) as $sql)if(trim($sql)!=='')$db->pdo->exec($sql);
        $db->execute('INSERT INTO schema_versions(version) VALUES(?)',[$version]);
    }
    $secret=Totp::generate();$recovery=bin2hex(random_bytes(10));
    $db->execute('INSERT INTO user_mfa(user_id,secret,last_counter) VALUES(?,?,?)',[102,Security::encrypt($secret,$config['key']),-1]);
    $db->execute('INSERT INTO mfa_recovery_codes(user_id,code_hash) VALUES(?,?)',[102,hash('sha256',$recovery)]);
    $db->execute('INSERT INTO user_profiles(user_id,display_name) VALUES(?,?)',[102,'Legacy employee']);
    $db->execute('INSERT INTO user_sessions(user_id,token_hash,credential_stamp) VALUES(?,?,?)',[102,str_repeat('a',64),hash('sha256',$hash)]);
    $db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(1,102,'upgrade.fixture','preserve')");
    $migrations->apply();
    verify(!$migrations->pending(),'legacy installation upgraded');
    $credentials=new AccountCredentials($db);
    verify($credentials->hash(101)===$hash&&$credentials->hash(102)===$hash,'customer and staff credential continuity');
    verify($db->one('SELECT user_id FROM users WHERE user_id=102')===null&&$db->one('SELECT user_id FROM personnel_users WHERE user_id=101')===null,'account types physically separated');
    verify($db->one("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='account_identities' AND COLUMN_NAME='password_hash'")===null,'identity directory has no credentials');
    verify($db->one('SELECT display_name FROM user_profiles WHERE user_id=102')['display_name']==='Legacy employee'&&$db->one("SELECT user_id FROM audit_log WHERE action='upgrade.fixture'")['user_id']==102,'profile and audit actor preserved');
    verify($db->one("SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='user_profiles' AND COLUMN_NAME='user_id' AND REFERENCED_TABLE_NAME='account_identities'")!==null,'foreign key retargeted');
    verify($db->one('SELECT id FROM user_sessions WHERE user_id=102')===null,'legacy staff sessions revoked');
    $mfa=new Mfa($db,$config['key']);
    verify($mfa->enabled(102)&&$mfa->verify(102,$recovery)&&!$mfa->verify(102,$recovery),'legacy staff MFA and single-use recovery preserved');
    if($config['mode']==='saas')verify($credentials->hash(103)===$hash&&$db->one('SELECT user_id FROM users WHERE user_id=103')===null,'administrator credentials preserved separately');
    (new AccountIdentityMigration($db))->apply();
    verify($credentials->hash(101)===$hash,'completed migration restart is idempotent');
}finally{$main->pdo->exec('DROP DATABASE '.$name);}
