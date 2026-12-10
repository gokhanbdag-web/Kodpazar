<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AccountMail,Database};

final class NotificationMail
{
    public function __construct(private Database $db) {}

    /** An ambiguous interrupted handoff must not be automatically sent a second time. */
    public function recoverStale(): int
    {
        return (new \KodPazar\Core\DatabaseLease($this->db))->run('notification',fn()=>$this->recoverLocked(),0);
    }

    private function recoverLocked(): int
    {
        return $this->db->execute("UPDATE notification_deliveries SET status='failed' WHERE status='sending' AND available_at<=NOW()")->rowCount();
    }

    public function tick(?callable $transport=null): int
    {
        return (new \KodPazar\Core\DatabaseLease($this->db))->run('notification',fn()=>$this->tickLocked($transport),0);
    }

    private function tickLocked(?callable $transport): int
    {
        $this->recoverLocked();
        if($transport===null&&!AccountMail::enabled())return 0;
        $transport=$transport??[AccountMail::class,'send'];
        $count=0;
        foreach($this->db->all("SELECT id FROM notification_deliveries WHERE status='queued' AND available_at<=NOW() ORDER BY id LIMIT 100") as $candidate){
            $row=$this->db->transaction(function()use($candidate){
                $row=$this->db->one("SELECT n.*,e.tenant_id,e.event_type,e.payload FROM notification_deliveries n JOIN domain_events e ON e.id=n.event_id WHERE n.id=? AND n.status='queued' AND n.available_at<=NOW() FOR UPDATE",[$candidate['id']]);
                if(!$row)return null;
                $this->db->execute("UPDATE notification_deliveries SET status='sending',attempts=attempts+1,available_at=DATE_ADD(NOW(),INTERVAL 15 MINUTE) WHERE id=?",[$row['id']]);
                return $row;
            });
            if(!$row)continue;
            try{
                $accepted=$this->db->transaction(function()use($row,$transport){
                    $delivery=$this->db->one("SELECT id FROM notification_deliveries WHERE id=? AND status='sending' FOR UPDATE",[$row['id']]);
                    if(!$delivery)return false;
                    $user=(new NotificationAudience($this->db))->actor((int)$row['tenant_id'],(int)$row['user_id'],true);
                    $preferences=$user?(new NotificationPreferences($this->db))->rows($user):[];
                    $data=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
                    $staleReminder=$row['event_type']==='subscription.expiring'&&(!\KodPazar\Core\Mode::packages(\KodPazar\Core\Config::read()??[])||empty($this->db->one("SELECT tenant_id FROM subscriptions WHERE tenant_id=? AND ends_at=? AND ends_at>NOW() AND status IN ('active','trial')",[$row['tenant_id'],$data['expires_at']??''])));
                    if(!$user||$staleReminder||empty($preferences[$row['event_type']]['email'])||!(new NotificationEvents($this->db))->visible((int)$row['tenant_id'],$row['event_type'],$data)){
                        $this->db->execute("UPDATE notification_deliveries SET status='skipped' WHERE id=?",[$row['id']]);return false;
                    }
                    $label=NotificationPreferences::LABELS[$row['event_type']];
                    $accepted=$transport($user['email'],'KodPazar bildirimi',$label."\nAyrıntılar için KodPazar paneline giriş yapın.");
                    if($accepted===true)$this->db->execute("UPDATE notification_deliveries SET status='accepted' WHERE id=?",[$row['id']]);
                    else $this->db->execute("UPDATE notification_deliveries SET status=IF(attempts>=3,'failed','queued'),available_at=DATE_ADD(NOW(),INTERVAL 15 MINUTE) WHERE id=?",[$row['id']]);
                    return $accepted===true;
                });
                if($accepted)$count++;
            }catch(\Throwable $e){
                // The transport may already have accepted this message before an exception.
                $this->db->execute("UPDATE notification_deliveries SET status='failed' WHERE id=? AND status='sending'",[$row['id']]);
                error_log('KodPazar notification handoff requires review');
            }
        }
        return $count;
    }
}
