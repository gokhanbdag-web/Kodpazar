<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\Database;
use KodPazar\Domain\NotificationEvents;

final class ModuleVersionNotices
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function inspect(int $tenant): int
    {
        return $this->db->transaction(function()use($tenant){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))return 0;
            $count=0;
            foreach($this->registry->available($tenant) as $module){
                $id=$module['id'];$version=$module['version'];
                $previous=$this->db->one('SELECT observed_version FROM module_version_observations WHERE tenant_id=? AND module_id=? FOR UPDATE',[$tenant,$id]);
                if(($previous['observed_version']??null)===$version)continue;
                $this->db->execute('INSERT INTO module_version_observations(tenant_id,module_id,observed_version) VALUES(?,?,?) ON DUPLICATE KEY UPDATE observed_version=VALUES(observed_version)',[$tenant,$id,$version]);
                // Initial observations establish a baseline, not an upgrade notice.
                if(!$previous)continue;
                (new NotificationEvents($this->db))->record($tenant,'module.version_changed',json_encode([
                    'module_id'=>$id,'previous_version'=>$previous['observed_version'],'version'=>$version,
                ],JSON_THROW_ON_ERROR));
                $count++;
            }
            return $count;
        });
    }

    public function tick(): int
    {
        $count=0;$after=0;
        do{
            $tenants=$this->db->all('SELECT id FROM tenants WHERE active=1 AND id>? ORDER BY id LIMIT 100',[$after]);
            foreach($tenants as $tenant){$after=(int)$tenant['id'];$count+=$this->inspect($after);}
        }while(count($tenants)===100);
        return $count;
    }
}
