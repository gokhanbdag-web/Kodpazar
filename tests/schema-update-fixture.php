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
    // Last migration is a no-DDL sentinel; remove only its ledger entry from this disposable fixture.
    $db->execute("DELETE FROM schema_versions WHERE version='3.83.0-core'");
    $migrations=new Migrations($db,$config['mode']);
    $before=$db->one('SELECT COUNT(*) n FROM account_identities')['n'];
    try{$updater->run('invalid');$rejected=false;}catch(Throwable $e){$rejected=true;}
    check($rejected&&!is_file($marker)&&isset($migrations->pending()['3.83.0-core']),'invalid backup key cannot change pending schema');
    $shared=Maintenance::enter();
    try{try{$updater->run($key);$rejected=false;}catch(Throwable $e){$rejected=true;}
        check($rejected&&!is_file($marker),'schema updater rejects active shared request');
    }finally{fclose($shared);}
    $result=$updater->run($key);
    $archive=$root.'/backups/'.$result['backup'];
    check($result['applied']===['3.83.0-core']&&is_file($archive)&&!is_file($marker)&&!$migrations->pending(),'pending migration backed up and applied exactly once');
    check($db->one('SELECT COUNT(*) n FROM account_identities')['n']===$before&&$updater->run($key)['applied']===[],'schema update preserves accounts and is idempotent');
    check((int)$db->one("SELECT COUNT(*) n FROM audit_log WHERE action='system.schema_update'")['n']===1,'schema update audited once');
    $plain=$root.'/schema-fixture-'.bin2hex(random_bytes(8)).'.zip';
    BackupCipher::open($archive,$plain,$key);
    $zip=new ZipArchive();
    try{
        check($zip->open($plain,ZipArchive::RDONLY)===true,'schema snapshot decrypts');
        $meta=json_decode($zip->getFromName('installation.json'),true,512,JSON_THROW_ON_ERROR);
        check($meta['format']===3&&$meta['pending']===['3.83.0-core']&&$meta['mode']===$config['mode'],'snapshot records exact pending migration and mode');
    }finally{$zip->close();unlink($plain);unlink($archive);}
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
