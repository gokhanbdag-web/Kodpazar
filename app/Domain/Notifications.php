<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError};

final class Notifications
{
    public function __construct(private Database $db) {}

    private function condition(int $tenant,array $user,?string $type=null): array
    {
        $audience=new NotificationAudience($this->db);$actor=$audience->require($tenant,$user);
        $types=array_keys(array_filter((new NotificationPreferences($this->db))->rows($actor),static fn($row)=>(bool)$row['panel']));
        if($type!==null&&$type!=='all'){
            if(!in_array($type,$types,true))throw new HttpError(422,'Bildirim türü geçersiz.');
            $types=[$type];
        }
        return $audience->predicate($tenant,$types);
    }

    public function page(int $tenant,array $user,string $state='all',string $type='all',int $before=0,int $limit=50): array
    {
        if(!in_array($state,['all','unread','read'],true)||$before<0||$limit<1||$limit>100)throw new HttpError(422,'Geçersiz bildirim filtresi.');
        [$where,$args]=$this->condition($tenant,$user,$type);
        $params=[(int)$user['id'],$tenant,...$args];
        if($state==='unread')$where.=' AND r.read_at IS NULL';
        elseif($state==='read')$where.=' AND r.read_at IS NOT NULL';
        if($before){$where.=' AND e.id<?';$params[]=$before;}
        $rows=$this->db->all("SELECT e.id,e.event_type,e.payload,e.created_at,r.read_at FROM domain_events e LEFT JOIN notification_reads r ON r.tenant_id=e.tenant_id AND r.event_id=e.id AND r.user_id=? WHERE e.tenant_id=? AND $where ORDER BY e.id DESC LIMIT ".($limit+1),$params);
        $more=count($rows)>$limit;$rows=array_slice($rows,0,$limit);
        return ['rows'=>$rows,'next'=>$more?(int)end($rows)['id']:null,'unread'=>$this->unreadCount($tenant,$user),'state'=>$state,'type'=>$type,'before'=>$before];
    }

    public function rows(int $tenant,array $user): array
    {
        return $this->page($tenant,$user,'all','all',0,100)['rows'];
    }

    public function unreadCount(int $tenant,array $user): int
    {
        [$where,$args]=$this->condition($tenant,$user);
        return (int)$this->db->one("SELECT COUNT(*) n FROM domain_events e LEFT JOIN notification_reads r ON r.tenant_id=e.tenant_id AND r.event_id=e.id AND r.user_id=? WHERE e.tenant_id=? AND r.read_at IS NULL AND $where",[(int)$user['id'],$tenant,...$args])['n'];
    }

    public function read(int $tenant,array $user,int $id): void
    {
        [$where,$args]=$this->condition($tenant,$user);
        if(!$this->db->one("SELECT e.id FROM domain_events e WHERE e.tenant_id=? AND e.id=? AND $where",[$tenant,$id,...$args]))throw new HttpError(404,'Bildirim bulunamadı.');
        $this->db->execute('INSERT IGNORE INTO notification_reads(tenant_id,user_id,event_id) VALUES(?,?,?)',[$tenant,$user['id'],$id]);
    }

    public function readAll(int $tenant,array $user): void
    {
        [$where,$args]=$this->condition($tenant,$user);
        $this->db->execute("INSERT IGNORE INTO notification_reads(tenant_id,user_id,event_id) SELECT e.tenant_id,?,e.id FROM domain_events e WHERE e.tenant_id=? AND $where",[(int)$user['id'],$tenant,...$args]);
    }

    public function deliveryHistory(int $tenant,array $user): array
    {
        $audience=new NotificationAudience($this->db);$actor=$audience->require($tenant,$user);
        [$where,$args]=$audience->predicate($tenant,(new NotificationPreferences($this->db))->allowed($actor));
        return $this->db->all("SELECT e.event_type,e.created_at,n.status,n.attempts FROM notification_deliveries n JOIN domain_events e ON e.id=n.event_id WHERE e.tenant_id=? AND n.user_id=? AND $where ORDER BY n.id DESC LIMIT 50",[$tenant,$actor['id'],...$args]);
    }
}
