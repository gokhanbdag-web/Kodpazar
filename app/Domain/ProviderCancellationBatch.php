<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Explicit, atomic split of an externally refunded unshipped claim.
 * Never infer financial terms or physical receipt of a dispatched package. */
final class ProviderCancellationBatch
{
    public const PREFIX='kp-batch:';

    public function __construct(private Database $db){}

    public static function normalize(string $raw,int $quantity,string $amount): array
    {
        if(strlen($raw)>24000||!str_starts_with(ltrim($raw),'['))throw new HttpError(422,'Kalem dağılımı JSON listesi olmalıdır.');
        try{$rows=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new HttpError(422,'Geçersiz kalem dağılımı.');}
        if(!is_array($rows)||count($rows)<2||count($rows)>100||array_keys($rows)!==range(0,count($rows)-1))throw new HttpError(422,'2–100 farklı kalem gerekli.');
        $out=[];$units=0;$total=0;
        foreach($rows as $row){
            if(!is_array($row)||!isset($row['item_id'],$row['quantity'],$row['refund_amount'])||(!is_string($row['refund_amount'])&&!is_int($row['refund_amount'])))throw new HttpError(422,'Eksik kalem kanıtı.');
            $id=OrderCreation::integer($row['item_id'],1,PHP_INT_MAX);$qty=OrderCreation::integer($row['quantity'],1,100000);
            $minor=Money::minor($row['refund_amount']);
            if(isset($out[$id]))throw new HttpError(422,'Tekrarlanan sipariş kalemi.');
            $out[$id]=['item_id'=>$id,'quantity'=>$qty,'refund_amount'=>Money::decimal($minor)];
            if(array_key_exists('refund_reference',$row))$out[$id]['refund_reference']=ProviderCancellationParts::reference($row['refund_reference']);
            $units+=$qty;$total+=$minor;Money::decimal($total);
        }
        if($units!==$quantity||$total!==Money::minor($amount))throw new HttpError(422,'Kalem miktarı veya iade toplamı eşleşmiyor.');
        ksort($out,SORT_NUMERIC);return array_values($out);
    }

    public function replay(int $tenant,int $connection,string $external,string $claim,bool $explicit=false): array
    {
        $rows=$this->db->all('SELECT b.item_id,b.quantity,b.refund_amount,r.reference FROM provider_cancellation_batch_items b JOIN order_returns r ON r.tenant_id=b.tenant_id AND r.id=b.return_id WHERE b.tenant_id=? AND b.connection_id=? AND b.external_id=? AND b.claim_id=? ORDER BY b.item_id FOR UPDATE',[$tenant,$connection,$external,$claim]);
        return array_map(static fn($row)=>['item_id'=>(int)$row['item_id'],'quantity'=>(int)$row['quantity'],'refund_amount'=>Money::decimal(Money::minor($row['refund_amount']))]+($explicit?['refund_reference'=>$row['reference']]:[]),$rows);
    }

    public function ensureUnshipped(int $tenant,int $order): void
    {
        if($this->db->one("SELECT id FROM shipments WHERE tenant_id=? AND order_id=? AND status NOT IN ('cancelled','rejected')",[$tenant,$order])||
            $this->db->one("SELECT id FROM partial_shipments WHERE tenant_id=? AND order_id=? AND status NOT IN ('cancelled','rejected')",[$tenant,$order])||
            $this->db->one("SELECT order_id FROM order_operations WHERE tenant_id=? AND order_id=? AND stage IN ('shipped','delivered')",[$tenant,$order])||
            $this->db->one("SELECT h.claim_id FROM provider_cancellation_shipment_holds h JOIN order_items i ON i.tenant_id=h.tenant_id AND i.id=h.item_id WHERE i.tenant_id=? AND i.order_id=?",[$tenant,$order]))throw new HttpError(409,'Gönderilmiş sipariş için fiziksel iade dağılımı gerekli.');
    }

