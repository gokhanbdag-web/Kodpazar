<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Explicit per-claim carrier allocations; no inferred package attribution. */
final class ProviderCustodyPackages
{
    public function __construct(private Database $db){}

    public static function normalize(string $input,int $quantity): array
    {
        if(strlen($input)>24000||$quantity<1)throw new HttpError(422,'Geçersiz paket dağılımı.');
        if(substr(ltrim($input),0,1)==='['){
            try{$raw=json_decode($input,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new HttpError(422,'Geçersiz paket dağılımı.');}
        }else $raw=[['reference'=>$input,'quantity'=>$quantity]];
        if(!is_array($raw)||!$raw||count($raw)>100)throw new HttpError(422,'Paket dağılımı gerekli.');
        $out=[];$sum=0;
        foreach($raw as $row){
            if(!is_array($row)||!is_string($row['reference']??null)||$row['reference']===''||strlen($row['reference'])>190||trim($row['reference'])!==$row['reference']||preg_match('/[\x00-\x1f\x7f]/',$row['reference']))throw new HttpError(422,'Geçersiz taşıyıcı referansı.');
            $ref=$row['reference'];$qty=OrderCreation::integer($row['quantity']??null,1,100000);
            if(isset($out[$ref]))throw new HttpError(422,'Tekrarlanan taşıyıcı paketi.');
            $out[$ref]=['reference'=>$ref,'quantity'=>$qty];$sum+=$qty;
        }
        if($sum!==$quantity)throw new HttpError(422,'Paket dağılımı iptal adediyle eşleşmiyor.');
        ksort($out,SORT_STRING);return array_values($out);
    }

    public function evidence(int $tenant,int $order,int $item,int $quantity,string $reference): array
    {
        $rows=$this->db->all("SELECT 'partial' kind,s.id,s.connection_id,s.status,i.quantity FROM partial_shipments s JOIN partial_shipment_items i ON i.tenant_id=s.tenant_id AND i.shipment_id=s.id WHERE s.tenant_id=? AND s.order_id=? AND s.external_id=? AND i.item_id=? FOR UPDATE",[$tenant,$order,$reference,$item]);
        $full=$this->db->all("SELECT 'full' kind,s.id,s.connection_id,s.status,i.quantity FROM shipments s JOIN order_items i ON i.tenant_id=s.tenant_id AND i.order_id=s.order_id WHERE s.tenant_id=? AND s.order_id=? AND s.external_id=? AND i.id=? FOR UPDATE",[$tenant,$order,$reference,$item]);
        $rows=array_merge($rows,$full);
        if(count($rows)!==1||(int)$rows[0]['quantity']<$quantity||!in_array($rows[0]['status'],['in_transit','delivered','returned'],true))throw new HttpError(409,'Tek ve doğrulanmış taşıyıcı paketi, kalem ve adet eşleşmesi gerekli.');
        return $rows[0];
    }

    public function capacity(int $tenant,int $item,array $shipment,int $quantity): void
    {
        $args=[$tenant,$shipment['kind'],$shipment['id'],$item];
        $used=0;
        foreach($this->db->all("SELECT a.quantity FROM provider_return_package_allocations a JOIN provider_return_package_evidence e ON e.tenant_id=a.tenant_id AND e.request_id=a.request_id JOIN return_requests q ON q.tenant_id=e.tenant_id AND q.id=e.request_id AND q.status<>'rejected' WHERE a.tenant_id=? AND a.shipment_kind=? AND a.shipment_id=? AND e.item_id=? FOR UPDATE",$args) as $row)$used+=(int)$row['quantity'];
        foreach($this->db->all("SELECT p.quantity FROM provider_custody_packages p JOIN provider_cancellation_shipment_holds h ON h.tenant_id=p.tenant_id AND h.connection_id=p.connection_id AND h.external_id=p.external_id AND h.claim_id=p.claim_id WHERE p.tenant_id=? AND p.shipment_kind=? AND p.shipment_id=? AND h.item_id=? FOR UPDATE",$args) as $row)$used+=(int)$row['quantity'];
        foreach($this->db->all("SELECT l.quantity FROM provider_cancellation_shipment_holds h LEFT JOIN provider_custody_return_links l ON l.tenant_id=h.tenant_id AND l.connection_id=h.connection_id AND l.external_id=h.external_id AND l.claim_id=h.claim_id WHERE h.tenant_id=? AND h.shipment_kind=? AND h.shipment_id=? AND h.item_id=? AND NOT EXISTS(SELECT 1 FROM provider_custody_packages p WHERE p.tenant_id=h.tenant_id AND p.connection_id=h.connection_id AND p.external_id=h.external_id AND p.claim_id=h.claim_id) FOR UPDATE",$args) as $row){
            if($row['quantity']===null)throw new HttpError(409,'Önce eski paket inceleme kanıtını tamamlayın.');
            $used+=(int)$row['quantity'];
        }
        if($used+$quantity>(int)$shipment['quantity'])throw new HttpError(409,'İptal adedi taşıyıcı paket kapasitesini aşıyor.');
    }

    public function rows(array $hold,int $quantity): array
    {
        $rows=$this->db->all('SELECT shipment_kind,shipment_id,carrier_connection_id,carrier_reference,quantity FROM provider_custody_packages WHERE tenant_id=? AND connection_id=? AND external_id=? AND claim_id=? ORDER BY carrier_reference FOR UPDATE',[$hold['tenant_id'],$hold['connection_id'],$hold['external_id'],$hold['claim_id']]);
        if(!$rows)$rows=[['shipment_kind'=>$hold['shipment_kind'],'shipment_id'=>$hold['shipment_id'],'carrier_connection_id'=>$hold['carrier_connection_id'],'carrier_reference'=>$hold['carrier_reference'],'quantity'=>$quantity]];
        if(array_sum(array_column($rows,'quantity'))!==$quantity)throw new HttpError(409,'Kargo dağılım toplamı değişmiş.');
        return $rows;
    }

    public function validate(array $hold,int $order,int $item,int $quantity,bool $terminal): array
    {
        if((int)$hold['item_id']!==$item)throw new HttpError(409,'Kargo kalemi eşleşmiyor.');
        $out=[];
        foreach($this->rows($hold,$quantity) as $row){
            $qty=(int)$row['quantity'];$reference=$row['carrier_reference'];
            $shipment=$this->evidence((int)$hold['tenant_id'],$order,$item,$qty,$reference);
            if($shipment['kind']!==$row['shipment_kind']||(int)$shipment['id']!==(int)$row['shipment_id']||(int)$shipment['connection_id']!==(int)$row['carrier_connection_id']||($terminal&&!in_array($shipment['status'],['delivered','returned'],true)))throw new HttpError(409,'Kargo teslimi veya dönüşü doğrulanmadı.');
            $out[]=['reference'=>$reference,'quantity'=>$qty];
        }
        usort($out,static fn($a,$b)=>strcmp($a['reference'],$b['reference']));return $out;
    }
}
