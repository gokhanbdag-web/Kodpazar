<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AccountMail,Database,Roles};

final class NotificationMail
{
    public function __construct(private Database $db) {}

    public function tick(?callable $transport=null): int
    {
        if($transport===null&&!AccountMail::enabled())return 0;
        $transport=$transport??[AccountMail::class,'send'];
        $count=0;
        foreach($this->db->all("SELECT id FROM notification_deliveries WHERE status='queued' AND available_at<=NOW() ORDER BY id LIMIT 100") as $candidate){
            $row=$this->db->transaction(function()use($candidate){
                $row=$this->db->one("SELECT n.*,e.tenant_id,e.event_type,e.payload,u.email,u.role,u.active FROM notification_deliveries n JOIN domain_events e ON e.id=n.event_id JOIN account_identities u ON u.id=n.user_id AND u.tenant_id=e.tenant_id JOIN tenants t ON t.id=e.tenant_id AND t.active=1 WHERE n.id=? AND n.status='queued' FOR UPDATE",[$candidate['id']]);
                if(!$row)return null;
                $user=['id'=>$row['user_id'],'tenant_id'=>$row['tenant_id'],'role'=>$row['role']];
                if($user['role']==='staff'){
                    $grants=(new Roles($this->db))->grants((int)$user['tenant_id'],(int)$user['id']);
                    if($grants!==null)$user['permissions']=$grants;
                }
                $preferences=(new NotificationPreferences($this->db))->rows($user);
                $data=json_decode($row['payload'],true);
                if(!$row['active']||empty($preferences[$row['event_type']]['email'])||!(new NotificationEvents($this->db))->visible((int)$row['tenant_id'],$row['event_type'],$data)){
                    $this->db->execute("UPDATE notification_deliveries SET status='skipped' WHERE id=?",[$row['id']]);
                    return null;
                }
                $this->db->execute("UPDATE notification_deliveries SET status='sending',attempts=attempts+1 WHERE id=?",[$row['id']]);
                return $row;
            });
            if(!$row)continue;
            $label=NotificationPreferences::LABELS[$row['event_type']];
            // No customer information, credentials, or untrusted external text in email.
            $accepted=$transport($row['email'],'KodPazar bildirimi',$label."\nAyrıntılar için KodPazar paneline giriş yapın.");
            if($accepted){$this->db->execute("UPDATE notification_deliveries SET status='accepted' WHERE id=?",[$row['id']]);$count++;}
            else $this->db->execute("UPDATE notification_deliveries SET status=IF(attempts>=3,'failed','queued'),available_at=DATE_ADD(NOW(),INTERVAL 15 MINUTE) WHERE id=?",[$row['id']]);
        }
        return $count;
    }
}
