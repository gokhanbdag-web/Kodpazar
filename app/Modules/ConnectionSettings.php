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
        return $this->db->all('SELECT id,name,active FROM connections WHERE tenant_id=? AND module_id=? ORDER BY id',[$tenant,$module]);
    }

    public function update(int $tenant,string $module,int $id,string $name,array $fields): void
    {
        $manifest=json_decode($this->registry->require($tenant,$module)['manifest'],true,512,JSON_THROW_ON_ERROR);
        $name=trim($name);
        if($name===''||strlen($name)>180)throw new \InvalidArgumentException('Hesap adı zorunlu.');
        $this->db->transaction(function()use($tenant,$module,$id,$name,$fields,$manifest){
            $row=$this->db->one('SELECT credentials FROM connections WHERE tenant_id=? AND module_id=? AND id=? FOR UPDATE',[$tenant,$module,$id]);
            if(!$row)throw new HttpError(404,'Bağlantı bulunamadı.');
            $old=json_decode(Security::decrypt($row['credentials'],$this->config['key']),true,512,JSON_THROW_ON_ERROR);
            $values=[];
            foreach($manifest['fields'] as $key=>$field){
                $value=trim((string)($fields[$key]??''));
                if($value==='')$value=(string)($old[$key]??'');
                if((($field['required']??true)&&$value==='')||strlen($value)>4096)throw new \InvalidArgumentException('Bağlantı alanı geçersiz: '.$field['label']);
                $values[$key]=$value;
            }
            $this->db->execute('UPDATE connections SET name=?,credentials=? WHERE tenant_id=? AND module_id=? AND id=?',[$name,Security::encrypt(json_encode($values,JSON_THROW_ON_ERROR),$this->config['key']),$tenant,$module,$id]);
        });
    }

    public function toggle(int $tenant,string $module,int $id,bool $enabled): void
    {
        $this->registry->require($tenant,$module);
        $this->db->transaction(function()use($tenant,$module,$id,$enabled){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=$this->db->one('SELECT active FROM connections WHERE tenant_id=? AND module_id=? AND id=? FOR UPDATE',[$tenant,$module,$id]);
            if(!$row)throw new HttpError(404,'Bağlantı bulunamadı.');
            if((bool)$row['active']===$enabled)return;
            if($enabled&&Mode::packages($this->config)){
                $limit=$this->db->one("SELECT p.connection_limit FROM plans p JOIN subscriptions s ON s.plan_id=p.id WHERE s.tenant_id=? AND p.active=1 AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$tenant]);
                $count=$this->db->one('SELECT COUNT(*) n FROM connections WHERE tenant_id=? AND active=1',[$tenant]);
                if(!$limit||($limit['connection_limit']!==null&&(int)$count['n']>=(int)$limit['connection_limit']))throw new HttpError(403,'Mağaza bağlantısı limitine ulaşıldı.');
            }
            $this->db->execute('UPDATE connections SET active=? WHERE tenant_id=? AND module_id=? AND id=?',[(int)$enabled,$tenant,$module,$id]);
            if($enabled)(new \KodPazar\Domain\SyncQueue($this->db))->resyncModule($tenant,$module);
        });
    }
}
