<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class Notifications
{
    public function __construct(private Database $db) {}

    private function types(array $user): array
    {
        $types=[];
        if(\KodPazar\Core\Permissions::allows($user,'orders'))$types=['order.created','order.paid','order.cancelled','order.returned','return.requested','fulfillment.review'];
        if(\KodPazar\Core\Permissions::allows($user,'inventory'))$types=array_merge($types,['stock.changed','stock.reserved','stock.low']);
        return $types;
    }

    public function rows(int $tenant,array $user): array
    {
        $types=$this->types($user);
        if(!$types)return [];
        $marks=implode(',',array_fill(0,count($types),'?'));
        return $this->db->all("SELECT e.id,e.event_type,e.payload,e.created_at,r.read_at FROM domain_events e LEFT JOIN notification_reads r ON r.tenant_id=e.tenant_id AND r.event_id=e.id AND r.user_id=? WHERE e.tenant_id=? AND e.event_type IN ($marks) ORDER BY e.id DESC LIMIT 100",[(int)$user['id'],$tenant,...$types]);
    }

    public function read(int $tenant,array $user,int $id): void
    {
        $e=$this->db->one('SELECT event_type FROM domain_events WHERE tenant_id=? AND id=?',[$tenant,$id]);
        if(!$e||!in_array($e['event_type'],$this->types($user),true))throw new HttpError(404,'Bildirim bulunamadı.');
        $this->db->execute('INSERT IGNORE INTO notification_reads(tenant_id,user_id,event_id) VALUES(?,?,?)',[$tenant,$user['id'],$id]);
    }
}
