<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class CoreUpdate
{
    private string $root;
    public function __construct(?string $root=null){$this->root=$root??KP_ROOT;}

    private function statePath(): string{return Config::directory().'/core-update-incomplete.flag';}
    private function stage(): string{return Config::directory().'/core-update-stage';}

    private function save(array $state): void
    {
        $temp=tempnam(Config::directory(),'core-state-');
        if($temp===false)throw new \RuntimeException('Core update state unavailable.');
        try{
            chmod($temp,0600);
            $bytes=json_encode($state,JSON_THROW_ON_ERROR);
            if(file_put_contents($temp,$bytes)!==strlen($bytes)||!rename($temp,$this->statePath()))throw new \RuntimeException('Core update state write failed.');
        }finally{if(is_file($temp))unlink($temp);}
    }

    private function state(): array
    {
        if(!is_file($this->statePath()))throw new \RuntimeException('No pending Core update.');
        return json_decode((string)file_get_contents($this->statePath()),true,32,JSON_THROW_ON_ERROR);
    }

    public function status(): array
    {
        $state=is_file($this->statePath())?$this->state():null;
        return ['current'=>CoreVersion::current($this->root),'pending'=>$state===null?null:array_intersect_key($state,array_flip(['from','version','phase','backup'])),'maintenance'=>Maintenance::enabled()];
    }

    public function prepare(string $archive,string $signature,string $backup,string $backupKey): array
    {
        $lock=Maintenance::exclusive();$stage=$this->stage();$created=false;
        try{
            if(is_file($this->statePath())||file_exists($stage))throw new \RuntimeException('Core update already staged or requires recovery.');
            $config=Config::read();
            if(!$config)throw new \RuntimeException('Installation required.');
            $db=new Database($config);
            if((new Migrations($db,$config['mode']))->pending())throw new \RuntimeException('Current schema is not ready.');
            $keyPath=Config::directory().'/core-release-public.key';
            if(!is_file($keyPath)||is_link($keyPath))throw new \RuntimeException('Separate Core release verification key required.');
            if(!mkdir($stage,0700))throw new \RuntimeException('Core staging unavailable.');
            $created=true;
            $from=CoreVersion::current($this->root);
            $manifest=CoreRelease::extract($archive,$signature,(string)file_get_contents($keyPath),$stage.'/new',$from);
            $old=CoreRelease::inventory($this->root);
            CoreReleaseFiles::snapshot($this->root,$stage.'/old',$old);
            $path=(new InstallationBackup())->createLocked($backup,$backupKey);
            $state=['from'=>$from,'version'=>$manifest['version'],'phase'=>'prepared','backup'=>basename($path),'old'=>$old,'new'=>$manifest['files'],'schema'=>array_column($db->all('SELECT version FROM schema_versions ORDER BY version'),'version')];
            $this->save($state);
            return $this->status();
        }catch(\Throwable $e){if($created&&!is_file($this->statePath()))BackupFiles::clean($stage);throw $e;}
        finally{fclose($lock);}
    }

    public function deploy(): void
    {
        $lock=Maintenance::exclusive();
        try{
            $state=$this->state();
            if(!in_array($state['phase'],['prepared','deploying','deployed'],true))throw new \RuntimeException('Core update requires recovery.');
            $state['phase']='deploying';$this->save($state);
            CoreReleaseFiles::replace($this->root,$this->stage().'/new',$state['new'],$state['old']);
            $state['phase']='deployed';$this->save($state);
        }finally{fclose($lock);}
    }

    /** Run in a new CLI process after deployment so the new migration definitions are loaded. */
    public function finish(): void
    {
        $lock=Maintenance::exclusive();
        try{
            $state=$this->state();
            if(!in_array($state['phase'],['deployed','migrating'],true)||CoreVersion::current($this->root)!==$state['version']||CoreRelease::inventory($this->root)!==$state['new'])throw new \RuntimeException('Deployed release verification failed.');
            $config=Config::read();$db=new Database($config);
            $state['phase']='migrating';$this->save($state);
            (new Migrations($db,$config['mode']))->apply();
            (new BackupDatabase($db))->verifyReferences();
            $db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(NULL,NULL,'system.core_update',?)",[$state['from'].' -> '.$state['version']]);
            if(!unlink($this->statePath()))throw new \RuntimeException('Update marker unavailable.');
            BackupFiles::clean($this->stage());
        }finally{fclose($lock);}
    }

    /** Roll back source only before any schema migration; after migration restore a fresh installation. */
    public function rollback(): void
    {
        $lock=Maintenance::exclusive();
        try{
            $state=$this->state();
            if(!in_array($state['phase'],['prepared','deploying','deployed','rolling-back'],true))throw new \RuntimeException('Schema migration started; use the encrypted backup on a fresh target.');
            $db=new Database(Config::read());
            if(array_column($db->all('SELECT version FROM schema_versions ORDER BY version'),'version')!==$state['schema'])throw new \RuntimeException('Schema changed; restore the backup instead.');
            $state['phase']='rolling-back';$this->save($state);
            CoreReleaseFiles::replace($this->root,$this->stage().'/old',$state['old'],$state['new']);
            if(!unlink($this->statePath()))throw new \RuntimeException('Update marker unavailable.');
            BackupFiles::clean($this->stage());
        }finally{fclose($lock);}
    }
}
