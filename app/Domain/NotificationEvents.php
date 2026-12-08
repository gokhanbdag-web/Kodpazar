<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,Config};
use KodPazar\Modules\Registry;

final class NotificationEvents
{
    public function __construct(private Database $db) {}

    public function record(int $tenant,string $type,string $payload): int
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Notification requires transaction.');
        $this->db->execute('INSERT INTO domain_events(tenant_id,event_type,payload) VALUES(?,?,?)',[$tenant,$type,$payload]);
        $id=$this->db->id();
        $this->db->execute('INSERT IGNORE INTO notification_deliveries(event_id,user_id) SELECT ?,u.id FROM account_identities u JOIN notification_preferences p ON p.user_id=u.id AND p.event_type=? AND p.email=1 WHERE u.tenant_id=? AND u.active=1',[$id,$type,$tenant]);
        return $id;
    }

    public function review(array $job): void
    {
        $this->record((int)$job['tenant_id'],'job.review',json_encode(['job_id'=>(int)$job['id'],'connection_id'=>(int)$job['connection_id']],JSON_THROW_ON_ERROR));
    }

    public function visible(int $tenant,string $type,array $data): bool
    {
        if($type==='subscription.expiring')return \KodPazar\Core\Mode::packages(Config::read()??[]);
        if(!in_array($type,['job.review','connection.health','module.version_changed'],true))return true;
        $config=Config::read();
        if(!$config)return false;
        $registry=new Registry($this->db,$config);
        if($type==='module.version_changed'){
            foreach($registry->available($tenant) as $module)if($module['id']===($data['module_id']??null))return true;
            return false;
        }
        $ids=array_map('intval',array_column($registry->connections($tenant),'id'));
        return in_array((int)($data['connection_id']??0),$ids,true);
    }
}
