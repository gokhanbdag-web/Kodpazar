<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class Notifications
{
    public function __construct(private Database $db) {}

    private function types(array $user): array
    {
        return array_keys(array_filter((new NotificationPreferences($this->db))->rows($user),fn($row)=>(bool)$row['panel']));
    }

    public function rows(int $tenant,array $user): array
    {
        $types=$this->types($user);
        if(!$types)return [];
        $marks=implode(',',array_fill(0,count($types),'?'));
        $rows=$this->db->all("SELECT e.id,e.event_type,e.payload,e.created_at,r.read_at FROM domain_events e LEFT JOIN notification_reads r ON r.tenant_id=e.tenant_id AND r.event_id=e.id AND r.user_id=? WHERE e.tenant_id=? AND e.event_type IN ($marks) ORDER BY e.id DESC LIMIT 100",[(int)$user['id'],$tenant,...$types]);
        $events=new NotificationEvents($this->db);
        return array_values(array_filter($rows,fn($row)=>$events->visible($tenant,$row['event_type'],json_decode($row['payload'],true))));
    }

    public function read(int $tenant,array $user,int $id): void
    {
        $e=$this->db->one('SELECT event_type,payload FROM domain_events WHERE tenant_id=? AND id=?',[$tenant,$id]);
        if(!$e||!in_array($e['event_type'],$this->types($user),true)||!(new NotificationEvents($this->db))->visible($tenant,$e['event_type'],json_decode($e['payload'],true)))throw new HttpError(404,'Bildirim bulunamadı.');
        $this->db->execute('INSERT IGNORE INTO notification_reads(tenant_id,user_id,event_id) VALUES(?,?,?)',[$tenant,$user['id'],$id]);
    }
}
