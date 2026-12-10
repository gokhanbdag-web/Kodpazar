<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,Security,WebhookEndpoint};

final class OutboundDelivery
{
    private const SAFE_KEYS=['product_id','variant_id','warehouse_id','order_id','request_id','task_id','delta','quantity','available','reserved','minimum'];
    public function __construct(private Database $db,private array $config) {}

    public static function signature(string $secret,string $timestamp,string $body): string
    {
        return hash_hmac('sha256',$timestamp.'.'.$body,$secret);
    }

    private function claim(): ?array
    {
        return $this->db->transaction(function(){
            $row=$this->db->one("SELECT d.*,w.endpoint,w.secret,w.active,e.event_type,e.payload FROM outbound_deliveries d JOIN outbound_webhooks w ON w.tenant_id=d.tenant_id AND w.id=d.webhook_id JOIN domain_events e ON e.tenant_id=d.tenant_id AND e.id=d.event_id WHERE d.status='queued' AND d.available_at<=NOW() ORDER BY d.id LIMIT 1 FOR UPDATE");
            if(!$row)return null;
            if(!$row['active']||!(new OutboundWebhooks($this->db,$this->config))->eligible((int)$row['tenant_id'])){
                $this->db->execute("UPDATE outbound_deliveries SET status='skipped' WHERE id=?",[$row['id']]);
                $row['skip']=true;return $row;
            }
            $this->db->execute("UPDATE outbound_deliveries SET status='sending',attempts=attempts+1,claimed_at=NOW() WHERE id=?",[$row['id']]);
            $row['attempts']=(int)$row['attempts']+1;
            return $row;
        });
    }

    public function tick(?callable $transport=null,int $limit=20): int
    {
        return (new \KodPazar\Core\DatabaseLease($this->db))->run('outbound',fn()=>$this->tickLocked($transport,$limit),0);
    }

    private function tickLocked(?callable $transport,int $limit): int
    {
        if($limit<1||$limit>100)throw new \InvalidArgumentException('Invalid delivery batch.');
        if($transport===null&&!function_exists('curl_init'))return 0;
        $transport=$transport??[WebhookEndpoint::class,'post'];
        $this->db->execute("UPDATE outbound_deliveries SET status=IF(attempts>=5,'failed','queued'),available_at=NOW() WHERE status='sending' AND claimed_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
        $delivered=0;
        for($i=0;$i<$limit;$i++){
            $row=$this->claim();
            if(!$row)break;
            if(!empty($row['skip']))continue;
            $data=array_intersect_key(json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR),array_flip(self::SAFE_KEYS));
            $data=array_filter($data,fn($value)=>is_int($value)||is_float($value)||is_numeric($value));
            $body=json_encode(['delivery_id'=>(int)$row['id'],'event_id'=>(int)$row['event_id'],'type'=>$row['event_type'],'data'=>$data],JSON_THROW_ON_ERROR);
            $timestamp=(string)time();
            $secret=Security::decrypt($row['secret'],$this->config['key']);
            try{
                $code=$this->db->transaction(function()use($row,$body,$timestamp,$secret,$transport){
                    $tenant=(int)$row['tenant_id'];
                    if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR SHARE',[$tenant]))return -1;
                    if(\KodPazar\Core\Mode::packages($this->config)&&!$this->db->one("SELECT s.tenant_id FROM subscriptions s JOIN plans p ON p.id=s.plan_id AND p.active=1 WHERE s.tenant_id=? AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW()) FOR SHARE",[$tenant]))return -1;
                    $webhook=$this->db->one('SELECT endpoint,secret,active FROM outbound_webhooks WHERE tenant_id=? AND id=? FOR SHARE',[$tenant,$row['webhook_id']]);
                    if(!$webhook||!$webhook['active']||$webhook['endpoint']!==$row['endpoint']||$webhook['secret']!==$row['secret'])return -1;
                    if(!$this->db->one("SELECT id FROM outbound_deliveries WHERE tenant_id=? AND id=? AND status='sending' AND attempts=? FOR UPDATE",[$tenant,$row['id'],$row['attempts']]))return -1;
                    return (int)$transport($row['endpoint'],$body,['Content-Type: application/json','X-KP-Timestamp: '.$timestamp,'X-KP-Signature: '.self::signature($secret,$timestamp,$body),'X-KP-Delivery: '.$row['id']]);
                });
            }catch(\Throwable $e){$code=0;}
            if($code===-1)$state='skipped';
            elseif($code>=200&&$code<300){$state='delivered';$delivered++;}
            elseif(($code===0||$code===408||$code===429||$code>=500)&&$row['attempts']<5)$state='queued';
            else $state='failed';
            $delay=60*(2**min(4,$row['attempts']-1));
            $this->db->execute("UPDATE outbound_deliveries SET status=?,http_status=?,available_at=DATE_ADD(NOW(),INTERVAL $delay SECOND),claimed_at=NULL WHERE id=? AND status='sending' AND attempts=?",[$state,$code>0?$code:null,$row['id'],$row['attempts']]);
        }
        return $delivered;
    }
}
