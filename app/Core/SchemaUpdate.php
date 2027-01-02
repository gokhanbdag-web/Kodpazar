<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** Upgrade installed, trusted source only. No network fetch or uploaded executable. */
final class SchemaUpdate
{
    public function run(string $backupKey=''): array
    {
        $lock=null;
        try{
            $lock=Maintenance::schemaUpdateLock();
            $config=Config::read();
            if(!$config)throw new \RuntimeException('Installation required.');
            $db=new Database($config);
            $db->boundSchemaLockWait();
            $migrations=new Migrations($db,$config['mode']);
            $pending=array_keys($migrations->pending());
            if(!$pending)return ['applied'=>[],'backup'=>null];
            if($backupKey==='')$backupKey=BackupKeyStore::getOrCreate();
            BackupCipher::validate($backupKey);
            $root=Config::directory();
            $name='schema-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(8));
            $marker=$root.'/schema-update-incomplete.flag';
            $file=fopen($marker,'xb');
            if(!$file)throw new \RuntimeException('Schema update marker unavailable.');
            try{
                chmod($marker,0600);
                $state=json_encode(['backup'=>$name.'.kpb','pending'=>$pending],JSON_THROW_ON_ERROR);
                if(fwrite($file,$state)!==strlen($state)||!fflush($file))throw new \RuntimeException('Schema update marker write failed.');
            }finally{fclose($file);}
            // Failure after marker creation deliberately leaves the installation blocked.
            $backup=(new InstallationBackup())->createPendingLocked($name,$backupKey);
            $done=$migrations->apply();
            if($done!==$pending||$migrations->pending())throw new \RuntimeException('Schema update incomplete.');
            (new BackupDatabase($db))->verifyReferences();
            (new ProviderObservationGuards($db))->verifyBackup();
            $db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(NULL,NULL,'system.schema_update',?)",[implode(',',$done)]);
            if(!unlink($marker))throw new \RuntimeException('Schema update marker could not be removed.');
            return ['applied'=>$done,'backup'=>basename($backup)];
        }finally{
            if(is_resource($lock))fclose($lock);
            if($backupKey!=='')sodium_memzero($backupKey);
        }
    }
}
