<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError,ModuleActorRevision};
use KodPazar\Modules\Registry;

final class ProviderPendingRevision
{
    public function __construct(private Database $db,private Registry $registry){}

    public static function normalize(array $input,array $packages,array $lines): array
    {
        $reference=$input['reference']??null;
        if(!is_string($reference)||$reference===''||strlen($reference)>190||trim($reference)!==$reference||preg_match('/[\x00-\x1f\x7f]/',$reference))throw new \InvalidArgumentException('Invalid pending revision identity.');
        $expected=[];$active=[];$allocated=[];$index=[];
        foreach($lines as $line){
            $sku=$line['sku'];
            $expected[$sku]=($expected[$sku]??0)+(int)$line['quantity'];
        }
        foreach($packages as $p){
            $index[$p['id']]=$p;
            if($p['status']==='superseded')continue;
            if(!$p['lines'])throw new \InvalidArgumentException('Empty pending revision package.');
            foreach($p['lines'] as $line){
                $sku=$line['sku'];$q=(int)$line['quantity'];
                $allocated[$sku]=($allocated[$sku]??0)+$q;
                if($p['status']==='active')$active[$sku]=($active[$sku]??0)+$q;
            }
        }
        foreach($index as $p)if($p['parent_id']!==null&&($index[$p['parent_id']]['status']??null)!=='superseded')throw new \InvalidArgumentException('Ambiguous pending revision lineage.');
        ksort($expected);ksort($active);ksort($allocated);
        if(!$active||$allocated!==$expected||$active===$expected)throw new \InvalidArgumentException('Pending revision requires a complete reduced allocation with at least one remaining unit.');
        foreach($active as $sku=>$qty)if($qty<1||$qty>$expected[$sku])throw new \InvalidArgumentException('Invalid remaining quantity.');
        $amounts=[];
        foreach(['discount','commission','shipping_cost','other_cost'] as $key){
            if(!array_key_exists($key,$input))throw new \InvalidArgumentException('Complete revised financial amounts required.');
            $amounts[$key]=Money::decimal(Money::minor($input[$key]));
        }
        return ['reference'=>$reference,'remaining'=>$active,'amounts'=>$amounts];
    }

    /** Keep the earliest already-reserved local lines; never transfer stock across warehouses.
     * Distinct prices/VAT for one SKU cannot be inferred from aggregate package quantities. */
    public static function reservationPlan(array $items,array $remaining): array
    {
        $available=[];$terms=[];$plan=[];
        foreach($items as $item){
            $sku=$item['sku'];$qty=(int)$item['quantity'];
            if($qty<1||!(int)$item['reserved'])throw new HttpError(409,'Etkin sipariş rezervasyonu gerekli.');
            $available[$sku]=($available[$sku]??0)+$qty;
            $terms[$sku][Money::minor($item['unit_price']).':'.Money::minor($item['vat_rate'])]=true;
        }
        foreach($remaining as $sku=>$qty)if(!isset($available[$sku])||!is_int($qty)||$qty<1||$qty>$available[$sku])throw new HttpError(409,'Kalan miktar geçersiz.');
        foreach($available as $sku=>$qty)if(($remaining[$sku]??0)>0&&($remaining[$sku]??0)<$qty&&count($terms[$sku])>1)throw new HttpError(409,'Farklı fiyat veya vergi oranlı SKU için kalem bazlı kanıt gerekli.');
        foreach($items as $item){
            $sku=$item['sku'];$qty=min((int)$item['quantity'],$remaining[$sku]??0);
            $plan[]=$qty;$remaining[$sku]=($remaining[$sku]??0)-$qty;
        }
        return $plan;
    }

