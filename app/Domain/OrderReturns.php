<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class OrderReturns
{
    public function __construct(private Database $db) {}

    /**
     * Record an externally confirmed refund. This does not move money or issue a tax document.
     * Stock is restored only if the operator confirms the item was physically received.
     */
    public function record(int $tenant,int $order,int $item,int $quantity,bool $restock,string $reference,?int $request=null,?string $amount=null,?int $actor=null,bool $batchChild=false): int
    {
        $reference=trim($reference);
        if(str_starts_with($reference,ProviderCancellationBatch::PREFIX)!==$batchChild)throw new HttpError(422,'Dahili iade referansı kullanılamaz.');
        if($batchChild&&(!$this->db->pdo->inTransaction()||$actor===null||$request!==null))throw new HttpError(409,'Kalem dağılımı işlemi gerekli.');
        if($quantity<1||$reference===''||strlen($reference)>190)throw new \InvalidArgumentException('İade miktarı ve doğrulama referansı gerekli.');
        return $this->db->transaction(function()use($tenant,$order,$item,$quantity,$restock,$reference,$request,$amount,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            (new ShipmentCoverage($this->db))->lock($tenant,$order);
            if($actor!==null&&!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role IN ('owner','staff') FOR UPDATE",[$tenant,$actor]))throw new HttpError(403,'Geçersiz işlem kullanıcısı.');
            if($request!==null&&!$this->db->one("SELECT id FROM return_requests WHERE tenant_id=? AND id=? AND order_id=? AND item_id=? AND quantity=? AND restock=? AND status='received' FOR UPDATE",[$tenant,$request,$order,$item,$quantity,(int)$restock]))throw new HttpError(409,'İade talebi ve gerçekleşen işlem eşleşmiyor.');
            $previous=$this->db->one('SELECT * FROM order_returns WHERE tenant_id=? AND reference=?',[$tenant,$reference]);
            if($previous){
                if($request!==null)throw new HttpError(409,'İade referansı önceden kullanıldı.');
                if((int)$previous['order_id']!==$order||(int)$previous['item_id']!==$item||(int)$previous['quantity']!==$quantity||(bool)$previous['restocked']!==$restock)throw new HttpError(409,'İade referansı farklı bir işlemde kullanılmış.');
                if($amount!==null&&$amount!==''&&Money::minor($amount)!==Money::minor($previous['refund_amount']))throw new HttpError(409,'İade referansı farklı tutarla kullanılmış.');
                return (int)$previous['id'];
            }
            $packageReference=$this->db->one('SELECT request_id FROM provider_return_package_evidence WHERE tenant_id=? AND refund_reference=? FOR UPDATE',[$tenant,$reference]);
            if($packageReference&&($request===null||(int)$packageReference['request_id']!==$request))throw new HttpError(409,'Ödeme referansı başka paket iadesine bağlı.');
            $legacyReference=$this->db->one('SELECT return_request_id FROM provider_custody_return_links WHERE tenant_id=? AND refund_reference=? FOR UPDATE',[$tenant,$reference]);
            if($legacyReference&&($request===null||(int)$legacyReference['return_request_id']!==$request))throw new HttpError(409,'Ödeme referansı eski taşıyıcı iadesine bağlı.');
            $current=$this->db->one('SELECT status FROM orders WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$order]);
            if(!$current||$current['status']!=='paid')throw new HttpError(409,'İade yalnız ödenmiş siparişe kaydedilebilir.');
            $line=$this->db->one('SELECT i.quantity,i.unit_price,i.variant_id,d.warehouse_id,d.unit_cost,d.vat_rate,COALESCE(a.discount,0) discount FROM order_items i JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.order_id=i.order_id AND d.item_id=i.id LEFT JOIN order_line_adjustments a ON a.item_id=i.id AND a.tenant_id=i.tenant_id AND a.order_id=i.order_id WHERE i.tenant_id=? AND i.order_id=? AND i.id=?',[$tenant,$order,$item]);
            if(!$line)throw new HttpError(404,'Sipariş kalemi bulunamadı.');
            $returned=(int)$this->db->one('SELECT COALESCE(SUM(quantity),0) n FROM order_returns WHERE tenant_id=? AND order_id=? AND item_id=?',[$tenant,$order,$item])['n'];
            $pending=(int)$this->db->one("SELECT COALESCE(SUM(quantity),0) n FROM return_requests WHERE tenant_id=? AND item_id=? AND status IN ('requested','approved','received') AND id<>?",[$tenant,$item,$request??0])['n'];
            if($quantity>(int)$line['quantity']-$returned-$pending)throw new HttpError(422,'İade miktarı kalan sipariş adedinden fazla.');
            $coverage=new ShipmentCoverage($this->db);$delivered=$coverage->returnUnits($tenant,$order,$item,$quantity,$request);
            $unit=Money::minor($line['unit_price']);$net=Money::multiply($unit,(int)$line['quantity'])-Money::minor($line['discount']);
            $maximum=AmountAllocation::share($net,$returned+$quantity,(int)$line['quantity'])-AmountAllocation::share($net,$returned,(int)$line['quantity']);
            $refund=$amount===null||$amount===''?$maximum:Money::minor($amount);
            if($refund>$maximum)throw new HttpError(422,'İade tutarı iade edilen kalemin tutarını aşamaz.');
            $rate=Money::minor($line['vat_rate']);
            $previousGross=Money::minor($this->db->one('SELECT COALESCE(SUM(refund_amount),0) n FROM order_returns WHERE tenant_id=? AND order_id=? AND item_id=?',[$tenant,$order,$item])['n']);
            $vat=Money::includedVat($previousGross+$refund,$rate)-Money::includedVat($previousGross,$rate);
            $cost=$restock?Money::multiply(Money::minor($line['unit_cost']),$quantity):0;
            $this->db->execute('INSERT INTO order_returns(tenant_id,order_id,item_id,quantity,refund_amount,vat_adjustment,recovered_cost,restocked,reference) VALUES(?,?,?,?,?,?,?,?,?)',[$tenant,$order,$item,$quantity,Money::decimal($refund),Money::decimal($vat),Money::decimal($cost),(int)$restock,$reference]);
            $id=$this->db->id();
            $coverage->record($id,$delivered);
            if($restock){
                (new Inventory($this->db))->change($tenant,(int)$line['variant_id'],(int)$line['warehouse_id'],$quantity,'return:'.$id,'return_restock',$actor);
                (new StockAllocations($this->db))->restore($tenant,$item,(int)$line['variant_id'],(int)$line['warehouse_id'],$quantity);
            }
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'order_refund',$id,[],['quantity'=>$quantity,'refund_amount'=>Money::decimal($refund),'vat_adjustment'=>Money::decimal($vat),'recovered_cost'=>Money::decimal($cost),'restocked'=>(int)$restock],['order_id'=>$order,'item_id'=>$item]);
            (new Events($this->db))->emit($tenant,'order.returned',['order_id'=>$order,'return_id'=>$id,'item_id'=>$item,'quantity'=>$quantity,'restocked'=>$restock]);
            return $id;
        });
    }

    public function lines(int $tenant,?array $scope=null): array
    {
        [$where,$args]=ScopedOrders::condition($scope);
        return $this->db->all("SELECT i.id,i.order_id,i.quantity,i.unit_price,o.external_id,v.sku,i.quantity-COALESCE((SELECT SUM(r.quantity) FROM order_returns r WHERE r.tenant_id=i.tenant_id AND r.item_id=i.id),0) remaining FROM order_items i JOIN orders o ON o.tenant_id=i.tenant_id AND o.id=i.order_id JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.item_id=i.id AND d.order_id=i.order_id WHERE i.tenant_id=? AND o.status='paid'".$where.' HAVING remaining>0 ORDER BY i.id DESC LIMIT 500',[$tenant,...$args]);
    }

    public function rows(int $tenant,?array $scope=null): array
    {
        [$where,$args]=ScopedOrders::condition($scope);
        return $this->db->all('SELECT r.*,o.external_id,v.sku,COALESCE(rv.invoice_number,ref.invoice_number) invoice_number,COALESCE(rv.original_invoice_number,ref.original_invoice_number) original_invoice_number,COALESCE(rv.issued_on,ref.issued_on) issued_on,COALESCE(rv.id,0) invoice_revision_id,COALESCE(rv.action,\'link\') invoice_revision_action FROM order_returns r LEFT JOIN return_invoice_refs ref ON ref.return_id=r.id LEFT JOIN return_invoice_ref_revisions rv ON rv.id=(SELECT MAX(h.id) FROM return_invoice_ref_revisions h WHERE h.return_id=ref.return_id) JOIN orders o ON o.tenant_id=r.tenant_id AND o.id=r.order_id JOIN order_items i ON i.tenant_id=r.tenant_id AND i.id=r.item_id JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE r.tenant_id=?'.$where.' ORDER BY r.id DESC LIMIT 200',[$tenant,...$args]);
    }
}
