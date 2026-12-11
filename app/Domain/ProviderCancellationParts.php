<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Authoritative refund parts, not operator-invented provider evidence. */
final class ProviderCancellationParts
{
    public function __construct(private Database $db){}

    public static function normalize(array $claim,array $lines): array
    {
        $raw=$claim['line_parts'];
        if(!is_array($raw)||count($raw)<2||count($raw)>100||array_keys($raw)!==range(0,count($raw)-1)||isset($claim['line_terms']))throw new \InvalidArgumentException('Invalid cancellation line parts.');
        $parts=[];$capacity=[];$used=[];$qty=0;$amount=0;
        foreach($lines as $line)if($line['sku']===$claim['sku']){
            $key=Money::minor($line['price']??'').':'.Money::minor($line['vat_rate']??'0');
            $capacity[$key]=($capacity[$key]??0)+(int)$line['quantity'];
        }
        foreach($raw as $row){
            if(!is_array($row))throw new \InvalidArgumentException('Invalid refund part.');
            $ref=self::reference($row['refund_reference']??null);
            $terms=ProviderReturnLine::terms($row);
            if($terms===null||isset($parts[$ref]))throw new \InvalidArgumentException('Unique financial refund part required.');
            $units=OrderCreation::integer($row['quantity']??null,1,100000);
            $minor=Money::minor($row['refund_amount']??'');
            $key=Money::minor($terms['price']).':'.Money::minor($terms['vat_rate']);
            $used[$key]=($used[$key]??0)+$units;
            if($used[$key]>($capacity[$key]??0)||$minor>Money::multiply(Money::minor($terms['price']),$units))throw new \InvalidArgumentException('Refund part exceeds original financial group.');
            $part=['refund_reference'=>$ref,'quantity'=>$units,'refund_amount'=>Money::decimal($minor),'line_terms'=>$terms];
            if(isset($row['carrier_reference']))$part['carrier_reference']=self::reference($row['carrier_reference']);
            if(array_key_exists('carrier_packages',$row)){
                if(isset($part['carrier_reference']))throw new \InvalidArgumentException('Use one carrier allocation format.');
                $part['carrier_packages']=ProviderReturnPackages::normalize($row['carrier_packages'],$units);
            }
            $parts[$ref]=$part;$qty+=$units;$amount+=$minor;Money::decimal($amount);
        }
        if($qty!==$claim['quantity']||$amount!==Money::minor($claim['refund_amount'])||!isset($parts[$claim['refund_reference']]))throw new \InvalidArgumentException('Refund parts must balance the claim and include its payment reference.');
        ksort($parts,SORT_STRING);return array_values($parts);
    }

    public static function reference($value): string
    {
        if(!is_string($value)||$value===''||strlen($value)>190||trim($value)!==$value||preg_match('/[\x00-\x1f\x7f]/',$value)||str_starts_with($value,ProviderCancellationBatch::PREFIX))throw new \InvalidArgumentException('Invalid refund part reference.');
        return $value;
    }

    public function execute(int $tenant,int $connection,int $order,string $external,array $claim,array $plan,int $actor): array
    {
        $parts=array_column($claim['line_parts'],null,'refund_reference');
        if(count($parts)!==count($plan))throw new HttpError(422,'Her sağlayıcı iade parçası için tek yerel kalem gerekli.');
        $selector=new ProviderReturnLine($this->db);$existing=[];$used=[];$created=[];
        foreach($plan as $row){
            $reference=$row['refund_reference']??'';$part=$parts[$reference]??null;
            if(!$part||isset($used[$reference])||$part['quantity']!==$row['quantity']||$part['refund_amount']!==$row['refund_amount'])throw new HttpError(409,'Kalem iade kanıtı sağlayıcı parçasıyla eşleşmiyor.');
            $used[$reference]=true;
            $selector->select($tenant,$order,$claim['sku'],$part['line_terms'],$row['item_id']);
            $return=$this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND reference=? FOR UPDATE',[$tenant,$reference]);
            if($return)$existing[$reference]=(int)$return['id'];
        }
        // Existing parts are verified without replaying stock or refund. Missing
        // parts can only be created when that exact local line was never shipped.
        foreach($plan as $row){
            $part=$parts[$row['refund_reference']];$item=$row['item_id'];
            if(isset($existing[$part['refund_reference']])){
                $id=$existing[$part['refund_reference']];
                $this->verifyExisting($tenant,$connection,$order,$external,$item,$claim['sku'],$part,$id);
            }else{
                if(isset($part['carrier_reference'])||isset($part['carrier_packages']))throw new HttpError(409,'Gönderilmiş kalem için tamamlanmış fiziksel iade gerekli.');
                (new ProviderCancellationBatch($this->db))->ensureLineUnshipped($tenant,$order,$item);
                if($this->db->one('SELECT r.id FROM order_returns r LEFT JOIN provider_cancellation_resolutions c ON c.return_id=r.id LEFT JOIN provider_cancellation_batch_items b ON b.return_id=r.id WHERE r.tenant_id=? AND r.item_id=? AND c.return_id IS NULL AND b.return_id IS NULL',[$tenant,$item]))throw new HttpError(409,'Önce eski iadeyi uzlaştırın.');
                $id=(new OrderReturns($this->db))->record($tenant,$order,$item,$row['quantity'],true,$part['refund_reference'],null,$row['refund_amount'],$actor);
            }
            $created[]=$row+['return_id'=>$id];
        }
        // The parent resolution owns the original external refund reference.
        usort($created,static fn($a,$b)=>(int)($b['refund_reference']===$claim['refund_reference'])<=>(int)($a['refund_reference']===$claim['refund_reference']));
        return $created;
    }

