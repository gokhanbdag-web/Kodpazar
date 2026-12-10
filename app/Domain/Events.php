<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,Database};
use KodPazar\Modules\Registry;

final class Events
{
    public const TYPES=['catalog.created','catalog.updated','catalog.variant_added','catalog.variant_updated','stock.changed','stock.reserved','stock.low','return.requested','fulfillment.review','order.created','order.paid','order.cancelled','order.returned'];

    public function __construct(private Database $db) {}

    /**
     * Store an event and its opted-in deliveries in the same transaction as the
     * underlying mutation. Payloads contain local IDs and operation metadata only.
     */
    public function emit(int $tenant,string $type,array $data): int
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Events require transaction.');
        if(!in_array($type,self::TYPES,true))throw new \InvalidArgumentException('Unknown event.');
        $payload=json_encode($data,JSON_THROW_ON_ERROR);
        if(strlen($payload)>4096)throw new \InvalidArgumentException('Event payload too large.');
        $id=(new NotificationEvents($this->db))->record($tenant,$type,$payload);
        $config=Config::read();
        if(!$config)throw new \RuntimeException('Configuration unavailable.');
        (new OutboundWebhooks($this->db,$config))->enqueue($tenant,$id,$type);
        $registry=new Registry($this->db,$config);
        $modules=array_column($registry->available($tenant),null,'id');
        foreach($registry->connections($tenant) as $account){
            $module=$modules[$account['module_id']];
            $manifest=json_decode($module['manifest'],true,512,JSON_THROW_ON_ERROR);
            if(!in_array($type,$manifest['events']??[],true)||!in_array('domain_event',$account['capabilities'],true))continue;
            $job=json_encode(['event_id'=>$id,'event_type'=>$type,'data'=>$data],JSON_THROW_ON_ERROR);
            $key=hash('sha256','domain-event|'.$tenant.'|'.$account['id'].'|'.$id);
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$account['id'],'domain_event',$job,$key]);
        }
        return $id;
    }
}
