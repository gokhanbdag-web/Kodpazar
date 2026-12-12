<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Quantities reserved by a package are disjoint from unshipped refunds.
 * Historical refunds without coverage are conservatively treated as unshipped. */
final class ShipmentCoverage
{
    public function __construct(private Database $db) {}

    public function lock(int $tenant,int $order): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Order transaction required.');
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]))throw new HttpError(404,'Firma bulunamadı.');
        if(!$this->db->one('SELECT id FROM orders WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$order]))throw new HttpError(404,'Sipariş bulunamadı.');
    }

    public function rows(int $tenant,int $order,?int $excludeRequest=null): array
    {
        $sql="SELECT i.id,v.sku,i.quantity,
            COALESCE((SELECT SUM(x.quantity) FROM partial_shipment_items x JOIN partial_shipments s ON s.tenant_id=x.tenant_id AND s.id=x.shipment_id WHERE x.tenant_id=i.tenant_id AND x.item_id=i.id AND s.order_id=i.order_id AND s.status NOT IN ('cancelled','rejected')),0) packaged,
            COALESCE((SELECT SUM(x.quantity) FROM partial_shipment_items x JOIN partial_shipments s ON s.tenant_id=x.tenant_id AND s.id=x.shipment_id WHERE x.tenant_id=i.tenant_id AND x.item_id=i.id AND s.order_id=i.order_id AND s.status IN ('delivered','returned')),0) delivered,
            COALESCE((SELECT SUM(r.quantity-COALESCE(c.delivered_quantity,0)) FROM order_returns r LEFT JOIN return_shipment_coverage c ON c.return_id=r.id WHERE r.tenant_id=i.tenant_id AND r.item_id=i.id AND r.order_id=i.order_id),0) unshipped_returns,
            COALESCE((SELECT SUM(c.delivered_quantity) FROM order_returns r JOIN return_shipment_coverage c ON c.return_id=r.id WHERE r.tenant_id=i.tenant_id AND r.item_id=i.id AND r.order_id=i.order_id),0) delivered_returns,
            COALESCE((SELECT SUM(r.quantity) FROM return_requests r WHERE r.tenant_id=i.tenant_id AND r.item_id=i.id AND r.status IN ('requested','approved','received') AND r.id<>?),0) pending_returns
            FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE i.tenant_id=? AND i.order_id=? ORDER BY i.id";
        $rows=$this->db->all($sql,[$excludeRequest??0,$tenant,$order]);
        foreach($rows as &$r){
            $r['remaining']=(int)$r['pending_returns']>0?0:max(0,(int)$r['quantity']-(int)$r['packaged']-(int)$r['unshipped_returns']);
        }
        unset($r);
        return $rows;
    }

    public function returnUnits(int $tenant,int $order,int $item,int $quantity,?int $request): int
    {
        $row=array_column($this->rows($tenant,$order,$request),null,'id')[$item]??null;
        if(!$row)throw new HttpError(404,'Sipariş kalemi bulunamadı.');
        $returnPackages=new ProviderReturnPackages($this->db);
        if($request!==null&&$returnPackages->verify($tenant,$order,$item,$request,$quantity))return $quantity;
        // Match the physical request to the exact held package, not aggregate
        // delivered quantities from other packages of this SKU.
        $holds=$this->db->all("SELECT h.*,l.quantity held_quantity,l.refund_reference,l.refund_amount,l.return_request_id,s.status full_status,s.external_id full_reference,s.connection_id full_connection,p.status partial_status,p.external_id partial_reference,p.connection_id partial_connection FROM provider_cancellation_shipment_holds h LEFT JOIN provider_custody_return_links l ON l.tenant_id=h.tenant_id AND l.connection_id=h.connection_id AND l.external_id=h.external_id AND l.claim_id=h.claim_id LEFT JOIN shipments s ON h.shipment_kind='full' AND s.tenant_id=h.tenant_id AND s.id=h.shipment_id AND s.order_id=? LEFT JOIN partial_shipments p ON h.shipment_kind='partial' AND p.tenant_id=h.tenant_id AND p.id=h.shipment_id AND p.order_id=? WHERE h.tenant_id=? AND h.item_id=? FOR UPDATE",[$order,$order,$tenant,$item]);
        if($holds){
            if($request===null)throw new HttpError(409,'Kargo incelemesinde açık fiziksel iade talebi gerekli.');
            $remote=$this->db->all("SELECT c.connection_id,c.payload FROM channel_records c JOIN return_requests q ON q.tenant_id=c.tenant_id AND q.id=c.local_id WHERE c.tenant_id=? AND c.kind='return' AND q.id=? AND q.order_id=? AND q.item_id=? AND q.quantity=? AND q.status IN ('approved','received') FOR UPDATE",[$tenant,$request,$order,$item,$quantity]);
            if(count($remote)!==1)throw new HttpError(409,'Tek sağlayıcı iade kaydı gerekli.');
            $data=json_decode($remote[0]['payload'],true,32,JSON_THROW_ON_ERROR);$matches=[];
            foreach($holds as $hold){
                if((int)$hold['connection_id']===(int)$remote[0]['connection_id']&&$hold['external_id']===($data['order_external_id']??null)&&$row['sku']===($data['sku']??null)&&($data['status']??null)==='refunded'&&$hold['refund_reference']!==null&&$hold['refund_reference']===($data['refund_reference']??null)&&(int)$hold['held_quantity']===$quantity&&(int)($data['quantity']??0)===$quantity&&isset($data['refund_amount'])&&Money::minor($hold['refund_amount'])===Money::minor($data['refund_amount']))$matches[]=$hold;
            }
            if(count($matches)!==1)throw new HttpError(409,'Fiziksel iade kanıtı belirli paket ile eşleşmiyor.');
            $hold=$matches[0];
            $allocation=(new ProviderCustodyPackages($this->db))->validate($hold,$order,$item,$quantity,true);
            if(isset($data['carrier_packages'])&&$allocation!==ProviderReturnPackages::normalize($data['carrier_packages'],$quantity))throw new HttpError(409,'Eski taşıyıcı dağılımı yeni kanıtla eşleşmiyor.');
            if($hold['return_request_id']!==null&&(int)$hold['return_request_id']!==$request)throw new HttpError(409,'Paket kanıtı başka fiziksel iade talebine bağlı.');
            if($hold['return_request_id']===null){
                if($this->db->one('SELECT claim_id FROM provider_custody_return_links WHERE return_request_id=? FOR UPDATE',[$request]))throw new HttpError(409,'İade talebi başka paket ile eşleşmiş.');
                $this->db->execute('UPDATE provider_custody_return_links SET return_request_id=? WHERE tenant_id=? AND connection_id=? AND external_id=? AND claim_id=?',[$request,$tenant,$hold['connection_id'],$hold['external_id'],$hold['claim_id']]);
            }
            return $quantity;
        }
        if($request!==null){
            foreach($this->db->all("SELECT payload FROM channel_records WHERE tenant_id=? AND kind='return' AND local_id=? FOR UPDATE",[$tenant,$request]) as $remote){
                $evidence=json_decode($remote['payload'],true,32,JSON_THROW_ON_ERROR);
                if(isset($evidence['carrier_packages']))throw new HttpError(409,'Fiziksel teslimden önce sağlayıcı paket kanıtını bağlayın.');
            }
        }
        if($this->db->one("SELECT e.request_id FROM provider_return_package_evidence e JOIN return_requests q ON q.tenant_id=e.tenant_id AND q.id=e.request_id WHERE e.tenant_id=? AND e.item_id=? AND q.status<>'rejected' FOR UPDATE",[$tenant,$item]))throw new HttpError(409,'Bu kalemde paket bazlı fiziksel iade kanıtı gerekli.');
        $full=$this->db->one('SELECT status FROM shipments WHERE tenant_id=? AND order_id=?',[$tenant,$order]);
        if($full&&!in_array($full['status'],['cancelled','rejected','delivered','returned'],true))throw new HttpError(409,'Gönderi teslimi veya iptali doğrulanmadan iade kaydedilemez.');
        if($full&&in_array($full['status'],['delivered','returned'],true))return $quantity;
        $delivered=max(0,(int)$row['delivered']-(int)$row['delivered_returns']);
        $unshipped=max(0,(int)$row['quantity']-(int)$row['packaged']-(int)$row['unshipped_returns']);
        // Open requests reserve the total return entitlement. Do not overlap an unresolved package.
        if($quantity+(int)$row['pending_returns']>$delivered+$unshipped)throw new HttpError(409,'İade, teslimi veya iptali doğrulanmamış gönderiyle çakışıyor.');
        return min($quantity,$delivered);
    }

    public function record(int $return,int $delivered): void
    {
        $this->db->execute('INSERT INTO return_shipment_coverage(return_id,delivered_quantity) VALUES(?,?)',[$return,$delivered]);
    }

    public function stageAllowed(int $tenant,int $order,string $stage): void
    {
        if(!in_array($stage,['shipped','delivered'],true))return;
        if(!$this->db->one('SELECT id FROM partial_shipments WHERE tenant_id=? AND order_id=? LIMIT 1',[$tenant,$order]))return;
        foreach($this->rows($tenant,$order) as $r){
            $needed=(int)$r['quantity']-(int)$r['unshipped_returns'];
            if((int)$r['pending_returns']>0)throw new HttpError(409,'Açık iade talebini sonuçlandırın.');
            if($stage==='delivered'&&(int)$r['delivered']<$needed)throw new HttpError(409,'Tüm gönderiler teslim edilmedi.');
            if($stage==='shipped'){
                $confirmed=(int)$this->db->one("SELECT COALESCE(SUM(x.quantity),0) n FROM partial_shipment_items x JOIN partial_shipments s ON s.tenant_id=x.tenant_id AND s.id=x.shipment_id WHERE x.tenant_id=? AND x.item_id=? AND s.order_id=? AND s.status IN ('in_transit','delivered','returned')",[$tenant,$r['id'],$order])['n'];
                if($confirmed<$needed)throw new HttpError(409,'Tüm kalemlerin kargoya verildiği doğrulanmadı.');
            }
        }
    }
}