    public function apply(array $actor,string $module,int $record,int $expectedJob,string $reference): int
    {
        $tenant=(int)($actor['tenant_id']??0);
        if(($actor['role']??'')!=='owner')throw new HttpError(403,'Firma sahibi yetkisi gerekli.');
        return $this->db->transaction(function()use($actor,$module,$record,$expectedJob,$reference,$tenant){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $identity=(new ModuleActorRevision($this->db))->lock($tenant,(int)$actor['id']);
            if(!$identity['active']||$identity['role']!=='owner')throw new HttpError(403,'Firma sahibi etkin değil.');
            $inbound=$this->db->one("SELECT * FROM inbound_records WHERE tenant_id=? AND id=? AND kind='order' AND status='applied' FOR UPDATE",[$tenant,$record]);
            if(!$inbound)throw new HttpError(404,'Aktarılmış sipariş bulunamadı.');
            $connection=(int)$inbound['connection_id'];$order=(int)$inbound['local_id'];
            $this->registry->lockEntitlements($tenant,$module);
            (new ChannelRecords($this->db,$this->registry))->account($tenant,$module,$connection,'import_orders');
            $snapshot=$this->db->one('SELECT * FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=? FOR UPDATE',[$tenant,$connection,$inbound['external_id']]);
            if(!$snapshot||(int)$snapshot['job_id']!==$expectedJob)throw new HttpError(409,'Gözlem değişti; sayfayı yenileyin.');
            $data=json_decode($snapshot['payload'],true,32,JSON_THROW_ON_ERROR);
            $revision=$data['pending_revision']??null;$canonical=$data['canonical_order']??null;
            if(!is_array($revision)||!is_array($canonical)||!empty($data['metadata_missing'])||$canonical['status']!=='pending'||!hash_equals($revision['reference'],$reference))throw new HttpError(422,'Bekleyen sipariş iptal kanıtı eşleşmiyor.');
            $hash=hash('sha256',json_encode([$canonical,$revision],JSON_THROW_ON_ERROR));
            $prior=$this->db->one('SELECT revision_hash,order_id FROM provider_pending_revisions WHERE tenant_id=? AND connection_id=? AND external_id=? AND reference=? FOR UPDATE',[$tenant,$connection,$inbound['external_id'],$reference]);
            if($prior){
                if((int)$prior['order_id']!==$order||!hash_equals($prior['revision_hash'],$hash))throw new HttpError(409,'Önceki iptal kanıtı değişmiş.');
                return $order;
            }
            $local=$this->db->one("SELECT id,status,total FROM orders WHERE tenant_id=? AND id=? AND source=? AND external_id=? AND status='pending' FOR UPDATE",[$tenant,$order,'connection:'.$connection,$inbound['external_id']]);
            if(!$local||$this->db->one('SELECT order_id FROM order_reservation_deadlines WHERE tenant_id=? AND order_id=? AND expires_at<=NOW() FOR UPDATE',[$tenant,$order]))throw new HttpError(409,'Bekleyen etkin rezervasyon bulunamadı.');
            if($this->db->one('SELECT id FROM documents WHERE tenant_id=? AND order_id=?',[$tenant,$order])||$this->db->one('SELECT id FROM shipments WHERE tenant_id=? AND order_id=?',[$tenant,$order])||$this->db->one('SELECT id FROM partial_shipments WHERE tenant_id=? AND order_id=?',[$tenant,$order]))throw new HttpError(409,'Belge veya gönderi bulunan sipariş önce uzlaştırılmalıdır.');
            if($this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND order_id=?',[$tenant,$order])||$this->db->one('SELECT id FROM return_requests WHERE tenant_id=? AND order_id=?',[$tenant,$order]))throw new HttpError(409,'İade geçmişi bulunan sipariş değiştirilemez.');
            (new InboundOrderStatus($this->db))->synchronize($tenant,$connection,$order,$canonical);
            $items=$this->db->all('SELECT i.id,i.quantity,i.unit_price,i.variant_id,v.sku,d.warehouse_id,d.unit_cost,d.vat_rate,d.reserved FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.order_id=i.order_id AND d.item_id=i.id WHERE i.tenant_id=? AND i.order_id=? ORDER BY i.variant_id,d.warehouse_id,i.id FOR UPDATE',[$tenant,$order]);
            $plan=self::reservationPlan($items,$revision['remaining']);
            $lines=[];$gross=0;$released=0;
            foreach($items as $i=>$item){
                $qty=$plan[$i];$released+=(int)$item['quantity']-$qty;
                if(!$qty)continue;
                $gross+=Money::multiply(Money::minor($item['unit_price']),$qty);Money::decimal($gross);
                $lines[$i]=['qty'=>$qty,'unit'=>$item['unit_price'],'vat'=>$item['vat_rate']];
            }
            if(!$released||!$lines)throw new HttpError(409,'İptal miktarı yerel rezervasyonla eşleşmiyor.');
            $discount=Money::minor($revision['amounts']['discount']);
            $lines=array_combine(array_keys($lines),OrderAdjustments::allocate(array_values($lines),$discount,$revision['amounts']));
            $allocations=new StockAllocations($this->db);$reservations=new Reservations($this->db);
            foreach($items as $i=>$item){
                $qty=$plan[$i];$delta=(int)$item['quantity']-$qty;$itemId=(int)$item['id'];
                $variant=(int)$item['variant_id'];$warehouse=(int)$item['warehouse_id'];
                $allocated=$allocations->itemConnection($tenant,$itemId);
                if($qty===0){
                    // Pending-only removal. Dependent fulfillment/return rows must never be deleted.
                    $this->db->execute('DELETE FROM order_stock_allocations WHERE tenant_id=? AND item_id=?',[$tenant,$itemId]);
                    $this->db->execute('DELETE FROM order_line_adjustments WHERE tenant_id=? AND order_id=? AND item_id=?',[$tenant,$order,$itemId]);
                    $this->db->execute('DELETE FROM order_line_details WHERE tenant_id=? AND order_id=? AND item_id=?',[$tenant,$order,$itemId]);
                    $this->db->execute('DELETE FROM order_items WHERE tenant_id=? AND order_id=? AND id=?',[$tenant,$order,$itemId]);
                }else{
                    $line=$lines[$i];$a=$line['adjustments'];
                    $this->db->execute('UPDATE order_items SET quantity=? WHERE tenant_id=? AND order_id=? AND id=?',[$qty,$tenant,$order,$itemId]);
                    $this->db->execute('UPDATE order_line_details SET vat_total=? WHERE tenant_id=? AND order_id=? AND item_id=?',[$line['tax'],$tenant,$order,$itemId]);
                    $this->db->execute('UPDATE order_line_adjustments SET discount=?,commission=?,shipping_cost=?,other_cost=? WHERE tenant_id=? AND order_id=? AND item_id=?',[$a['discount'],$a['commission'],$a['shipping_cost'],$a['other_cost'],$tenant,$order,$itemId]);
                }
                if($delta){
                    if($allocated!==null)$allocations->change($tenant,$variant,$warehouse,$allocated,0,-$delta);
                    $reservations->change($tenant,$variant,$warehouse,-$delta);
                    (new OrderOperations($this->db))->history($tenant,$order,(int)$actor['id'],'reservation.line_revised',json_encode(['item'=>$itemId,'sku'=>$item['sku'],'warehouse'=>$warehouse,'before'=>(int)$item['quantity'],'after'=>$qty],JSON_THROW_ON_ERROR));
                }
            }
            $amounts=$revision['amounts'];$total=Money::decimal($gross-$discount);
            $this->db->execute('UPDATE orders SET total=? WHERE tenant_id=? AND id=?',[$total,$tenant,$order]);
            $this->db->execute('UPDATE order_details SET commission=?,shipping_cost=?,other_cost=? WHERE tenant_id=? AND order_id=?',[$amounts['commission'],$amounts['shipping_cost'],$amounts['other_cost'],$tenant,$order]);
            $this->db->execute('INSERT INTO provider_pending_revisions(tenant_id,connection_id,external_id,reference,revision_hash,order_id,job_id) VALUES(?,?,?,?,?,?,?)',[$tenant,$connection,$inbound['external_id'],$reference,$hash,$order,$expectedJob]);
            $this->db->execute("UPDATE provider_order_snapshots SET state='observed' WHERE tenant_id=? AND connection_id=? AND external_id=?",[$tenant,$connection,$inbound['external_id']]);
            Audit::record($this->db,$actor,'provider.pending.revision','order='.$order.'; hash='.$hash.'; released='.$released);
            (new OrderOperations($this->db))->history($tenant,$order,(int)$actor['id'],'reservation.partial_cancel',(string)$released);
            return $order;
        });
    }
}
