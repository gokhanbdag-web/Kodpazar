<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class SubscriptionReminders
{
    public function __construct(private Database $db) {}

    /** Caller must enforce SaaS installation mode. */
    public function tick(): int
    {
        $count=0;
        foreach($this->db->all("SELECT s.tenant_id,s.ends_at FROM subscriptions s JOIN tenants t ON t.id=s.tenant_id AND t.active=1 WHERE s.status IN ('active','trial') AND s.ends_at>NOW() AND s.ends_at<=DATE_ADD(NOW(),INTERVAL 7 DAY) LIMIT 200") as $row){
            $count+=$this->db->transaction(function()use($row){
                $current=$this->db->one("SELECT ends_at FROM subscriptions WHERE tenant_id=? AND status IN ('active','trial') AND ends_at>NOW() AND ends_at<=DATE_ADD(NOW(),INTERVAL 7 DAY) FOR UPDATE",[$row['tenant_id']]);
                if(!$current||$current['ends_at']!==$row['ends_at'])return 0;
                if(!$this->db->execute('INSERT IGNORE INTO subscription_reminders(tenant_id,expires_at) VALUES(?,?)',[$row['tenant_id'],$row['ends_at']])->rowCount())return 0;
                (new NotificationEvents($this->db))->record((int)$row['tenant_id'],'subscription.expiring',json_encode(['expires_at'=>$row['ends_at']],JSON_THROW_ON_ERROR));
                return 1;
            });
        }
        return $count;
    }
}
