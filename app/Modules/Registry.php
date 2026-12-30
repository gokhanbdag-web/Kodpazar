<?php
declare(strict_types=1);
namespace KodPazar\Modules;
use KodPazar\Core\{Database,Mode,HttpError,Security};
final class Registry {
    private Database $db; private array $config;
    public function __construct(Database $db,array $config) {$this->db=$db;$this->config=$config;}
    public function available(int $tenant,bool $activeOnly=true): array {
        $sql='SELECT m.*,COALESCE(tm.active,0) AS tenant_active FROM modules m LEFT JOIN tenant_modules tm ON tm.module_id=m.id AND tm.tenant_id=?';$params=[$tenant];
        if(Mode::packages($this->config)) {$sql.=' JOIN plan_modules pm ON pm.module_id=m.id JOIN plans p ON p.id=pm.plan_id AND p.active=1 JOIN subscriptions s ON s.plan_id=p.id AND s.tenant_id=? AND s.status IN (\'active\',\'trial\') AND (s.ends_at IS NULL OR s.ends_at>NOW())';$params[]=$tenant;}
        $sql.=' WHERE m.installed=1 AND m.active=1'; if($activeOnly) $sql.=' AND tm.active=1';
        $rows=$this->db->all($sql.' ORDER BY m.type,m.name',$params);
        return $activeOnly?Dependencies::filter($rows):$rows;
    }
    /** Lock the entitlement rows for the target and its dependencies until dispatch returns. */
    public function lockEntitlements(int $tenant,string $id): void {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Entitlement lock requires transaction.');
        $seen=[];
        $visit=function(string $module)use(&$visit,&$seen,$tenant){
            if(isset($seen[$module]))return;
            $seen[$module]=true;
            $row=$this->db->one('SELECT manifest FROM modules WHERE id=? AND active=1 AND installed=1 FOR SHARE',[$module]);
            if(!$row||!$this->db->one('SELECT module_id FROM tenant_modules WHERE tenant_id=? AND module_id=? AND active=1 FOR SHARE',[$tenant,$module]))throw new HttpError(403,'Modül yetkisi değişti.');
            if(Mode::packages($this->config)){
                $grant=$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id AND p.active=1 JOIN plan_modules pm ON pm.plan_id=p.id AND pm.module_id=? WHERE s.tenant_id=? AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW()) FOR SHARE",[$module,$tenant]);
                if(!$grant)throw new HttpError(403,'Paket yetkisi değişti.');
            }
            foreach(array_keys(json_decode($row['manifest'],true,512,JSON_THROW_ON_ERROR)['dependencies']??[]) as $dependency)$visit($dependency);
        };
        $visit($id);
        $this->require($tenant,$id);
    }

    public function require(int $tenant,string $id): array {foreach($this->available($tenant) as $m) if($m['id']===$id) return $m;throw new HttpError(404,'Entegrasyon bulunamadı.');}
    public function toggle(int $tenant,string $id,bool $active): void {
        foreach($this->available($tenant,false) as $m) if($m['id']===$id) {
            $this->db->transaction(function()use($tenant,$id,$active){
                $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
                if($active){
                    $rows=$this->available($tenant);
                    $candidate=null;
                    foreach($this->available($tenant,false) as $m)if($m['id']===$id)$candidate=$m;
                    if(!$candidate||!in_array($id,array_column(Dependencies::filter(array_merge($rows,[$candidate])),'id'),true))throw new HttpError(409,'Önce gerekli modülleri etkinleştirin.');
                }else{
                    foreach($this->available($tenant) as $m){
                        $manifest=json_decode($m['manifest'],true);
                        if(isset($manifest['dependencies'][$id]))throw new HttpError(409,'Önce bağımlı modülü pasifleştirin.');
                    }
                }
                $this->db->execute('INSERT INTO tenant_modules(tenant_id,module_id,active) VALUES(?,?,?) ON DUPLICATE KEY UPDATE active=VALUES(active)',[$tenant,$id,(int)$active]);
                if($active)(new \KodPazar\Domain\SyncQueue($this->db))->resyncModule($tenant,$id);
            });
            return;
        }
        throw new HttpError(404,'Modül kullanılamıyor.');
    }
    public function connections(int $tenant,?string $type=null): array {
        $modules=$this->available($tenant); $out=[];
        $eligible=[];
        foreach($modules as $m)if($type===null||$type===$m['type']){
            $manifest=json_decode($m['manifest'],true,512,JSON_THROW_ON_ERROR);
            if(!is_array($manifest['capabilities']??null))continue;
            $eligible[$m['id']]=['module_name'=>$m['name'],'capabilities'=>$manifest['capabilities']];
        }
        if(!$eligible)return [];
        $marks=implode(',',array_fill(0,count($eligible),'?'));
        $rows=$this->db->all("SELECT id,module_id,name,active FROM connections WHERE tenant_id=? AND active=1 AND module_id IN ($marks) AND NOT EXISTS (SELECT 1 FROM hub_connection_bindings h WHERE h.connection_id=connections.id) ORDER BY module_id,id",[$tenant,...array_keys($eligible)]);
        $grouped=[];foreach($rows as $c)$grouped[$c['module_id']][]=$c;
        foreach($eligible as $module=>$metadata)foreach($grouped[$module]??[] as $c)$out[]=$c+$metadata;
        return $out;
    }
    public function addConnection(int $tenant,string $id,string $name,array $fields,?int $actor=null): void {
        $m=$this->require($tenant,$id);$manifest=json_decode($m['manifest'],true);$values=[];
        foreach($manifest['fields'] as $key=>$field) {$v=trim((string)($fields[$key]??'')); if(($field['required']??true)&&$v==='') throw new \InvalidArgumentException('Eksik alan: '.$field['label']); $values[$key]=$v;}
        if(trim($name)===''||strlen($name)>180) throw new \InvalidArgumentException('Hesap adı zorunlu.');
        $this->db->transaction(function()use($tenant,$id,$name,$values,$actor,$manifest){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->lockEntitlements($tenant,$id);
            if(!AuthorizedDispatch::sameManifest(json_decode($this->require($tenant,$id)['manifest'],true,512,JSON_THROW_ON_ERROR),$manifest))throw new HttpError(409,'Modül değişti; işlemi yeniden başlatın.');
            if(Mode::packages($this->config)) { $limit=$this->db->one('SELECT p.connection_limit FROM plans p JOIN subscriptions s ON s.plan_id=p.id WHERE s.tenant_id=?',[$tenant]);$count=$this->db->one('SELECT COUNT(*) n FROM connections WHERE tenant_id=? AND active=1',[$tenant]);if(!$limit||($limit['connection_limit']!==null&&(int)$count['n']>=(int)$limit['connection_limit'])) throw new HttpError(403,'Mağaza bağlantısı limitine ulaşıldı.'); }
            $this->db->execute('INSERT INTO connections(tenant_id,module_id,name,credentials) VALUES(?,?,?,?)',[$tenant,$id,$name,Security::encrypt(json_encode($values,JSON_THROW_ON_ERROR),$this->config['key'])]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'connection',$this->db->id(),[],['active'=>1,'module_id'=>$id,'name'=>$name,'credentials'=>'configured']);
        });
    }
}
