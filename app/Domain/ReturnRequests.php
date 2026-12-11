<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class ReturnRequests
{
    public const REASONS=['wrong_item'=>'Yanlış ürün','damaged'=>'Hasarlı ürün','withdrawal'=>'Cayma','defective'=>'Kusurlu ürün','other'=>'Diğer'];
    public function __construct(private Database $db) {}

    public function rows(int $tenant,?array $scope=null): array
    {
        [$where,$args]=ScopedOrders::condition($scope);
        return $this->db->all('SELECT r.*,o.external_id,v.sku,COALESCE(rv.invoice_number,ref.invoice_number) invoice_number,COALESCE(rv.original_invoice_number,ref.original_invoice_number) original_invoice_number,COALESCE(rv.issued_on,ref.issued_on) issued_on,COALESCE(rv.id,0) invoice_revision_id,COALESCE(rv.action,\'link\') invoice_revision_action FROM return_requests r LEFT JOIN return_invoice_refs ref ON ref.return_id=r.resolution_id LEFT JOIN return_invoice_ref_revisions rv ON rv.id=(SELECT MAX(h.id) FROM return_invoice_ref_revisions h WHERE h.return_id=ref.return_id) JOIN orders o ON o.tenant_id=r.tenant_id AND o.id=r.order_id JOIN order_items i ON i.tenant_id=r.tenant_id AND i.id=r.item_id JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE r.tenant_id=?'.$where.' ORDER BY r.id DESC LIMIT 200',[$tenant,...$args]);
    }

    public function create(int $tenant,int $item,int $quantity,string $reason,string $description,?int $actor=null): int
    {
        if($quantity<1||!isset(self::REASONS[$reason])||strlen($description)>2000)throw new \InvalidArgumentException('Geçersiz iade talebi.');
        return $this->db->transaction(function()use($tenant,$item,$quantity,$reason,$description,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $line=$this->db->one("SELECT i.order_id,i.quantity FROM order_items i JOIN orders o ON o.tenant_id=i.tenant_id AND o.id=i.order_id WHERE i.tenant_id=? AND i.id=? AND o.status='paid' FOR UPDATE",[$tenant,$item]);
            if(!$line)throw new HttpError(404,'Ödenmiş sipariş kalemi bulunamadı.');
            $returned=(int)$this->db->one('SELECT COALESCE(SUM(quantity),0) n FROM order_returns WHERE tenant_id=? AND item_id=?',[$tenant,$item])['n'];
            $pending=(int)$this->db->one("SELECT COALESCE(SUM(quantity),0) n FROM return_requests WHERE tenant_id=? AND item_id=? AND status IN ('requested','approved','received')",[$tenant,$item])['n'];
            if($returned+$pending+$quantity>(int)$line['quantity'])throw new HttpError(409,'İade adedi siparişin kalan adedini aşıyor.');
            $this->db->execute('INSERT INTO return_requests(tenant_id,order_id,item_id,quantity,reason,description) VALUES(?,?,?,?,?,?)',[$tenant,$line['order_id'],$item,$quantity,$reason,$description]);
            $id=$this->db->id();
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'return_request',$id,[],['status'=>'requested','quantity'=>$quantity,'reason'=>$reason],['order_id'=>(int)$line['order_id'],'item_id'=>$item]);
            (new Events($this->db))->emit($tenant,'return.requested',['order_id'=>(int)$line['order_id'],'request_id'=>$id]);
            return $id;
        });
    }

    public function advance(int $tenant,int $id,int $user,string $action,bool $restock,string $reference='',?string $amount=null): void
    {
        $this->db->transaction(function()use($tenant,$id,$user,$action,$restock,$reference,$amount){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $r=$this->db->one('SELECT * FROM return_requests WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$r)throw new HttpError(404,'İade talebi bulunamadı.');
            $next=['requested'=>['approve'=>'approved','reject'=>'rejected'],'approved'=>['receive'=>'received','reject'=>'rejected'],'received'=>['complete'=>'completed']][$r['status']][$action]??null;
            if(!$next)throw new HttpError(409,'Geçersiz iade durum geçişi.');
            if($next==='received'){
                $remote=$this->db->all("SELECT c.payload,o.external_id,v.sku,i.unit_price,d.vat_rate FROM channel_records c JOIN orders o ON o.tenant_id=c.tenant_id AND o.id=? AND o.source=CONCAT('connection:',c.connection_id) JOIN order_items i ON i.tenant_id=o.tenant_id AND i.order_id=o.id AND i.id=? JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.order_id=i.order_id AND d.item_id=i.id WHERE c.tenant_id=? AND c.kind='return' AND c.local_id=? FOR UPDATE",[$r['order_id'],$r['item_id'],$tenant,$id]);
                $linked=$this->db->all("SELECT id FROM channel_records WHERE tenant_id=? AND kind='return' AND local_id=? FOR UPDATE",[$tenant,$id]);
                if($linked){
                    if(count($linked)!==1||count($remote)!==1)throw new HttpError(409,'Tekil sağlayıcı iade bağlantısı gerekli.');
                    $evidence=json_decode($remote[0]['payload'],true,32,JSON_THROW_ON_ERROR);
                    if(($evidence['order_external_id']??null)!==$remote[0]['external_id']||($evidence['sku']??null)!==$remote[0]['sku']||(int)($evidence['quantity']??0)!==(int)$r['quantity']||in_array($evidence['status']??null,['cancelled','rejected'],true)||!ProviderReturnLine::matches($remote[0],$evidence['line_terms']??null))throw new HttpError(409,'Fiziksel teslim öncesi sağlayıcı iade kanıtı değişmiş.');
                }
                (new ShipmentCoverage($this->db))->lock($tenant,(int)$r['order_id']);
                (new ShipmentCoverage($this->db))->returnUnits($tenant,(int)$r['order_id'],(int)$r['item_id'],(int)$r['quantity'],$id);
            }
            if($next==='received'&&!$restock){
                $line=$this->db->one('SELECT i.variant_id,d.warehouse_id FROM order_items i JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.item_id=i.id AND d.order_id=i.order_id WHERE i.tenant_id=? AND i.id=? AND i.order_id=?',[$tenant,$r['item_id'],$r['order_id']]);
                if(!$line)throw new HttpError(409,'İade deposu bulunamadı.');
                (new DamagedInventory($this->db))->receiveReturn($tenant,$id,(int)$line['variant_id'],(int)$line['warehouse_id'],(int)$r['quantity'],$user);
            }
            $resolution=null;
            if($next==='completed'){
                $remote=$this->db->one("SELECT c.payload,o.external_id,v.sku,i.unit_price,d.vat_rate FROM channel_records c LEFT JOIN orders o ON o.tenant_id=c.tenant_id AND o.id=? AND o.source=CONCAT('connection:',c.connection_id) LEFT JOIN order_items i ON i.tenant_id=o.tenant_id AND i.order_id=o.id AND i.id=? LEFT JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id LEFT JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.order_id=i.order_id AND d.item_id=i.id WHERE c.tenant_id=? AND c.kind='return' AND c.local_id=? FOR UPDATE",[$r['order_id'],$r['item_id'],$tenant,$id]);
                if($remote){
                    $data=json_decode($remote['payload'],true,32,JSON_THROW_ON_ERROR);
                    if(!ProviderReturnLine::matches($remote,$data['line_terms']??null))throw new HttpError(409,'İade fiyat veya KDV kanıtı değişmiş.');
                    if(($data['order_external_id']??null)!==$remote['external_id']||($data['sku']??null)!==$remote['sku']||(int)($data['quantity']??0)!==(int)$r['quantity']||($data['status']??null)!=='refunded'||!isset($data['refund_amount'])||($data['refund_reference']??'')===''||!hash_equals($data['refund_reference'],trim($reference))||$amount===null||$amount===''||Money::minor($amount)!==Money::minor($data['refund_amount']))throw new HttpError(409,'Uzak ödeme iadesi, tutar ve referans doğrulanmadan yerel iade tamamlanamaz.');
                }
            }
            if($next==='completed')$resolution=(new OrderReturns($this->db))->record($tenant,(int)$r['order_id'],(int)$r['item_id'],(int)$r['quantity'],(bool)$r['restock'],$reference,$id,$amount,$user);
            $this->db->execute('UPDATE return_requests SET status=?,restock=?,resolution_id=? WHERE tenant_id=? AND id=?',[$next,$next==='received'?(int)$restock:$r['restock'],$resolution,$tenant,$id]);
            $after=['status'=>$next,'quantity'=>$r['quantity'],'reason'=>$r['reason'],'restock'=>$next==='received'?(int)$restock:$r['restock'],'resolution_id'=>$resolution];
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$user,'return_request',$id,$r,$after,['order_id'=>(int)$r['order_id'],'item_id'=>(int)$r['item_id']]);
            (new OrderOperations($this->db))->history($tenant,(int)$r['order_id'],$user,'return.request',$id.' · '.$next);
        });
    }
}
