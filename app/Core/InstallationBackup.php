<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class InstallationBackup
{
    private static function stage(): string
    {
        $path=Config::directory().'/backup-stage-'.bin2hex(random_bytes(16));
        if(!mkdir($path,0700))throw new \RuntimeException('Backup staging failed.');
        return $path;
    }

    public function create(string $name,string $key): string
    {
        $lock=Maintenance::exclusive();
        try{return $this->createLocked($name,$key);}
        finally{fclose($lock);}
    }

    /** Internal to a CLI operation holding the exclusive maintenance lock. */
    public function createLocked(string $name,string $key): string
    {
        if(PHP_SAPI!=='cli'||!Maintenance::enabled())throw new \RuntimeException('Exclusive maintenance required.');
        return $this->archiveLocked($name,$key,false);
    }

    /** Used only by SchemaUpdate while holding the exclusive maintenance lock. */
    public function createPendingLocked(string $name,string $key): string
    {
        if(!is_file(Config::directory().'/schema-update-incomplete.flag'))throw new \RuntimeException('Schema update marker required.');
        return $this->archiveLocked($name,$key,true);
    }

    private function archiveLocked(string $name,string $key,bool $pendingSnapshot): string
    {
        if(!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$name))throw new \InvalidArgumentException('Invalid backup name.');
        $stage=null;$zip=null;
        try{
            BackupCipher::validate($key);
            $config=Config::read();if(!$config)throw new \RuntimeException('Not installed.');
            $db=new Database($config);
            if($pendingSnapshot)$db->boundSchemaLockWait();
            $pending=array_keys((new Migrations($db,$config['mode']))->pending());
            if(!$pendingSnapshot&&$pending)throw new \RuntimeException('Run migrations before creating backup.');
            if($pendingSnapshot){
                if(!$pending)throw new \RuntimeException('No pending schema to snapshot.');
                // Recovery uses the existing isolated account/session schema and fresh-target restore.
                $tables=array_map(static fn($row)=>array_values($row)[0],$db->all('SHOW TABLES'));
                if(array_diff(['schema_versions','account_identities','users','tenants','user_sessions','personnel_sessions','admin_sessions','password_resets','personnel_password_resets','staff_invitations'],$tables))throw new \RuntimeException('Legacy schema needs a separate operator backup.');
                (new BackupDatabase($db))->verifyReferences();
            }
            $root=Config::directory();$dir=$root.'/backups';
            if(is_link($dir)||!is_dir($dir)&&!mkdir($dir,0700))throw new \RuntimeException('Backup directory unavailable.');
            $target=$dir.'/'.$name.'.kpb';
            if(file_exists($target))throw new \RuntimeException('Backup already exists.');
            $stage=self::stage();$plain=$stage.'/archive.zip';$zip=new \ZipArchive();
            if($zip->open($plain,\ZipArchive::CREATE|\ZipArchive::EXCL)!==true)throw new \RuntimeException('Cannot create backup ZIP.');
            if(!$zip->addFromString('installation.json',json_encode(['format'=>$pendingSnapshot?3:2,'core_version'=>CoreVersion::current(),'mode'=>$config['mode'],'key'=>$config['key'],'packages_enabled'=>$config['packages_enabled']??true,'admin_login_path'=>$config['admin_login_path']??'/admin/login']+($pendingSnapshot?['pending'=>$pending]:[]),JSON_THROW_ON_ERROR)))throw new \RuntimeException('Backup metadata archive failed.');
            (new BackupDatabase($db))->dump($zip,$stage);
            BackupFiles::add($zip,$root);
            if(!$zip->close())throw new \RuntimeException('Cannot finalize backup ZIP.');
            $zip=null;chmod($plain,0600);
            BackupCipher::seal($plain,$target,$key);
            return $target;
        }finally{
            if($zip!==null)@$zip->close();
            if($stage!==null)BackupFiles::clean($stage);
            if($key!=='')sodium_memzero($key);
        }
    }

    private static function prepareCatalogProfileHistory(Database $db): void
    {
        if(!$db->one("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hub_catalog_selection_profiles'"))return;
        $db->pdo->exec("CREATE TABLE IF NOT EXISTS hub_catalog_selection_profile_events (
            owner_scope BIGINT UNSIGNED NOT NULL,
            profile_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            revision INT UNSIGNED NOT NULL,
            event_no INT UNSIGNED NOT NULL,
            event_type ENUM('created','cancelled','restore_quarantine') NOT NULL,
            content_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY(owner_scope,profile_key,revision,event_no),
            CONSTRAINT fk_hub_catalog_profile_event_version FOREIGN KEY(owner_scope,profile_key,revision)
                REFERENCES hub_catalog_selection_profiles(owner_scope,profile_key,revision)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->execute("INSERT IGNORE INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at)
            SELECT p.owner_scope,p.profile_key,p.revision,1,'created',SHA2(p.category_ids_json,256),p.created_at
            FROM hub_catalog_selection_profiles p");
    }

    private static function quarantineCatalogProfileHistory(Database $db): void
    {
        if(!$db->one("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hub_catalog_selection_profile_events'"))return;
        $rows=$db->all("SELECT p.owner_scope,p.profile_key,p.revision,p.category_ids_json,
                COALESCE((SELECT MAX(e.event_no) FROM hub_catalog_selection_profile_events e WHERE e.owner_scope=p.owner_scope AND e.profile_key=p.profile_key AND e.revision=p.revision),0) last_event_no
            FROM hub_catalog_selection_profiles p");
        foreach($rows as $row){
            $sequence=(int)$row['last_event_no']+1;
            if($sequence>2147483647)throw new \RuntimeException('Profile history sequence exhausted during restore.');
            $db->execute('INSERT INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())',
                [$row['owner_scope'],$row['profile_key'],$row['revision'],$sequence,'restore_quarantine',hash('sha256',$row['category_ids_json'])]);
        }
    }

    /** Restore only into a fresh database and a fresh private storage directory. */
    public function restore(string $archive,array $target,string $key): void
    {
        $lock=null;$stage=null;$zip=null;
        try{
            BackupCipher::validate($key);
            $lock=Maintenance::exclusive();
            $root=Config::directory();
            $allowed=['maintenance.flag','maintenance.lock'];
            foreach(new \FilesystemIterator($root,\FilesystemIterator::SKIP_DOTS) as $entry)
                if(!in_array($entry->getFilename(),$allowed,true))throw new \RuntimeException('Restore target private storage must be empty.');
            $target=array_intersect_key($target,array_flip(['host','port','database','username','password']));
            foreach(['host','database','username','password'] as $field)if(!isset($target[$field]))throw new \InvalidArgumentException('Missing target database configuration.');
            $db=new Database($target);
            if($db->all('SHOW FULL TABLES'))throw new \RuntimeException('Restore target database must be empty.');
            $stage=self::stage();$plain=$stage.'/archive.zip';
            BackupCipher::open($archive,$plain,$key);
            $zip=new \ZipArchive();
            if($zip->open($plain,\ZipArchive::RDONLY)!==true)throw new \RuntimeException('Invalid backup ZIP.');
            $meta=json_decode((string)$zip->getFromName('installation.json'),true,512,JSON_THROW_ON_ERROR);
            if(!in_array($meta['format']??null,[1,2,3],true))throw new \RuntimeException('Unsupported backup format.');
            if(in_array($meta['format'],[2,3],true)&&($meta['core_version']??null)!==CoreVersion::current())throw new \RuntimeException('Restore with the matching Core release.');
            Mode::validate($meta['mode']);
            if(!is_string($meta['key']??null)||strlen((string)base64_decode($meta['key'],true))!==32)throw new \RuntimeException('Invalid installation key.');
            $restoreMarker=$root.'/restore-incomplete.flag';
            if(file_put_contents($restoreMarker,'Restore in progress',LOCK_EX)===false)throw new \RuntimeException('Restore marker unavailable.');
            chmod($restoreMarker,0600);
            (new BackupDatabase($db))->restore($zip);
            BackupFiles::restore($zip,$root);
            $target['mode']=$meta['mode'];$target['key']=$meta['key'];
            if(Mode::saas($target)){$target['packages_enabled']=(bool)($meta['packages_enabled']??true);$target['admin_login_path']=\KodPazar\Http\AdminLoginPath::validate($meta['admin_login_path']??'/admin/login');}
            $pending=array_keys((new Migrations($db,$target['mode']))->pending());
            if($meta['format']===3){
                if(!$pending||$pending!==($meta['pending']??null))throw new \RuntimeException('Restore with the matching schema update source.');
            }elseif($pending)throw new \RuntimeException('Restore with the matching Core version before migration.');
            self::prepareCatalogProfileHistory($db);
            // A restored snapshot must not resurrect previously issued browser sessions, recovery links or cancelled category profiles.
            $db->transaction(function()use($db){
                self::quarantineCatalogProfileHistory($db);
                foreach(['user_sessions','personnel_sessions','admin_sessions'] as $table)$db->execute("UPDATE $table SET revoked_at=NOW() WHERE revoked_at IS NULL");
                foreach(['password_resets','personnel_password_resets'] as $table)$db->execute("DELETE FROM $table");
                $db->execute('UPDATE staff_invitations SET expires_at=NOW()');
                // Hub assertions/grants must never be resurrected by an older snapshot.
                // Keep ciphertext for recovery, but require explicit reauthorization and fresh credentials.
                foreach(['hub_event_outbox'=>"status='review',lease_token=NULL,lease_until=NULL",'hub_event_streams'=>'paused=1','hub_service_keys'=>'active=0','hub_delegations'=>'revoked=1','hub_vault_credentials'=>'active=0','hub_category_targets'=>'active=0,revision=revision+1','hub_projection_targets'=>'active=0','hub_catalog_receipts'=>'active=0','hub_stock_recovery_reviews'=>'active=0','hub_projection_categories'=>'active=0,revision=revision+1','hub_target_recovery_state'=>"state='quarantined',recovered_revision=NULL,recovered_at=NULL"] as $table=>$assignment){
                    if($db->one('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]))$db->execute("UPDATE $table SET $assignment");
                }
                // Restore must not re-offer an old source snapshot or free an unconfirmed remote hold.
                if($db->one("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hub_stock_cutoffs'")){
                    $db->execute('INSERT INTO hub_stock_cutoffs(tenant_id,pool_ref,cut_at) SELECT tenant_id,pool_ref,UTC_TIMESTAMP() FROM hub_stock_authorities WHERE 1=1 ON DUPLICATE KEY UPDATE cut_at=hub_stock_cutoffs.cut_at');
                }
            });
            Config::write($target);
            if(!unlink($restoreMarker))throw new \RuntimeException('Restore marker could not be cleared.');
        }finally{
            if($zip!==null)@$zip->close();
            if($stage!==null)BackupFiles::clean($stage);
            if(is_resource($lock))fclose($lock);
            if($key!=='')sodium_memzero($key);
        }
    }
}
