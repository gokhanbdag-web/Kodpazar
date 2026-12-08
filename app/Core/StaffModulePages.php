<?php
declare(strict_types=1);
namespace KodPazar\Core;

use KodPazar\Modules\Registry;

final class StaffModulePages
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function grants(int $tenant,int $user): array
    {
        return array_column($this->db->all('SELECT module_id,can_execute FROM staff_module_pages WHERE tenant_id=? AND user_id=?',[$tenant,$user]),'can_execute','module_id');
    }

    public function eligible(int $tenant): array
    {
        return array_values(array_filter($this->registry->available($tenant),static fn($module)=>!empty(json_decode($module['manifest'],true)['pages'])));
    }

    public function save(array $actor,int $user,string $module,string $access): void
    {
        Auth::requireRole($actor,['owner']);
        $tenant=Auth::tenant($actor);
        if(!in_array($access,['none','read','execute'],true))throw new \InvalidArgumentException('Geçersiz modül yetkisi.');
        $this->db->transaction(function()use($actor,$tenant,$user,$module,$access){
            if(!(new ModuleActorRevision($this->db))->lock($tenant,(int)$actor['id'])['active']||!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='owner'",[$tenant,$actor['id']]))throw new HttpError(403,'Firma yönetici yetkisi gerekli.');
            if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='staff' FOR UPDATE",[$tenant,$user]))throw new HttpError(404,'Personel bulunamadı.');
            if(!in_array($module,array_column($this->eligible($tenant),'id'),true))throw new HttpError(404,'Modül sayfası bulunamadı.');
            $old=$this->grants($tenant,$user);
            $previous=array_key_exists($module,$old)?((int)$old[$module]===1?'execute':'read'):'none';
            if($previous===$access)return;
            if($access==='none')$this->db->execute('DELETE FROM staff_module_pages WHERE tenant_id=? AND user_id=? AND module_id=?',[$tenant,$user,$module]);
            else $this->db->execute('INSERT INTO staff_module_pages(tenant_id,user_id,module_id,can_execute) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE can_execute=VALUES(can_execute)',[$tenant,$user,$module,(int)($access==='execute')]);
            (new ModuleActorRevision($this->db))->bump($tenant,$user);
            Audit::record($this->db,$actor,'staff.module_page_access','Personel #'.$user.' / '.$module.' / '.$previous.' → '.$access);
        });
    }
}