    /** Conservative line-level test: whole-order shipment or ambiguous stage blocks direct refund. */
    public function ensureLineUnshipped(int $tenant,int $order,int $item): void
    {
        (new ShipmentCoverage($this->db))->lock($tenant,$order);
        if(!$this->db->one('SELECT id FROM order_items WHERE tenant_id=? AND order_id=? AND id=? FOR UPDATE',[$tenant,$order,$item])||
            $this->db->one("SELECT id FROM shipments WHERE tenant_id=? AND order_id=? AND status NOT IN ('cancelled','rejected')",[$tenant,$order])||
            $this->db->one("SELECT s.id FROM partial_shipments s JOIN partial_shipment_items i ON i.tenant_id=s.tenant_id AND i.shipment_id=s.id WHERE s.tenant_id=? AND s.order_id=? AND i.item_id=? AND s.status NOT IN ('cancelled','rejected')",[$tenant,$order,$item])||
            $this->db->one("SELECT order_id FROM order_operations WHERE tenant_id=? AND order_id=? AND stage IN ('shipped','delivered')",[$tenant,$order])||
            $this->db->one('SELECT claim_id FROM provider_cancellation_shipment_holds WHERE tenant_id=? AND item_id=?',[$tenant,$item])||
            $this->db->one("SELECT e.request_id FROM provider_return_package_evidence e JOIN return_requests q ON q.tenant_id=e.tenant_id AND q.id=e.request_id WHERE e.tenant_id=? AND e.item_id=? AND q.status<>'rejected'",[$tenant,$item]))throw new HttpError(409,'Kalemin gönderilmediği kesin olarak doğrulanamadı.');
    }

    /** The caller holds tenant/order locks and records the parent resolution in the same transaction. */
    public function execute(int $tenant,int $order,array $claim,array $plan,int $actor): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Cancellation transaction required.');
        $this->ensureUnshipped($tenant,$order);
        $coverage=array_column((new ShipmentCoverage($this->db))->rows($tenant,$order),null,'id');
        $selector=new ProviderReturnLine($this->db);$created=[];
        foreach($plan as $index=>$row){
            $item=$row['item_id'];
            $selector->select($tenant,$order,$claim['sku'],$claim['line_terms']??null,$item);
            $units=$coverage[$item]??null;
            if(!$units||(int)$units['pending_returns']>0||(int)$units['remaining']<$row['quantity'])throw new HttpError(409,'Kalem iade kapasitesi yetersiz.');
            if($this->db->one('SELECT r.id FROM order_returns r LEFT JOIN provider_cancellation_resolutions c ON c.return_id=r.id LEFT JOIN provider_cancellation_batch_items b ON b.return_id=r.id WHERE r.tenant_id=? AND r.item_id=? AND c.return_id IS NULL AND b.return_id IS NULL',[$tenant,$item]))throw new HttpError(409,'Önce eski iadeyi uzlaştırın.');
            $reference=$index===0?$claim['refund_reference']:self::PREFIX.hash('sha256',json_encode([$tenant,$claim['refund_reference'],$item],JSON_THROW_ON_ERROR));
            if($this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND reference=?',[$tenant,$reference]))throw new HttpError(409,'İade referansı kullanılmış.');
            $id=(new OrderReturns($this->db))->record($tenant,$order,$item,$row['quantity'],true,$reference,null,$row['refund_amount'],$actor,$index!==0);
            $created[]=$row+['return_id'=>$id];
        }
        return $created;
    }

    public function save(int $tenant,int $connection,string $external,string $claim,array $rows): void
    {
        foreach($rows as $row)$this->db->execute('INSERT INTO provider_cancellation_batch_items(tenant_id,connection_id,external_id,claim_id,item_id,return_id,quantity,refund_amount) VALUES(?,?,?,?,?,?,?,?)',[$tenant,$connection,$external,$claim,$row['item_id'],$row['return_id'],$row['quantity'],$row['refund_amount']]);
    }
}
