<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,Mode,HttpError,Security};

final class ConnectionSettings
{
    public function __construct(private Database $db,private array $config,private Registry $registry) {}

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all('SELECT id,name,active FROM connections WHERE tenant_id=? AND module_id=? AND NOT EXISTS (SELECT 1 FROM hub_connection_bindings h WHERE h.connection_id=connections.id) ORDER BY id',[$tenant,$module]);
    }

    public function update(int $tenant,string $module,int $id,string $name,array $fields,?int $actor=null): void
    {
        $manifest=json_decode($this->registry->require($tenant,$module)['manifest'],true,512,JSON_THROW_ON_ERROR);
        $name=trim($name);
        if($name===''||strlen($name)>180)throw new \InvalidArgumentException('Hesap adı zorunlu.');
        $this->db->transaction(function()use($tenant,$module,$id,$name,$fields,$manifest,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->registry->lockEntitlements($tenant,$module);
            if(!AuthorizedDispatch::sameManifest(json_decode($this->registry->require($tenant,$module)['manifest'],true,512,JSON_THROW_ON_ERROR),$manifest))throw new HttpError(409,'Modül değişti; işlemi yeniden başlatın.');
            $row=$this->db->one('SELECT name,credentials FROM connections WHERE tenant_id=? AND module_id=? AND id=? FOR UPDATE',[$tenant,$module,$id]);
            if(!$row||$this->db->one('SELECT connection_id FROM hub_connection_bindings WHERE connection_id=? FOR SHARE',[$id]))throw new HttpError(404,'Bağlantı bulunamadı.');
            $old=json_decode(Security::decrypt($row['credentials'],$this->config['key']),true,512,JSON_THROW_ON_ERROR);
            $values=[];
            foreach($manifest['fields'] as $key=>$field){
                $value=trim((string)($fields[$key]??''));
                if($value==='')$value=(string)($old[$key]??'');
                if((($field['required']??true)&&$value==='')||strlen($value)>4096)throw new \InvalidArgumentException('Bağlantı alanı geçersiz: '.$field['label']);
                $values[$key]=$value;
            }
            if($row['name']===$name&&$old===$values)return;
            $this->db->execute('UPDATE connections SET name=?,credentials=? WHERE tenant_id=? AND module_id=? AND id=?',[$name,Security::encrypt(json_encode($values,JSON_THROW_ON_ERROR),$this->config['key']),$tenant,$module,$id]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'connection',$id,['name'=>$row['name'],'credentials'=>json_encode($old,JSON_THROW_ON_ERROR)],['name'=>$name,'credentials'=>json_encode($values,JSON_THROW_ON_ERROR)]);
        });
    }

    public function toggle(int $tenant,string $module,int $id,bool $enabled,?int $actor=null): void
    {
        $this->registry->require($tenant,$module);
        $this->db->transaction(function()use($tenant,$module,$id,$enabled,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->registry->lockEntitlements($tenant,$module);
            $row=$this->db->one('SELECT active FROM connections WHERE tenant_id=? AND module_id=? AND id=? FOR UPDATE',[$tenant,$module,$id]);
            if(!$row||$this->db->one('SELECT connection_id FROM hub_connection_bindings WHERE connection_id=? FOR SHARE',[$id]))throw new HttpError(404,'Bağlantı bulunamadı.');
            if((bool)$row['active']===$enabled)return;
            if($enabled&&Mode::packages($this->config)){
                $limit=$this->db->one("SELECT p.connection_limit FROM plans p JOIN subscriptions s ON s.plan_id=p.id WHERE s.tenant_id=? AND p.active=1 AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$tenant]);
                $count=$this->db->one('SELECT COUNT(*) n FROM connections WHERE tenant_id=? AND active=1',[$tenant]);
                if(!$limit||($limit['connection_limit']!==null&&(int)$count['n']>=(int)$limit['connection_limit']))throw new HttpError(403,'Mağaza bağlantısı limitine ulaşıldı.');
            }
            $this->db->execute('UPDATE connections SET active=? WHERE tenant_id=? AND module_id=? AND id=?',[(int)$enabled,$tenant,$module,$id]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'connection',$id,['active'=>(int)$row['active']],['active'=>(int)$enabled]);
            if($enabled)(new \KodPazar\Domain\SyncQueue($this->db))->resyncModule($tenant,$module);
        });
    }
}
