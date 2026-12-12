<?php
declare(strict_types=1);
namespace KodPazar\Modules;
use KodPazar\Core\{Config,Database};
final class PackageManager {
    private Database $db;
    public function __construct(Database $db) {$this->db=$db;}
    public static function location(string $id,string $version): string {return Config::directory().'/modules/'.$id.'/'.$version;}
    public function install(string $archive,string $signature): array {
        $publicKey=trim((string)@file_get_contents(Config::directory().'/module-public.key'));
        $key=base64_decode($publicKey,true); $sig=base64_decode(trim($signature),true);
        if($key===false||strlen($key)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||$sig===false||strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES) throw new \RuntimeException('Güvenilir modül anahtarı veya paket imzası eksik.');
        if(!is_file($archive)||filesize($archive)>20*1024*1024) throw new \RuntimeException('Paket boyutu geçersiz.');
        if(!sodium_crypto_sign_verify_detached($sig,(string)file_get_contents($archive),$key)) throw new \RuntimeException('Paket imzası geçersiz.');
        $zip=new \ZipArchive(); if($zip->open($archive)!==true) throw new \RuntimeException('ZIP açılamadı.');
        $stage=null;
        try { $lock=self::lifecycleLock(); }
        catch(\Throwable $e){$zip->close();throw $e;}
        try {
            $stage=Config::directory().'/stage-'.bin2hex(random_bytes(12));
            if(!mkdir($stage,0700))throw new \RuntimeException('Modül hazırlık dizini oluşturulamadı.');
            if($zip->numFiles>500) throw new \RuntimeException('Çok fazla paket dosyası.');
            $raw=$zip->getFromName('manifest.json',262145); if($raw===false||strlen($raw)>262144) throw new \RuntimeException('Manifest eksik veya çok büyük.');
            $m=Manifest::validate(json_decode($raw,true,512,JSON_THROW_ON_ERROR));
            Dependencies::candidate($this->db,$m);
            $total=0;$paths=[];
            for($i=0;$i<$zip->numFiles;$i++) {
                $s=$zip->statIndex($i); $name=$s['name']; $total+=$s['size'];
                if(!Manifest::safePath($name)||isset($paths[$name])||$total>50*1024*1024) throw new \RuntimeException('Güvensiz paket içeriği.');
                $paths[$name]=true; $ops=0;$attr=0; $zip->getExternalAttributesIndex($i,$ops,$attr);
                if((($attr>>16)&0170000)===0120000) throw new \RuntimeException('Sembolik bağlantı yasak.');
                if(str_ends_with($name,'/')) continue;
                $target=$stage.'/'.$name; if(!is_dir(dirname($target))) mkdir(dirname($target),0700,true);
                $bytes=$zip->getFromIndex($i); if($bytes===false||file_put_contents($target,$bytes)===false) throw new \RuntimeException('Paket açılamadı.'); chmod($target,0600);
            }
            if(!is_file($stage.'/adapter.php')) throw new \RuntimeException('Modül giriş dosyası yok.');
            $old=$this->db->one('SELECT * FROM modules WHERE id=?',[$m['id']]);
            if($old && (int)$old['active']) throw new \RuntimeException('Güncellemeden önce modülü pasifleştirin.');
            if($old && $old['type']!==$m['type']) throw new \RuntimeException('Modül türü değiştirilemez.');
            if($old && (int)$old['installed'] && version_compare($m['version'],$old['version'],'<=')) throw new \RuntimeException('Yeni bir sürüm yükleyin.');
            $target=self::location($m['id'],$m['version']); if(is_dir($target)) throw new \RuntimeException('Bu paket sürümü depoda mevcut.');
            if(!is_dir(dirname($target))) mkdir(dirname($target),0700,true);
            if(!rename($stage,$target)) throw new \RuntimeException('Modül taşınamadı.');
            try {
                $this->db->transaction(function()use($old,$m,$target){
                    if($old&&(int)$old['installed']){
                        $this->db->execute('INSERT IGNORE INTO module_versions(module_id,version,manifest) VALUES(?,?,?)',[$old['id'],$old['version'],$old['manifest']]);
                    }
                    $manifest=json_encode($m,JSON_THROW_ON_ERROR);
                    $this->db->execute('INSERT INTO modules(id,name,type,version,manifest,installed,active) VALUES(?,?,?,?,?,1,0) ON DUPLICATE KEY UPDATE name=VALUES(name),version=VALUES(version),manifest=VALUES(manifest),installed=1,active=0',[$m['id'],$m['name'],$m['type'],$m['version'],$manifest]);
                    ModuleState::migrate($this->db,$m,$target);
                    $this->db->execute('INSERT INTO module_versions(module_id,version,manifest) VALUES(?,?,?)',[$m['id'],$m['version'],$manifest]);
                });
            }
            catch(\Throwable $e){self::removeTree($target);throw $e;}
            return $m;
        } finally { $zip->close(); if($stage!==null&&is_dir($stage)) self::removeTree($stage); flock($lock,LOCK_UN); fclose($lock); }
    }
    private static function lifecycleLock() {
        $lock=fopen(Config::directory().'/modules.lock','c');
        if(!$lock)throw new \RuntimeException('Modül kilidi açılamadı.');
        if(!flock($lock,LOCK_EX|LOCK_NB)){
            fclose($lock);throw new \RuntimeException('Başka bir modül yönetim işlemi devam ediyor.');
        }
        return $lock;
    }
    public function change(string $id,string $action,?string $version=null): void {
        $lock=self::lifecycleLock();
        try{$this->changeLocked($id,$action,$version);}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    private function changeLocked(string $id,string $action,?string $version): void {
        $m=$this->db->one('SELECT * FROM modules WHERE id=? AND installed=1',[$id]); if(!$m) throw new \RuntimeException('Modül bulunamadı.');
        if($action==='activate'){Dependencies::candidate($this->db,Manifest::validate(json_decode($m['manifest'],true,512,JSON_THROW_ON_ERROR)),true);$this->db->execute('UPDATE modules SET active=1 WHERE id=?',[$id]);}
        elseif($action==='deactivate'){Dependencies::preventRemoval($this->db,$id,true);$this->db->execute('UPDATE modules SET active=0 WHERE id=?',[$id]);}
        elseif($action==='rollback') {
            if((int)$m['active']) throw new \RuntimeException('Önce modülü pasifleştirin.');
            $saved=$this->db->one('SELECT manifest FROM module_versions WHERE module_id=? AND version=?',[$id,$version]);
            if(!$saved||$version===$m['version']||!is_file(self::location($id,(string)$version).'/adapter.php'))throw new \RuntimeException('Modül sürümü bulunamadı.');
            $manifest=Manifest::validate(json_decode($saved['manifest'],true,512,JSON_THROW_ON_ERROR));
            if($manifest['id']!==$id||$manifest['type']!==$m['type']||$manifest['version']!==$version)throw new \RuntimeException('Sürüm kaydı uyumsuz.');
            Dependencies::candidate($this->db,$manifest);
            $this->db->transaction(function()use($manifest,$version,$saved,$id){
                ModuleState::migrate($this->db,$manifest,self::location($id,$version));
                $this->db->execute('UPDATE modules SET version=?,name=?,manifest=? WHERE id=? AND active=0',[$version,$manifest['name'],$saved['manifest'],$id]);
            });
        }
        elseif($action==='uninstall') {
            if((int)$m['active']) throw new \RuntimeException('Önce modülü pasifleştirin.');
            Dependencies::preventRemoval($this->db,$id,false);
            $this->db->transaction(function()use($id){
                $this->db->execute('UPDATE modules SET installed=0,active=0 WHERE id=?',[$id]);
                $this->db->execute('UPDATE tenant_modules SET active=0 WHERE module_id=?',[$id]);
                $this->db->execute('DELETE FROM module_versions WHERE module_id=?',[$id]);
            });
            self::removeTree(dirname(self::location($id,$m['version'])));
        } else throw new \InvalidArgumentException('Geçersiz işlem.');
    }
    public function versions(string $id): array {
        return $this->db->all('SELECT version FROM module_versions WHERE module_id=? ORDER BY installed_at DESC,version DESC',[$id]);
    }
    private static function removeTree(string $dir): void {
        if(!is_dir($dir)) return;
        $iter=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($iter as $entry) {if($entry->isDir()&&!$entry->isLink()) rmdir($entry->getPathname()); else unlink($entry->getPathname());} rmdir($dir);
    }
}