    private function verifyExisting(int $tenant,int $connection,int $order,string $external,int $item,string $sku,array $part,int $id): void
    {
        $row=$this->db->one("SELECT r.id,r.restocked,c.delivered_quantity FROM order_returns r JOIN return_shipment_coverage c ON c.return_id=r.id WHERE r.tenant_id=? AND r.order_id=? AND r.item_id=? AND r.id=? AND r.quantity=? AND r.refund_amount=? AND NOT EXISTS(SELECT 1 FROM provider_cancellation_resolutions p WHERE p.return_id=r.id) AND NOT EXISTS(SELECT 1 FROM provider_cancellation_batch_items b WHERE b.return_id=r.id) FOR UPDATE",[$tenant,$order,$item,$id,$part['quantity'],$part['refund_amount']]);
        if(!$row)throw new HttpError(409,'Geçmiş iade kalemi veya tutarı eşleşmiyor.');
        if($this->db->one('SELECT claim_id FROM provider_custody_return_links WHERE tenant_id=? AND refund_reference=? FOR UPDATE',[$tenant,$part['refund_reference']]))throw new HttpError(409,'Bu ödeme referansı eski taşıyıcı incelemesine bağlı.');
        $requests=$this->db->all("SELECT id FROM return_requests WHERE tenant_id=? AND resolution_id=? AND order_id=? AND item_id=? AND quantity=? AND status='completed' FOR UPDATE",[$tenant,$id,$order,$item,$part['quantity']]);
        if(isset($part['carrier_packages'])){
            if((int)$row['delivered_quantity']!==$part['quantity']||count($requests)!==1)throw new HttpError(409,'Tamamlanmış fiziksel iade gerekli.');
            $links=$this->db->all("SELECT payload,connection_id FROM channel_records WHERE tenant_id=? AND kind='return' AND local_id=? FOR UPDATE",[$tenant,$requests[0]['id']]);
            if(count($links)!==1||(int)$links[0]['connection_id']!==$connection)throw new HttpError(409,'Sağlayıcı fiziksel iade bağlantısı gerekli.');
            $remote=json_decode($links[0]['payload'],true,32,JSON_THROW_ON_ERROR);
            if(($remote['order_external_id']??null)!==$external||($remote['sku']??null)!==$sku||($remote['status']??null)!=='refunded'||($remote['refund_reference']??null)!==$part['refund_reference']||(int)($remote['quantity']??0)!==$part['quantity']||!isset($remote['refund_amount'],$remote['line_terms'],$remote['carrier_packages'])||Money::minor($remote['refund_amount'])!==Money::minor($part['refund_amount'])||ProviderReturnLine::terms($remote)!==$part['line_terms']||ProviderReturnPackages::normalize($remote['carrier_packages'],$part['quantity'])!==$part['carrier_packages'])throw new HttpError(409,'Çoklu paket iade kanıtı eşleşmiyor.');
            $ledger=new ProviderReturnPackages($this->db);$request=(int)$requests[0]['id'];
            $ledger->bind($tenant,$connection,$order,$request,$remote);
            if(!$ledger->verify($tenant,$order,$item,$request,$part['quantity'],true))throw new HttpError(409,'Fiziksel paket bağlantısı eksik.');
            return;
        }
        if(!isset($part['carrier_reference'])){
            (new ProviderCancellationBatch($this->db))->ensureLineUnshipped($tenant,$order,$item);
            if((int)$row['delivered_quantity']!==0||!(int)$row['restocked']||$requests)throw new HttpError(409,'Eski gönderilmemiş iade kanıtı belirsiz.');
            return;
        }
        if((int)$row['delivered_quantity']!==$part['quantity']||count($requests)!==1)throw new HttpError(409,'Tamamlanmış fiziksel iade gerekli.');
        $shipment=(new ProviderCustodyPackages($this->db))->evidence($tenant,$order,$item,$part['quantity'],$part['carrier_reference']);
        if(!in_array($shipment['status'],['delivered','returned'],true))throw new HttpError(409,'Taşıyıcı dönüşü doğrulanmadı.');
        $partial=(int)$this->db->one("SELECT COUNT(*) n FROM partial_shipments s JOIN partial_shipment_items i ON i.tenant_id=s.tenant_id AND i.shipment_id=s.id WHERE s.tenant_id=? AND s.order_id=? AND i.item_id=? AND s.status NOT IN ('cancelled','rejected')",[$tenant,$order,$item])['n'];
        $full=(int)$this->db->one("SELECT COUNT(*) n FROM shipments WHERE tenant_id=? AND order_id=? AND status NOT IN ('cancelled','rejected')",[$tenant,$order])['n'];
        if($partial+$full!==1)throw new HttpError(409,'Geçmiş fiziksel iade için tekil taşıyıcı paketi gerekli.');
        $links=$this->db->all("SELECT payload,connection_id FROM channel_records WHERE tenant_id=? AND kind='return' AND local_id=? FOR UPDATE",[$tenant,$requests[0]['id']]);
        if(count($links)!==1||(int)$links[0]['connection_id']!==$connection)throw new HttpError(409,'Sağlayıcı fiziksel iade bağlantısı gerekli.');
        $remote=json_decode($links[0]['payload'],true,32,JSON_THROW_ON_ERROR);
        if(($remote['order_external_id']??null)!==$external||($remote['sku']??null)!==$sku||($remote['status']??null)!=='refunded'||($remote['refund_reference']??null)!==$part['refund_reference']||(int)($remote['quantity']??0)!==$part['quantity']||!isset($remote['refund_amount'],$remote['line_terms'])||Money::minor($remote['refund_amount'])!==Money::minor($part['refund_amount'])||ProviderReturnLine::terms($remote)!==$part['line_terms'])throw new HttpError(409,'Sağlayıcı iade parçası kanıtı değişmiş.');
    }
}
