<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class ReturnShipments
{
    public const OPERATIONS=['create_return_shipment','return_shipment_status','cancel_return_shipment'];
    public function __construct(private Database $db,private Registry $registry) {}

    private function account(int $tenant,string $module,int $connection,string $operation): void
    {
        foreach($this->registry->connections($tenant,'shipping') as $c)if((int)$c['id']===$connection&&$c['module_id']===$module&&in_array($operation,$c['capabilities'],true))return;
        throw new HttpError(404,'Kargo bağlantısı veya iade yeteneği bulunamadı.');
    }

    public function candidates(int $tenant): array
    {
        return $this->db->all("SELECT r.id,CONCAT(o.external_id,' · ',v.sku,' · ',r.quantity,' adet') name FROM return_requests r JOIN orders o ON o.tenant_id=r.tenant_id AND o.id=r.order_id JOIN order_items i ON i.tenant_id=r.tenant_id AND i.id=r.item_id JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE r.tenant_id=? AND r.status='approved' AND NOT EXISTS(SELECT 1 FROM return_shipments s WHERE s.tenant_id=r.tenant_id AND s.return_request_id=r.id) ORDER BY r.id DESC LIMIT 200",[$tenant]);
    }

    public function create(int $tenant,string $module,int $connection,int $request,int $warehouse): int
    {
        $this->account($tenant,$module,$connection,'create_return_shipment');
        return $this->db->transaction(function()use($tenant,$connection,$request,$warehouse){
            $r=$this->db->one("SELECT * FROM return_requests WHERE tenant_id=? AND id=? AND status='approved' FOR UPDATE",[$tenant,$request]);
            if(!$r)throw new HttpError(404,'Onaylanmış iade talebi bulunamadı.');
            $address=$this->db->one('SELECT * FROM warehouse_profiles WHERE tenant_id=? AND warehouse_id=?',[$tenant,$warehouse]);
            if(!$address||$address['address']===''||$address['city']===''||$address['phone']==='')throw new HttpError(422,'İade deposunun adresi ve telefonu gerekli.');
            if($this->db->one('SELECT id FROM return_shipments WHERE tenant_id=? AND return_request_id=?',[$tenant,$request]))throw new HttpError(409,'İade gönderisi zaten mevcut.');
            $this->db->execute('INSERT INTO return_shipments(tenant_id,connection_id,return_request_id,order_id,warehouse_id) VALUES(?,?,?,?,?)',[$tenant,$connection,$request,$r['order_id'],$warehouse]);
            $id=$this->db->id();
            $payload=['record_id'=>$id,'order_id'=>(int)$r['order_id'],'return_request_id'=>$request,'warehouse_id'=>$warehouse];
            $this->insert($tenant,$connection,'create_return_shipment',$payload);
            return $id;
        });
    }

    private function insert(int $tenant,int $connection,string $operation,array $payload): int
    {
        $key=hash('sha256',$tenant.'|'.$connection.'|'.$operation.'|'.bin2hex(random_bytes(24)));
        $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,json_encode($payload,JSON_THROW_ON_ERROR),$key]);
        return $this->db->id();
    }

    public function queue(int $tenant,string $module,int $record,string $operation): int
    {
        if(!in_array($operation,['return_shipment_status','cancel_return_shipment'],true))throw new HttpError(422,'Geçersiz iade kargo işlemi.');
        return $this->db->transaction(function()use($tenant,$module,$record,$operation){
            $r=$this->db->one('SELECT * FROM return_shipments WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$record]);
            if(!$r||!$r['external_id'])throw new HttpError(404,'Uzak iade gönderisi bulunamadı.');
            $this->account($tenant,$module,(int)$r['connection_id'],$operation);
            if($operation==='cancel_return_shipment'&&in_array($r['status'],['in_transit','delivered','returned','cancelled','rejected'],true))throw new HttpError(409,'İade gönderisi iptal edilemez.');
            $busy=$this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND connection_id=? AND operation IN ('create_return_shipment','return_shipment_status','cancel_return_shipment') AND status IN ('queued','running','review') AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? LIMIT 1",[$tenant,$r['connection_id'],(string)$record]);
            if($busy)throw new HttpError(409,'Mevcut iade kargo işlemi sonuçlanmadı.');
            return $this->insert($tenant,(int)$r['connection_id'],$operation,['record_id'=>$record,'order_id'=>(int)$r['order_id'],'external_id'=>$r['external_id']]);
        });
    }

    public function payload(array $job,array $payload): array
    {
        if($job['operation']!=='create_return_shipment')return $payload;
        $r=$this->db->one('SELECT * FROM return_shipments WHERE tenant_id=? AND connection_id=? AND id=?',[$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
        if(!$r)throw new \RuntimeException('Return shipment missing.');
        $payload['return_request']=$this->db->one('SELECT * FROM return_requests WHERE tenant_id=? AND id=?',[$r['tenant_id'],$r['return_request_id']]);
        if(!$payload['return_request']||$payload['return_request']['status']!=='approved')throw new \RuntimeException('Return request no longer approved.');
        $payload['recipient_warehouse']=$this->db->one('SELECT * FROM warehouse_profiles WHERE tenant_id=? AND warehouse_id=?',[$r['tenant_id'],$r['warehouse_id']]);
        return $payload;
    }

    public function apply(array $job,array $payload,array $result): void
    {
        if(!in_array($job['operation'],self::OPERATIONS,true))return;
        $r=$this->db->one('SELECT * FROM return_shipments WHERE tenant_id=? AND connection_id=? AND id=? FOR UPDATE',[$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
        $state=$result['status']??null;
        if(!$r||!in_array($state,['submitted','pending','completed','in_transit','delivered','returned','rejected','cancelled'],true))throw new \RuntimeException('Return shipment outcome unconfirmed.');
        if(in_array($r['status'],['cancelled','returned','rejected'],true)&&$state!==$r['status'])throw new \RuntimeException('Terminal return shipment state.');
        if($r['status']==='in_transit'&&!in_array($state,['in_transit','delivered','returned'],true))throw new \RuntimeException('Dispatched return shipment cannot regress.');
        if($job['operation']==='cancel_return_shipment'&&!in_array($state,['cancelled','pending','submitted'],true))throw new \RuntimeException('Cancellation unconfirmed.');
        if($r['status']==='delivered'&&!in_array($state,['delivered','returned'],true))throw new \RuntimeException('Delivered return shipment cannot regress.');
        $external=$result['external_id']??$r['external_id'];$tracking=$result['tracking_number']??$r['tracking_number'];
        if(($external!==null&&(!is_string($external)||strlen($external)>190))||($tracking!==null&&(!is_string($tracking)||strlen($tracking)>190)))throw new \RuntimeException('Invalid return shipment identity.');
        if(in_array($state,['completed','in_transit','delivered','returned'],true)&&(!$external||trim($external)===''))throw new \RuntimeException('Confirmed shipment identity missing.');
        if($r['external_id']&&$external!==$r['external_id'])throw new \RuntimeException('Return shipment identity changed.');
        $this->db->execute('UPDATE return_shipments SET status=?,external_id=?,tracking_number=? WHERE tenant_id=? AND connection_id=? AND id=?',[$state,$external,$tracking,$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
        (new DeliveryObservations($this->db))->record('return',(int)$job['tenant_id'],(int)$job['connection_id'],(int)$payload['record_id'],$r['status'],$state);
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all('SELECT s.*,o.external_id order_number,c.name account FROM return_shipments s JOIN connections c ON c.tenant_id=s.tenant_id AND c.id=s.connection_id JOIN orders o ON o.tenant_id=s.tenant_id AND o.id=s.order_id WHERE s.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY s.id DESC LIMIT 200',[$tenant,$module]);
    }
}
