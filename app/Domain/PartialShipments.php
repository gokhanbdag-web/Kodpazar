<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class PartialShipments
{
    public const OPERATIONS=['create_partial_shipment','partial_shipment_status','cancel_partial_shipment'];

    public function __construct(private Database $db,private Registry $registry) {}

    private function account(int $tenant,string $module,int $connection,string $operation): void
    {
        foreach($this->registry->connections($tenant,'shipping') as $row)
            if((int)$row['id']===$connection&&$row['module_id']===$module&&in_array($operation,$row['capabilities'],true))return;
        throw new HttpError(404,'Etkin kargo hesabı veya yeteneği bulunamadı.');
    }

    public function candidates(int $tenant,int $order): array
    {
        if(!$this->db->one("SELECT id FROM orders WHERE tenant_id=? AND id=? AND status='paid'",[$tenant,$order]))throw new HttpError(404,'Ödenmiş sipariş bulunamadı.');
        if($this->db->one('SELECT id FROM shipments WHERE tenant_id=? AND order_id=?',[$tenant,$order]))return [];
        return $this->db->all("SELECT i.id,v.sku,i.quantity,
            GREATEST(0,CAST(i.quantity AS SIGNED)-COALESCE((SELECT SUM(x.quantity) FROM partial_shipment_items x JOIN partial_shipments s ON s.tenant_id=x.tenant_id AND s.id=x.shipment_id WHERE x.tenant_id=i.tenant_id AND x.item_id=i.id AND s.status NOT IN ('cancelled','rejected')),0)-COALESCE((SELECT SUM(r.quantity) FROM order_returns r WHERE r.tenant_id=i.tenant_id AND r.item_id=i.id),0)) remaining
            FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE i.tenant_id=? AND i.order_id=? ORDER BY i.id",[$tenant,$order]);
    }

    public function create(int $tenant,string $module,int $connection,int $order,array $quantities,string $desi,string $weight): int
    {
        $this->account($tenant,$module,$connection,'create_partial_shipment');
        $desi=Catalog::money($desi);
        if(!preg_match('/^\d{1,7}(\.\d{1,3})?$/D',$weight)||((float)$weight<=0&&Money::minor($desi)===0)||Money::minor($desi)>9999999999)throw new \InvalidArgumentException('Geçerli desi veya ağırlık gerekli.');
        return $this->db->transaction(function()use($tenant,$connection,$order,$quantities,$desi,$weight){
            if(!$this->db->one("SELECT id FROM orders WHERE tenant_id=? AND id=? AND status='paid' FOR UPDATE",[$tenant,$order]))throw new HttpError(404,'Ödenmiş sipariş bulunamadı.');
            $d=$this->db->one('SELECT * FROM order_details WHERE tenant_id=? AND order_id=?',[$tenant,$order]);
            if(!$d||$d['customer_name']===''||$d['shipping_address']===''||$d['shipping_city']===''||$d['shipping_district']===''||$d['customer_phone']==='')throw new HttpError(422,'Alıcı ve teslimat bilgileri eksik.');
            if($this->db->one('SELECT id FROM shipments WHERE tenant_id=? AND order_id=?',[$tenant,$order]))throw new HttpError(409,'Siparişin tam gönderi kaydı var.');
            $allowed=array_column($this->candidates($tenant,$order),null,'id');
            $lines=[];
            foreach($quantities as $item=>$raw){
                if(!is_scalar($raw)||!ctype_digit((string)$raw))throw new HttpError(422,'Gönderi adedi geçersiz.');
                $qty=(int)$raw;if($qty===0)continue;
                if(!isset($allowed[$item])||$qty>(int)$allowed[$item]['remaining'])throw new HttpError(409,'Gönderilebilecek kalem adedi aşıldı.');
                $lines[(int)$item]=$qty;
            }
            if(!$lines||count($lines)>100)throw new HttpError(422,'1–100 sipariş kalemi seçiniz.');
            $this->db->execute('INSERT INTO partial_shipments(tenant_id,connection_id,order_id,desi,weight) VALUES(?,?,?,?,?)',[$tenant,$connection,$order,$desi,$weight]);
            $id=$this->db->id();
            foreach($lines as $item=>$qty)$this->db->execute('INSERT INTO partial_shipment_items(tenant_id,shipment_id,item_id,quantity) VALUES(?,?,?,?)',[$tenant,$id,$item,$qty]);
            $this->insert($tenant,$connection,'create_partial_shipment',['record_id'=>$id,'order_id'=>$order]);
            return $id;
        });
    }

    private function insert(int $tenant,int $connection,string $operation,array $payload): int
    {
        $key=hash('sha256',$tenant.'|'.$operation.'|'.bin2hex(random_bytes(24)));
        $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,json_encode($payload,JSON_THROW_ON_ERROR),$key]);
        return $this->db->id();
    }

    public function queue(int $tenant,string $module,int $id,string $operation): int
    {
        if(!in_array($operation,array_slice(self::OPERATIONS,1),true))throw new HttpError(422,'Geçersiz gönderi işlemi.');
        return $this->db->transaction(function()use($tenant,$module,$id,$operation){
            $row=$this->db->one('SELECT * FROM partial_shipments WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$row||!$row['external_id'])throw new HttpError(404,'Doğrulanmış gönderi kimliği yok.');
            $this->account($tenant,$module,(int)$row['connection_id'],$operation);
            if($operation==='cancel_partial_shipment'&&in_array($row['status'],['delivered','returned','cancelled','rejected'],true))throw new HttpError(409,'Gönderi iptal edilemez.');
            $busy=$this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND connection_id=? AND operation IN ('create_partial_shipment','partial_shipment_status','cancel_partial_shipment') AND status IN ('queued','running','review') AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.record_id'))=? LIMIT 1",[$tenant,$row['connection_id'],(string)$id]);
            if($busy)throw new HttpError(409,'Mevcut gönderi işlemi tamamlanmadı.');
            return $this->insert($tenant,(int)$row['connection_id'],$operation,['record_id'=>$id,'order_id'=>(int)$row['order_id'],'external_id'=>$row['external_id']]);
        });
    }

    public function payload(array $job,array $payload): array
    {
        if($job['operation']!=='create_partial_shipment')return $payload;
        $row=$this->db->one('SELECT * FROM partial_shipments WHERE tenant_id=? AND connection_id=? AND id=?',[$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
        if(!$row||($payload['order']['status']??null)!=='paid')throw new \RuntimeException('Partial shipment order unavailable.');
        $quantities=array_column($this->db->all('SELECT item_id,quantity FROM partial_shipment_items WHERE tenant_id=? AND shipment_id=?',[$job['tenant_id'],$row['id']]),'quantity','item_id');
        $items=[];
        foreach($payload['items'] as $item)if(isset($quantities[$item['id']])){
            $item['ordered_quantity']=(int)$item['quantity'];$item['shipment_quantity']=(int)$quantities[$item['id']];
            // Preserve financial totals from the original order; adapter uses shipment_quantity only.
            $items[]=$item;
        }
        if(count($items)!==count($quantities)||!$items)throw new \RuntimeException('Partial shipment items changed.');
        $payload['items']=$items;$payload['package']=['desi'=>$row['desi'],'weight'=>$row['weight']];
        return $payload;
    }

    public function apply(array $job,array $payload,array $result): void
    {
        if(!in_array($job['operation'],self::OPERATIONS,true))return;
        $row=$this->db->one('SELECT * FROM partial_shipments WHERE tenant_id=? AND connection_id=? AND id=? FOR UPDATE',[$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
        $state=$result['status']??null;
        if(!$row||!in_array($state,['submitted','pending','completed','in_transit','delivered','returned','rejected','cancelled'],true))throw new \RuntimeException('Invalid shipment outcome.');
        if(in_array($row['status'],['cancelled','returned','rejected'],true)&&$state!==$row['status'])throw new \RuntimeException('Terminal shipment cannot change.');
        if($row['status']==='delivered'&&!in_array($state,['delivered','returned'],true))throw new \RuntimeException('Delivered shipment cannot regress.');
        if($job['operation']==='cancel_partial_shipment'&&!in_array($state,['cancelled','pending','submitted'],true))throw new \RuntimeException('Cancellation unconfirmed.');
        $external=$result['external_id']??$row['external_id'];$tracking=$result['tracking_number']??$row['tracking_number'];
        foreach([$external,$tracking] as $value)if($value!==null&&(!is_string($value)||strlen($value)>190))throw new \RuntimeException('Invalid shipment identity.');
        if($row['external_id']&&$external!==$row['external_id'])throw new \RuntimeException('Shipment identity changed.');
        if(in_array($state,['completed','in_transit','delivered','returned'],true)&&!$external)throw new \RuntimeException('Confirmed shipment identity missing.');
        $this->db->execute('UPDATE partial_shipments SET status=?,external_id=?,tracking_number=? WHERE tenant_id=? AND connection_id=? AND id=?',[$state,$external,$tracking,$job['tenant_id'],$job['connection_id'],$row['id']]);
        (new DeliveryObservations($this->db))->record('partial',(int)$job['tenant_id'],(int)$job['connection_id'],(int)$row['id'],$row['status'],$state);
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all('SELECT s.*,o.external_id order_number,c.name account,(SELECT SUM(quantity) FROM partial_shipment_items i WHERE i.tenant_id=s.tenant_id AND i.shipment_id=s.id) items FROM partial_shipments s JOIN orders o ON o.tenant_id=s.tenant_id AND o.id=s.order_id JOIN connections c ON c.tenant_id=s.tenant_id AND c.id=s.connection_id WHERE s.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY s.id DESC LIMIT 200',[$tenant,$module]);
    }
}
