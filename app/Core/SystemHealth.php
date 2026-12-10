<?php
declare(strict_types=1);
namespace KodPazar\Core;

use KodPazar\Modules\Registry;

final class SystemHealth
{
    public function __construct(private Database $db,private array $config) {}
    /** Runtime information only; no credentials, paths or firm-specific data. */
    public function runtime(): array
    {
        $storage=Config::directory();$free=@disk_free_space($storage);
        return ['core_version'=>CoreVersion::current(),'php'=>PHP_VERSION,'database'=>$this->db->one('SELECT VERSION() version')['version'],'storage_writable'=>is_writable($storage),'free_bytes'=>$free===false?null:$free,'pending'=>count((new Migrations($this->db,$this->config['mode']))->pending()),'extensions'=>array_map(fn($name)=>['name'=>$name,'loaded'=>extension_loaded($name)],['pdo_mysql','sodium','zip','fileinfo','mbstring'])];
    }

    public function snapshot(int $tenant): array
    {
        $ids=array_column((new Registry($this->db,$this->config))->connections($tenant),'id');
        $queue=[];
        if($ids){
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $queue=$this->db->all("SELECT status,COUNT(*) total FROM jobs WHERE tenant_id=? AND connection_id IN ($marks) GROUP BY status ORDER BY status",[$tenant,...$ids]);
        }
        return $this->runtime()+['queue'=>$queue,'connections'=>(new \KodPazar\Modules\ConnectionHealth($this->db,new Registry($this->db,$this->config)))->rows($tenant),'api'=>$this->db->all('SELECT a.resource,a.method,a.status_code,a.created_at,t.name token_name FROM api_request_log a JOIN api_tokens t ON t.id=a.token_id AND t.tenant_id=a.tenant_id WHERE a.tenant_id=? ORDER BY a.id DESC LIMIT 50',[$tenant])];
    }
}
