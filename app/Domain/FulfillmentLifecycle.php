<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class FulfillmentLifecycle
{
    public const OPERATIONS = [
        'document_status'=>['invoice','documents'],
        'cancel_document'=>['invoice','documents'],
        'shipment_status'=>['shipping','shipments'],
        'cancel_shipment'=>['shipping','shipments'],
    ];

    public function __construct(private Database $db,private Registry $registry) {}

    public function rows(int $tenant,string $module): array
    {
        $m=$this->registry->require($tenant,$module);
        $table=['invoice'=>'documents','shipping'=>'shipments'][$m['type']]??null;
        if(!$table)return [];
        return $this->db->all("SELECT d.*,o.external_id order_number,c.name account FROM $table d JOIN connections c ON c.tenant_id=d.tenant_id AND c.id=d.connection_id JOIN orders o ON o.tenant_id=d.tenant_id AND o.id=d.order_id WHERE d.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY d.id DESC LIMIT 200",[$tenant,$module]);
    }

    public function queue(int $tenant,string $module,int $record,string $operation): int
    {
        [$type,$table]=self::OPERATIONS[$operation]??[null,null];
        $m=$this->registry->require($tenant,$module);
        if($type!==$m['type'])throw new HttpError(422,'Geçersiz işlem türü.');
        return $this->db->transaction(function()use($tenant,$module,$record,$operation,$type,$table){
            $row=$this->db->one("SELECT d.* FROM $table d JOIN connections c ON c.tenant_id=d.tenant_id AND c.id=d.connection_id WHERE d.tenant_id=? AND d.id=? AND c.module_id=? AND c.active=1 FOR UPDATE",[$tenant,$record,$module]);
            if(!$row||!$row['external_id'])throw new HttpError(404,'Uzak kimliği olan kayıt bulunamadı.');
            $allowed=false;
            foreach($this->registry->connections($tenant,$type) as $account){
                if((int)$account['id']===(int)$row['connection_id']&&in_array($operation,$account['capabilities'],true))$allowed=true;
            }
            if(!$allowed)throw new HttpError(403,'İşlem desteklenmiyor.');
            if(!in_array($row['status'],['submitted','pending','completed','review','in_transit','delivered'],true))throw new HttpError(409,'Kayıt durumu işleme uygun değil.');
            if(str_starts_with($operation,'cancel_')&&in_array($row['status'],['in_transit','delivered'],true))throw new HttpError(409,'Teslim edilmiş gönderi iptal edilemez.');
            $payload=json_encode(['record_id'=>$record,'order_id'=>(int)$row['order_id'],'external_id'=>$row['external_id']],JSON_THROW_ON_ERROR);
            $existing=$this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND connection_id=? AND operation=? AND status IN ('queued','running','review') AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=?",[$tenant,$row['connection_id'],$operation,(string)$record]);
            if($existing)return (int)$existing['id'];
            $key=hash('sha256',$tenant.'|'.$operation.'|'.$record.'|'.bin2hex(random_bytes(24)));
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$row['connection_id'],$operation,$payload,$key]);
            return $this->db->id();
        });
    }

    public function apply(array $job,array $payload,array $result): void
    {
        if(!isset(self::OPERATIONS[$job['operation']]))return;
        [$type,$table]=self::OPERATIONS[$job['operation']];
        $state=$result['status']??null;
        $valid=$type==='invoice'?['submitted','pending','completed','rejected','cancelled']:['submitted','pending','completed','in_transit','delivered','rejected','cancelled','returned'];
        if(!in_array($state,$valid,true))throw new \RuntimeException('Unconfirmed fulfillment state.');
        $row=$this->db->one("SELECT status,external_id FROM $table WHERE tenant_id=? AND connection_id=? AND id=? FOR UPDATE",[$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
        if(!$row||$row['external_id']!==$payload['external_id'])throw new \RuntimeException('Fulfillment identity changed.');
        if(in_array($row['status'],['cancelled','returned','rejected'],true)&&$state!==$row['status'])throw new \RuntimeException('Terminal state cannot change.');
        if($type==='shipping'&&$row['status']==='in_transit'&&!in_array($state,['in_transit','delivered','returned'],true))throw new \RuntimeException('Dispatched shipment cannot regress.');
        if(str_starts_with($job['operation'],'cancel_')&&!in_array($state,['cancelled','pending','submitted'],true))throw new \RuntimeException('Cancellation unconfirmed.');
        if($row['status']==='delivered'&&!in_array($state,['delivered','returned'],true))throw new \RuntimeException('Invalid delivery transition.');
        if($type==='shipping'){
            $tracking=$result['tracking_number']??null;
            if($tracking!==null&&(!is_string($tracking)||strlen($tracking)>190))throw new \RuntimeException('Invalid tracking number.');
            $this->db->execute('UPDATE shipments SET status=?,tracking_number=COALESCE(?,tracking_number) WHERE tenant_id=? AND connection_id=? AND id=?',[$state,$tracking,$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
            (new DeliveryObservations($this->db))->record('full',(int)$job['tenant_id'],(int)$job['connection_id'],(int)$payload['record_id'],$row['status'],$state);
        }else{
            $this->db->execute('UPDATE documents SET status=? WHERE tenant_id=? AND connection_id=? AND id=?',[$state,$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
        }
    }
}
