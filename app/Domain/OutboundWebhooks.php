<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,Security,HttpError,WebhookEndpoint,Mode};

final class OutboundWebhooks
{
    public function __construct(private Database $db,private array $config) {}

    public function eligible(int $tenant): bool
    {
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1',[$tenant]))return false;
        return !Mode::packages($this->config)||(bool)$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id AND p.active=1 WHERE s.tenant_id=? AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())",[$tenant]);
    }

    public function create(int $tenant,string $name,string $url,array $events,?int $actor=null): string
    {
        $name=trim($name);$url=WebhookEndpoint::validate($url)['url'];
        if($name===''||strlen($name)>180||!$events||array_diff($events,Events::TYPES))throw new \InvalidArgumentException('Geçerli ad ve olay türü gerekli.');
        $events=array_values(array_unique($events));sort($events,SORT_STRING);
        return $this->db->transaction(function()use($tenant,$name,$url,$events,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->eligible($tenant))throw new HttpError(403,'Aktif firma gerekli.');
            if((int)$this->db->one('SELECT COUNT(*) n FROM outbound_webhooks WHERE tenant_id=? AND active=1',[$tenant])['n']>=10)throw new HttpError(409,'En fazla 10 etkin webhook.');
            $secret=bin2hex(random_bytes(32));
            $this->db->execute('INSERT INTO outbound_webhooks(tenant_id,name,endpoint,secret,events) VALUES(?,?,?,?,?)',[$tenant,$name,$url,Security::encrypt($secret,$this->config['key']),json_encode($events,JSON_THROW_ON_ERROR)]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'outbound_webhook',$this->db->id(),[],['active'=>1,'events'=>json_encode($events,JSON_THROW_ON_ERROR),'name'=>$name,'endpoint'=>$url]);
            return $secret;
        });
    }

    public function disable(int $tenant,int $id,?int $actor=null): void
    {
        $this->db->transaction(function()use($tenant,$id,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=$this->db->one('SELECT id,active FROM outbound_webhooks WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$row)throw new HttpError(404,'Webhook bulunamadı.');
            if(!$row['active'])return;
            $this->db->execute('UPDATE outbound_webhooks SET active=0 WHERE tenant_id=? AND id=?',[$tenant,$id]);
            $this->db->execute("UPDATE outbound_deliveries SET status='skipped' WHERE tenant_id=? AND webhook_id=? AND status='queued'",[$tenant,$id]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'outbound_webhook',$id,['active'=>1],['active'=>0]);
        });
    }

    public function enqueue(int $tenant,int $event,string $type): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Webhook outbox requires transaction.');
        if(!$this->eligible($tenant))return;
        foreach($this->db->all('SELECT id,events FROM outbound_webhooks WHERE tenant_id=? AND active=1',[$tenant]) as $row){
            if(in_array($type,json_decode($row['events'],true,512,JSON_THROW_ON_ERROR),true))$this->db->execute('INSERT IGNORE INTO outbound_deliveries(tenant_id,webhook_id,event_id) VALUES(?,?,?)',[$tenant,$row['id'],$event]);
        }
    }

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT id,name,endpoint,events,active,created_at FROM outbound_webhooks WHERE tenant_id=? ORDER BY id DESC LIMIT 100',[$tenant]);
    }

    public function deliveries(int $tenant): array
    {
        return $this->db->all('SELECT d.id,d.status,d.attempts,d.http_status,d.available_at,e.event_type,w.name FROM outbound_deliveries d JOIN outbound_webhooks w ON w.tenant_id=d.tenant_id AND w.id=d.webhook_id JOIN domain_events e ON e.tenant_id=d.tenant_id AND e.id=d.event_id WHERE d.tenant_id=? ORDER BY d.id DESC LIMIT 100',[$tenant]);
    }
}
