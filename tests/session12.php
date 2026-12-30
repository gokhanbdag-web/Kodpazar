<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Core\{AccountCredentials,BackupCipher,BackupDatabase,BackupFiles,Config,CoreRelease,CoreReleaseFiles,CoreUpdate,CoreVersion,Database,Maintenance,Mode,SessionStore};

function check12(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function deny12(callable $action,string $message): void {
    try{$action();}catch(Throwable $e){return;}
    throw new RuntimeException($message);
}
check12(getenv('KP_BROWSER_FIXTURE')==='1','CI fixture only');
require __DIR__.'/hub-restore-fixture.php';
$config=Config::read();$db=new Database($config);$storage=Config::directory();
$root=sys_get_temp_dir().'/kp-session12-'.bin2hex(random_bytes(6));
mkdir($root,0700);
$key=bin2hex(random_bytes(32));$archive=null;$database='kp_session12_'.bin2hex(random_bytes(6));
$owner=$db->one("SELECT id FROM account_identities WHERE role='owner' AND active=1 ORDER BY id LIMIT 1");
check12($owner!==null,'Fixture owner required');
$id=(int)$owner['id'];$stamp=hash('sha256',(new AccountCredentials($db))->hash($id));
$token=(new SessionStore($db))->issue($id,$stamp,'Session 12 fixture');
$count=$db->one('SELECT COUNT(*) n FROM orders')['n'];
$hubFixture=null;
try{
    deny12(fn()=>(new \KodPazar\Core\InstallationBackup())->create('session12-no-maintenance',$key),'Backup without maintenance');
    $hubFixture=seedHubBackupFixture($db,$id,$stamp,$token);
    Maintenance::set(true);
    try{$archive=(new \KodPazar\Core\InstallationBackup())->create('session12-original',$key);}
    finally{Maintenance::set(false);}
    checkHubBackupArchive($archive,$key,$root,$hubFixture);
    clearHubBackupFixture($db,$hubFixture);
    deny12(fn()=>BackupCipher::open($archive,$root.'/wrong.zip',bin2hex(random_bytes(32))),'Wrong backup key accepted');
    $db->execute('CREATE DATABASE '.$database.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $target=array_replace($config,['database'=>$database]);
    putenv('KODPAZAR_STORAGE='.$root.'/private');
    Maintenance::set(true);
    (new \KodPazar\Core\InstallationBackup())->restore($archive,$target,$key);
    $restored=Config::read();$copy=new Database($restored);
    check12($restored['key']===$config['key']&&$restored['mode']===$config['mode']&&Mode::packages($restored)===Mode::packages($config),'Restore configuration mismatch');
    check12($copy->one('SELECT COUNT(*) n FROM orders')['n']===$count,'Restore lost order records');
    check12(!(new SessionStore($copy))->active($id,$token,$stamp),'Restore resurrected session');
    (new BackupDatabase($copy))->verifyReferences();
    check12(Maintenance::enabled(),'Restore reopened maintenance');
    deny12(fn()=>(new \KodPazar\Core\InstallationBackup())->restore($archive,$target,$key),'Nonempty restore target accepted');
    checkHubRestoredFixture($copy,$hubFixture);
    clearHubBackupFixture($copy,$hubFixture);
    // Restored disposable database only: simulate a pre-01 populated schema and interrupted additive migration.
    $counts=[];
    foreach(['tenants','account_identities','products','inventory','orders','connections'] as $table)$counts[$table]=(int)$copy->one('SELECT COUNT(*) n FROM '.$table)['n'];
    // The installation backup intentionally preserves pre-existing H02-H05 data and
    // restore adds safety cutoffs for every existing stock authority. Assert only that
    // this test's own fixture was removed; a global empty-table assertion rejects valid
    // historical tenant data and restore-generated safety state.
    foreach([
        ['SELECT id FROM hub_applications WHERE id=?',[$hubFixture['app']]],
        ['SELECT id FROM hub_applications WHERE id=?',[$hubFixture['targetApp']]],
        ['SELECT event_id FROM hub_event_outbox WHERE event_id=?',[$hubFixture['eventId']]],
        ['SELECT app_id FROM hub_event_streams WHERE app_id=?',[$hubFixture['app']]],
        ['SELECT id FROM hub_order_reservations WHERE id=?',[$hubFixture['orderId']]],
        ['SELECT ref FROM hub_stock_projections WHERE ref=?',[$hubFixture['projection']]],
        ['SELECT id FROM connections WHERE id=?',[$hubFixture['connection']]],
        ['SELECT id FROM connections WHERE id=?',[$hubFixture['targetConnection']]],
        ['SELECT id FROM hub_tenant_bindings WHERE id=?',[$hubFixture['binding']]],
        ['SELECT id FROM hub_sector_profiles WHERE id=?',[$hubFixture['sector']]],
        ['SELECT id FROM hub_delegations WHERE id=?',[$hubFixture['grant']]]
    ] as [$query,$params])check12($copy->one($query,$params)===null,'Session 12 fixture cleanup left a fixture-owned row');
    foreach(['hub_event_tenant_fairness','hub_event_outbox','hub_event_inbox','hub_event_streams','hub_order_events','hub_order_reservations','hub_target_tariff_floors','hub_target_recovery_state','hub_stock_recovery_reviews','hub_stock_recovery_floors','hub_catalog_receipts','hub_catalog_selection_profile_events','hub_catalog_selection_profiles','hub_projection_variant_keys','hub_projection_versions','hub_stock_projections','hub_projection_tariffs','hub_projection_categories','hub_projection_targets','hub_stock_cutoffs','hub_stock_snapshots','hub_stock_authorities','hub_source_pool_reviews','hub_category_targets','hub_vault_credentials','hub_delegations','hub_assertion_replay','hub_service_keys','hub_application_origins','hub_service_tenants','hub_auto_provisioning','hub_connection_bindings','hub_provisioning_requests','hub_binding_sectors','hub_tenant_bindings','hub_application_sectors','hub_sector_profiles','hub_applications'] as $table)$copy->pdo->exec('DROP TABLE '.$table);
    $copy->execute("DELETE FROM schema_versions WHERE version IN ('3.87.0-core','3.88.0-core','3.89.0-core','3.90.0-core','3.91.0-core','3.92.0-core','3.93.0-core','3.94.0-core','3.95.0-core','3.96.0-core','3.97.0-core','3.98.0-core','3.99.0-core')");
    $first=explode(';',file_get_contents(KP_ROOT.'/db/migrations/3.87.0-core.sql'))[0];
    $copy->pdo->exec($first);
    $migrations=new \KodPazar\Core\Migrations($copy,$config['mode']);
    check12($migrations->apply()===['3.87.0-core','3.88.0-core','3.89.0-core','3.90.0-core','3.91.0-core','3.92.0-core','3.93.0-core','3.94.0-core','3.95.0-core','3.96.0-core','3.97.0-core','3.98.0-core','3.99.0-core']&&$migrations->apply()===[],'Core app migration restart failed');
    foreach($counts as $table=>$expected)check12((int)$copy->one('SELECT COUNT(*) n FROM '.$table)['n']===$expected,'Core app migration changed '.$table);
    (new BackupDatabase($copy))->verifyReferences();
    echo "PASS Core app populated migration restart and existing data preservation\n";
    $inventory=CoreRelease::inventory(KP_ROOT);
    CoreReleaseFiles::snapshot(KP_ROOT,$root.'/live',$inventory);
    CoreReleaseFiles::snapshot(KP_ROOT,$root.'/candidate',$inventory);
    $from=CoreVersion::current();$parts=explode('.',$from);$parts[2]=(string)((int)$parts[2]+1);$to=implode('.',$parts);
    file_put_contents($root.'/candidate/VERSION',$to."\n");
    file_put_contents($root.'/candidate/assets/session12-fixture.txt','release fixture');
    file_put_contents($root.'/candidate/db/migrations/3.57.0-core.sql',"CREATE TABLE IF NOT EXISTS session12_release_fixture (id INT PRIMARY KEY);\n");
    $migration=$root.'/candidate/app/Core/Migrations.php';
    $source=file_get_contents($migration);
    $source=str_replace('        return $definitions;', '        $definitions[\'3.57.0-core\']=KP_ROOT.\'/db/migrations/3.57.0-core.sql\';'."\n".'        return $definitions;',$source,$replaced);
    check12($replaced===1,'Migration fixture not inserted');file_put_contents($migration,$source);
    // A signed complete release must preserve the root front-controller files.
    $front=$root.'/candidate/.htaccess';
    $frontBytes=file_get_contents($front);
    if($frontBytes===false||!unlink($front))throw new RuntimeException('Cannot stage missing front-controller fixture.');
    deny12(fn()=>CoreRelease::build($root.'/candidate',$root.'/missing.zip',$from),'Incomplete release without .htaccess accepted');
    check12(!is_file($root.'/missing.zip'),'Incomplete release left an archive');
    file_put_contents($front,$frontBytes);
    CoreRelease::build($root.'/candidate',$root.'/release.zip',$from);
    $pair=sodium_crypto_sign_keypair();
    $public=base64_encode(sodium_crypto_sign_publickey($pair));
    $sig=base64_encode(sodium_crypto_sign_detached(file_get_contents($root.'/release.zip'),sodium_crypto_sign_secretkey($pair)));
    file_put_contents(Config::directory().'/core-release-public.key',$public);
    $up=new CoreUpdate($root.'/live');
    $badArchive=$root.'/tampered-release.zip';
    $bytes=file_get_contents($root.'/release.zip');
    $bytes[64]=chr(ord($bytes[64])^1);
    file_put_contents($badArchive,$bytes);
    deny12(fn()=>$up->prepare($badArchive,$sig,'tampered-release',$key),'Modified release bytes accepted');
    deny12(fn()=>CoreRelease::extract($root.'/release.zip',$sig,$public,$root.'/wrong-base','0.0.0'),'Wrong signed source version accepted');
    check12($up->status()['pending']===null&&!is_dir($root.'/wrong-base'),'Rejected release left update state');
    echo "PASS C01 signed release rejects missing front controller, tampered bytes and wrong base version\n";
    deny12(fn()=>$up->prepare($root.'/release.zip',base64_encode(random_bytes(64)),'bad-release',$key),'Invalid signature accepted');
    check12($up->status()['pending']===null,'Invalid signature left state');
    $up->prepare($root.'/release.zip',$sig,'pre-rollback',$key);
    deny12(fn()=>Maintenance::set(false),'Staged update permitted reopening');
    $up->deploy();
    check12($up->status()['current']===$to,'Source deployment failed');
    $up->rollback();
    check12(CoreRelease::inventory($root.'/live')===$inventory,'Rollback inventory differs');
    check12($up->status()['pending']===null&&Maintenance::enabled(),'Rollback state incorrect');
    $up->prepare($root.'/release.zip',$sig,'pre-update',$key);
    $up->deploy();
    $output=[];$exit=1;
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/live/bin/core-update.php').' finish 2>&1',$output,$exit);
    check12($exit===0,'New release finish: '.implode("\n",$output));
    check12($copy->one("SELECT version FROM schema_versions WHERE version='3.57.0-core'")!==null,'New migration not applied');
    check12($copy->one('SELECT COUNT(*) n FROM session12_release_fixture')!==null,'New schema unavailable');
    check12($up->status()['pending']===null&&$up->status()['current']===$to&&Maintenance::enabled(),'Finish state incorrect');
    check12($copy->one('SELECT COUNT(*) n FROM orders')['n']===$count,'Update lost order records');
    deny12(fn()=>$up->rollback(),'Rollback after schema migration accepted');
    Maintenance::set(false);$lock=Maintenance::enter();fclose($lock);
    echo "PASS session 12 signed release, rollback, migrated update, encrypted restore, integrity and maintenance\n";
}finally{
    putenv('KODPAZAR_STORAGE='.$storage);
    if($hubFixture!==null)clearHubBackupFixture($db,$hubFixture);
    (new SessionStore($db))->revokeToken($id,$token);
    if($archive!==null&&is_file($archive))unlink($archive);
    $db->execute('DROP DATABASE IF EXISTS '.$database);
    BackupFiles::clean($root);
    if(Maintenance::enabled())Maintenance::set(false);
}
