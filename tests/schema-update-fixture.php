<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
use KodPazar\Core\{Config,Maintenance,Migrations,SchemaUpdate,InstallationBackup,BackupCipher};
function schemaUpdateFixture(\KodPazar\Core\Database $db,array $config): void
{
    $updater=new SchemaUpdate();
    check($updater->run('')['applied']===[],'schema updater no-op does not require a backup key');
    $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
    check(\KodPazar\Http\SchemaUpdateController::authorized($token,$hash)&&!\KodPazar\Http\SchemaUpdateController::authorized(str_repeat('0',64),$hash)&&!\KodPazar\Http\SchemaUpdateController::authorized([$token],$hash),'separate schema operator credential rejects malformed and wrong values');
    $key=bin2hex(random_bytes(32));
    $root=Config::directory();$marker=$root.'/schema-update-incomplete.flag';
    check(BackupCipher::validate($key)===null,'backup key validation does not derive key material');
    try{BackupCipher::validate('invalid');$rejected=false;}catch(InvalidArgumentException $e){$rejected=true;}
    check($rejected,'backup key validation rejects malformed input before file operations');

    $roundSource=$root.'/cipher-source-'.bin2hex(random_bytes(6)).'.txt';
    $roundArchive=$root.'/cipher-archive-'.bin2hex(random_bytes(6)).'.kpb';
    $roundPlain=$root.'/cipher-plain-'.bin2hex(random_bytes(6)).'.txt';
    $existingSeal=$root.'/cipher-existing-seal-'.bin2hex(random_bytes(6)).'.kpb';
    $existingOpen=$root.'/cipher-existing-open-'.bin2hex(random_bytes(6)).'.txt';
    $sentinel='preserve-existing-destination';
    $roundText='backup cipher round trip with private key handling';
    file_put_contents($roundSource,$roundText);
    file_put_contents($existingSeal,$sentinel);
    try{BackupCipher::seal($roundSource,$existingSeal,$key);$rejected=false;}catch(RuntimeException $e){$rejected=true;}
    check($rejected&&file_get_contents($existingSeal)===$sentinel,'backup seal refuses an existing destination without truncating it');
    BackupCipher::seal($roundSource,$roundArchive,$key);
    check((fileperms($roundArchive)&0777)===0600,'backup seal creates an owner-only encrypted archive');
    file_put_contents($existingOpen,$sentinel);
    try{BackupCipher::open($roundArchive,$existingOpen,$key);$rejected=false;}catch(RuntimeException $e){$rejected=true;}
    check($rejected&&file_get_contents($existingOpen)===$sentinel,'backup open refuses an existing destination without truncating it');
    BackupCipher::open($roundArchive,$roundPlain,$key);
    check(file_get_contents($roundPlain)===$roundText&&(fileperms($roundPlain)&0777)===0600,'backup open restores exact bytes into an owner-only file');
    $badArchive=$root.'/cipher-invalid-'.bin2hex(random_bytes(6)).'.kpb';
    $failedPlain=$root.'/cipher-failed-open-'.bin2hex(random_bytes(6)).'.txt';
    file_put_contents($badArchive,'not-an-authenticated-backup');
    try{BackupCipher::open($badArchive,$failedPlain,$key);$rejected=false;}catch(RuntimeException $e){$rejected=true;}
    check($rejected&&!file_exists($failedPlain),'failed backup authentication removes its partial plaintext destination');
    foreach([$roundSource,$roundArchive,$roundPlain,$existingSeal,$existingOpen,$badArchive] as $temporary){if(is_file($temporary))unlink($temporary);}
    // Fresh disposable fixture: reconstruct the schema just before the final real DDL + sentinel.
    $db->pdo->exec('DROP TABLE global_catalog_mapping_history');
    $db->execute("DELETE FROM schema_versions WHERE version IN ('3.82.0-core','3.83.0-core')");
    $expected=['3.82.0-core','3.83.0-core'];
    $migrations=new Migrations($db,$config['mode']);
    $before=$db->one('SELECT COUNT(*) n FROM account_identities')['n'];
    try{$updater->run('invalid');$rejected=false;}catch(Throwable $e){$rejected=true;}
    check($rejected&&!is_file($marker)&&isset($migrations->pending()['3.83.0-core']),'invalid backup key cannot change pending schema');
    $shared=Maintenance::enter();
    try{try{$updater->run($key);$rejected=false;}catch(Throwable $e){$rejected=true;}
        check($rejected&&!is_file($marker),'schema updater rejects active shared request');
    }finally{fclose($shared);}
    // Unsupported backup content must prevent DDL and leave the durable recovery gate.
    $db->pdo->exec('CREATE VIEW kp_schema_backup_failure AS SELECT 1 AS n');
    try{
        $automatic=new \KodPazar\Core\AutomaticSchemaUpdate();
        try{$automatic->run();$rejected=false;}catch(Throwable $e){$rejected=true;}
        check($rejected&&is_file($marker)&&array_keys($migrations->pending())===$expected,'automatic backup failure leaves pending schema untouched and maintenance active');
        try{Maintenance::set(false);$rejected=false;}catch(Throwable $e){$rejected=true;}
        check($rejected,'failed backup cannot reopen maintenance');
    }finally{
        $db->pdo->exec('DROP VIEW kp_schema_backup_failure');
        // Disposable test only: no DDL ran; production operators must inspect and recover.
        if(is_file($marker))unlink($marker);
    }
    $result=$updater->run($key);
    $archive=$root.'/backups/'.$result['backup'];
    check($result['applied']===$expected&&is_file($archive)&&!is_file($marker)&&!$migrations->pending(),'pending migration backed up and applied exactly once');
    check((fileperms($archive)&0777)===0600,'schema update archive has owner-only permissions');
    check($db->one("SHOW TABLES LIKE 'global_catalog_mapping_history'")!==null,'schema updater executes actual migration DDL');
    check($db->one('SELECT COUNT(*) n FROM account_identities')['n']===$before&&$updater->run($key)['applied']===[],'schema update preserves accounts and is idempotent');
    check((int)$db->one("SELECT COUNT(*) n FROM audit_log WHERE action='system.schema_update'")['n']===1,'schema update audited once');
    $plain=$root.'/schema-fixture-'.bin2hex(random_bytes(8)).'.zip';
    BackupCipher::open($archive,$plain,$key);
    check((fileperms($plain)&0777)===0600,'schema restore plaintext is owner-only');
    $zip=new ZipArchive();
    try{
        check($zip->open($plain,ZipArchive::RDONLY)===true,'schema snapshot decrypts');
        $meta=json_decode($zip->getFromName('installation.json'),true,512,JSON_THROW_ON_ERROR);
        check($meta['format']===3&&$meta['pending']===$expected&&$meta['mode']===$config['mode'],'snapshot records exact pending migration and mode');
    }finally{$zip->close();unlink($plain);}
    $restoreDb='kp_schema_restore_'.bin2hex(random_bytes(5));
    $restoreRoot=$root.'-schema-restore-'.bin2hex(random_bytes(5));
    $db->pdo->exec('CREATE DATABASE '.$restoreDb.' CHARACTER SET utf8mb4');
    $restoreConfig=$config;$restoreConfig['database']=$restoreDb;
    putenv('KODPAZAR_STORAGE='.$restoreRoot);
    try{
        Maintenance::set(true);
        (new InstallationBackup())->restore($archive,$restoreConfig,$key);
        $restoredConfig=Config::read();
        $restored=new \KodPazar\Core\Database($restoredConfig);
        $restoredMigrations=new Migrations($restored,$restoredConfig['mode']);
        check(array_keys($restoredMigrations->pending())===$expected&&Maintenance::enabled(),'pre-schema snapshot restores the old schema into isolated maintenance');
        check($restored->one('SELECT COUNT(*) n FROM account_identities')['n']===$before&&!$restored->one("SHOW TABLES LIKE 'global_catalog_mapping_history'"),'pre-schema snapshot preserves rows without inventing new DDL');
        check($updater->run($key)['applied']===$expected&&Maintenance::enabled()&&!$restoredMigrations->pending(),'restored schema upgrades without clearing manual maintenance');
        check($restored->one("SHOW TABLES LIKE 'global_catalog_mapping_history'")!==null,'restored schema has actual migration table');
        unset($restoredMigrations,$restored);
    }finally{
        putenv('KODPAZAR_STORAGE='.$root);
        \KodPazar\Core\BackupFiles::clean($restoreRoot);
        $db->pdo->exec('DROP DATABASE '.$restoreDb);
        unlink($archive);
    }
    // Recreate a pending release and prove first-request auto migration creates its own private key.
    $db->pdo->exec('DROP TABLE global_catalog_mapping_history');
    $db->execute("DELETE FROM schema_versions WHERE version IN ('3.82.0-core','3.83.0-core')");
    $keyPath=\KodPazar\Core\BackupKeyStore::path();
    if(is_file($keyPath)&&!unlink($keyPath))throw new RuntimeException('Cannot reset automatic key fixture');
    check(!file_exists($keyPath),'automatic migration fixture starts without a pre-provisioned backup key');
    $documentRoot=realpath($_SERVER['DOCUMENT_ROOT']??'')?:realpath(KP_ROOT);
    check($root!==$documentRoot&&!str_starts_with($root,rtrim((string)$documentRoot,'/').'/'),'automatic backup key storage is outside the web root');
    $automatic=new \KodPazar\Core\AutomaticSchemaUpdate();
    $automatic->run();
    $autoKey=(string)file_get_contents($keyPath);
    check(strlen($autoKey)===64&&!is_link($keyPath)&&(fileperms($keyPath)&0777)===0600&&(fileperms($root)&0777)===0700,'first automatic migration generates and stores its own private backup key');
    $automaticArchives=glob($root.'/backups/schema-*.kpb')?:[];
    check(!$migrations->pending()&&$db->one("SHOW TABLES LIKE 'global_catalog_mapping_history'")!==null&&count($automaticArchives)>=1,'first trusted application request applies pending schema and creates encrypted snapshot');
    $autoAudit=(int)$db->one("SELECT COUNT(*) n FROM audit_log WHERE action='system.schema_update'")['n'];
    $autoArchiveCount=count($automaticArchives);
    $autoPlain=$root.'/schema-auto-fixture-'.bin2hex(random_bytes(8)).'.zip';
    \KodPazar\Core\BackupCipher::open($automaticArchives[count($automaticArchives)-1],$autoPlain,$autoKey);
    check((fileperms($automaticArchives[count($automaticArchives)-1])&0777)===0600&&(fileperms($autoPlain)&0777)===0600,'automatic encrypted and restored files are owner-only');
    $autoZip=new ZipArchive();
    try{
        check($autoZip->open($autoPlain,ZipArchive::RDONLY)===true,'automatic snapshot decrypts with generated key');
        check($autoZip->locateName('private/backup.key')===false,'backup key is excluded from encrypted archive');
    }finally{$autoZip->close();unlink($autoPlain);}
    $automatic->run();
    check((int)$db->one("SELECT COUNT(*) n FROM audit_log WHERE action='system.schema_update'")['n']===$autoAudit&&count(glob($root.'/backups/schema-*.kpb')?:[])===$autoArchiveCount,'automatic schema update is idempotent after successful release');
    $stamp=json_decode((string)file_get_contents($root.'/schema-auto-checked.json'),true,32,JSON_THROW_ON_ERROR);
    check(($stamp['mode']??null)===$config['mode']&&($stamp['version']??null)===\KodPazar\Core\CoreVersion::current(),'automatic schema check is version and install-mode scoped');
    file_put_contents($marker,'fixture incomplete');
    try{
        try{Maintenance::enter();$rejected=false;}catch(Throwable $e){$rejected=true;}
        check($rejected&&Maintenance::enabled(),'incomplete schema update blocks traffic');
        try{Maintenance::set(false);$rejected=false;}catch(Throwable $e){$rejected=true;}
        check($rejected,'incomplete schema update cannot be reopened');
        try{$updater->run($key);$rejected=false;}catch(Throwable $e){$rejected=true;}
        check($rejected,'incomplete schema update cannot silently restart');
    }finally{unlink($marker);}
}
