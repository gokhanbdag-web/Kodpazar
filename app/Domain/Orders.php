<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AuditChanges,Database,HttpError};

final class Orders
{
    public function __construct(private Database $db) {}

    public function record(int $tenant,string $source,string $external,int $variant,int $warehouse,int $qty,string $price): int
    {
        return $this->recordMany($tenant,$source,$external,[['variant_id'=>$variant,'warehouse_id'=>$warehouse,'quantity'=>$qty,'price'=>$price]],[],'paid');
    }

    public function recordMany(int $tenant,string $source,string $external,array $lines,array $details,string $status,?int $user=null): int
    {
        $external=trim($external);
        if($external===''||strlen($external)>190||$source===''||strlen($source)>100||!in_array($status,['paid','pending'],true)||count($lines)<1||count($lines)>100){
            throw new \InvalidArgumentException('Geçersiz sipariş.');
        }
        $requestHash=OrderCreation::fingerprint($lines,$details,$status);
        $minutes=ReservationExpiry::minutes($details,$source,$status);
        $discount=Money::minor(($details['discount']??'')===''?'0':$details['discount']);
        $address=(int)($details['customer_address_id']??0);
        if($address&& !in_array($source,['manual','api'],true))throw new \InvalidArgumentException('Kayıtlı adres yalnız yerel siparişlerde kullanılabilir.');
        return $this->db->transaction(function()use($tenant,$source,$external,$lines,$details,$status,$minutes,$discount,$address,$user,$requestHash){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->requireActor($tenant,$user);
            $existing=$this->db->one('SELECT id FROM orders WHERE tenant_id=? AND source=? AND external_id=?',[$tenant,$source,$external]);
            if($existing){
                $prior=$this->db->one('SELECT request_hash FROM order_creation_requests WHERE order_id=?',[$existing['id']]);
                if($prior&&!hash_equals($prior['request_hash'],$requestHash))throw new HttpError(409,'Sipariş referansı farklı içerikle kullanılmış.');
                return (int)$existing['id'];
            }
            if($address)$details=(new CustomerBook($this->db))->snapshot($tenant,$address)+$details;
            $details=OrderData::normalize($details);
            $stockAllocations=new StockAllocations($this->db);$connection=$stockAllocations->connection($tenant,$source);
            $normalized=[];$total=0;$allocated=[];
            foreach($lines as $line){
                $variant=OrderCreation::integer($line['variant_id']??null,1,PHP_INT_MAX);$warehouse=OrderCreation::integer($line['warehouse_id']??0,0,PHP_INT_MAX);$qty=OrderCreation::integer($line['quantity']??null,1,100000);
                if($qty<1||$qty>100000)throw new \InvalidArgumentException('Geçersiz sipariş adedi.');
                $item=$this->db->one('SELECT p.active,COALESCE(vc.cost,p.cost) cost,COALESCE(s.vat_rate,0) vat_rate FROM variants v JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id LEFT JOIN variant_costs vc ON vc.tenant_id=v.tenant_id AND vc.variant_id=v.id LEFT JOIN product_specs s ON s.tenant_id=p.tenant_id AND s.product_id=p.id WHERE v.tenant_id=? AND v.id=?',[$tenant,$variant]);
                if($this->db->one('SELECT d.product_id FROM catalog_cost_drafts d JOIN variants v ON v.tenant_id=d.tenant_id AND v.product_id=d.product_id WHERE v.tenant_id=? AND v.id=?',[$tenant,$variant]))throw new HttpError(409,'Alış maliyeti onaylanmamış ürün siparişe eklenemez.');
                if($item&&!$item['active']&&in_array($source,['manual','api'],true))throw new HttpError(409,'Arşivlenmiş ürün yerel siparişe eklenemez.');
                if($warehouse===0){
                    $candidates=$this->db->all('SELECT i.warehouse_id,i.quantity-i.reserved available FROM inventory i LEFT JOIN warehouse_profiles wp ON wp.tenant_id=i.tenant_id AND wp.warehouse_id=i.warehouse_id WHERE i.tenant_id=? AND i.variant_id=? ORDER BY COALESCE(wp.priority,100),i.warehouse_id FOR UPDATE',[$tenant,$variant]);
                    foreach($candidates as $candidate){$key=$variant.':'.$candidate['warehouse_id'];if($stockAllocations->available($tenant,$variant,(int)$candidate['warehouse_id'],$connection)-($allocated[$key]??0)>=$qty){$warehouse=(int)$candidate['warehouse_id'];break;}}
                    if($warehouse===0)throw new HttpError(409,'Yeterli stoklu depo bulunamadı.');
                }
                $key=$variant.':'.$warehouse;$allocated[$key]=($allocated[$key]??0)+$qty;
                if(!$item||!$this->db->one('SELECT id FROM warehouses WHERE tenant_id=? AND id=?',[$tenant,$warehouse]))throw new HttpError(404,'Ürün veya depo bulunamadı.');
                if($stockAllocations->available($tenant,$variant,$warehouse,$connection)<$allocated[$key])throw new HttpError(409,'Sipariş için kullanılabilir stok yetersiz.');
                $unit=Money::minor($line['price']??'');$gross=Money::multiply($unit,$qty);$vat=Money::minor(($line['vat_rate']??'')===''?$item['vat_rate']:$line['vat_rate']);
                $tax=Money::includedVat($gross,$vat);
                Money::multiply(Money::minor($item['cost']),$qty);
                $total+=$gross;Money::decimal($total);
                $normalized[]=['variant'=>$variant,'warehouse'=>$warehouse,'qty'=>$qty,'unit'=>Money::decimal($unit),'cost'=>$item['cost'],'vat'=>Money::decimal($vat),'tax'=>Money::decimal($tax)];
            }
            usort($normalized,static fn($a,$b)=>[$a['variant'],$a['warehouse']]<=>[$b['variant'],$b['warehouse']]);
            $normalized=OrderAdjustments::allocate($normalized,$discount,$details);
            $this->db->execute('INSERT INTO orders(tenant_id,source,external_id,status,total) VALUES(?,?,?,?,?)',[$tenant,$source,$external,$status,Money::decimal($total-$discount)]);
            $id=$this->db->id();
            $this->db->execute('INSERT INTO order_creation_requests(order_id,request_hash) VALUES(?,?)',[$id,$requestHash]);
            $columns=array_keys($details);
            $this->db->execute(
                'INSERT INTO order_details(tenant_id,order_id,'.implode(',',$columns).',paid_at) VALUES(?,?,'.implode(',',array_fill(0,count($columns),'?')).',?)',
                [$tenant,$id,...array_values($details),$status==='paid'?date('Y-m-d H:i:s'):null]
            );
            if($address)(new CustomerBook($this->db))->link($tenant,$id,$address);
            $inventory=new Inventory($this->db);$reservations=new Reservations($this->db);
            foreach($normalized as $line){
                $this->db->execute('INSERT INTO order_items(tenant_id,order_id,variant_id,quantity,unit_price) VALUES(?,?,?,?,?)',[$tenant,$id,$line['variant'],$line['qty'],$line['unit']]);
                $itemId=$this->db->id();
                $this->db->execute('INSERT INTO order_line_details(item_id,tenant_id,order_id,warehouse_id,unit_cost,vat_rate,vat_total,reserved) VALUES(?,?,?,?,?,?,?,?)',[$itemId,$tenant,$id,$line['warehouse'],$line['cost'],$line['vat'],$line['tax'],(int)($status==='pending')]);
                (new OrderAdjustments($this->db))->save($tenant,$id,$itemId,$line['adjustments']);
                if($connection!==null&&$stockAllocations->exclusive($tenant,$line['variant'])){
                    $stockAllocations->recordItem($tenant,$itemId,$connection);
                    $stockAllocations->change($tenant,$line['variant'],$line['warehouse'],$connection,$status==='paid'?-$line['qty']:0,$status==='pending'?$line['qty']:0);
                }
                if($status==='pending')$reservations->change($tenant,$line['variant'],$line['warehouse'],$line['qty']);
                else $inventory->change($tenant,$line['variant'],$line['warehouse'],-$line['qty'],'order:'.$id);
            }
            if($minutes!==null)(new ReservationExpiry($this->db))->schedule($tenant,$id,$minutes);
            (new OrderOperations($this->db))->history($tenant,$id,$user,'payment',$status);
            $origin=$user!==null?'panel':($source==='api'?'api':(str_starts_with($source,'connection:')?'channel':'system'));
            AuditChanges::record($this->db,$tenant,$user,'order_payment',$id,[],['status'=>$status,'origin'=>$origin,'total'=>Money::decimal($total-$discount)]);
            (new Events($this->db))->emit($tenant,'order.created',['order_id'=>$id,'status'=>$status]);
            if($status==='paid'){(new Events($this->db))->emit($tenant,'order.paid',['order_id'=>$id]);FulfillmentRules::paid($this->db,$tenant,$id);}
            return $id;
        });
    }

    public function transition(int $tenant,int $id,string $action,?int $user=null,string $origin='system'): void
    {
        if(!in_array($action,['pay','cancel'],true))throw new \InvalidArgumentException('Geçersiz sipariş işlemi.');
        if(!in_array($origin,['system','channel','expiry'],true)||($user!==null&&$origin!=='system'))throw new \InvalidArgumentException('Invalid order transition origin.');
        $this->db->transaction(function()use($tenant,$id,$action,$user,$origin){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $order=$this->db->one('SELECT status FROM orders WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$order)throw new HttpError(404,'Sipariş bulunamadı.');
            $this->requireActor($tenant,$user);
            if(($action==='pay'&&$order['status']==='paid')||($action==='cancel'&&$order['status']==='cancelled'))return;
            if(($action==='pay'&&$order['status']!=='pending')||($action==='cancel'&&!in_array($order['status'],['pending','paid'],true)))throw new HttpError(409,'Sipariş durumu işleme uygun değil.');
            if($action==='pay'&&$this->db->one("SELECT s.external_id FROM provider_order_snapshots s JOIN inbound_records r ON r.tenant_id=s.tenant_id AND r.connection_id=s.connection_id AND r.external_id=s.external_id AND r.kind='order' JOIN orders o ON o.tenant_id=r.tenant_id AND o.id=r.local_id AND o.source=CONCAT('connection:',r.connection_id) WHERE o.tenant_id=? AND o.id=? AND s.state='review' FOR UPDATE",[$tenant,$id]))throw new HttpError(409,'Sağlayıcı sipariş farkını ödeme öncesinde uzlaştırın.');
            if($action==='pay'&&$this->db->one('SELECT order_id FROM order_reservation_deadlines WHERE tenant_id=? AND order_id=? AND expires_at<=NOW() FOR UPDATE',[$tenant,$id]))throw new HttpError(409,'Rezervasyon süresi doldu. Yeni sipariş oluşturun.');
            if($action==='cancel'&&$this->db->one("SELECT order_id FROM order_operations WHERE tenant_id=? AND order_id=? AND stage IN ('shipped','delivered')",[$tenant,$id]))throw new HttpError(409,'Gönderilmiş sipariş için iade süreci kullanılmalıdır.');
            if($action==='cancel'&&$this->db->one("SELECT id FROM return_requests WHERE tenant_id=? AND order_id=? AND status IN ('requested','approved','received')",[$tenant,$id]))throw new HttpError(409,'Açık iade talebini sonuçlandırın.');
            if($action==='cancel'&&$this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND order_id=?',[$tenant,$id]))throw new HttpError(409,'İade kaydı bulunan sipariş bütünüyle iptal edilemez.');
            if($action==='cancel'&&($this->db->one('SELECT id FROM documents WHERE tenant_id=? AND order_id=?',[$tenant,$id])||$this->db->one('SELECT id FROM shipments WHERE tenant_id=? AND order_id=?',[$tenant,$id])||$this->db->one('SELECT id FROM partial_shipments WHERE tenant_id=? AND order_id=?',[$tenant,$id])))throw new HttpError(409,'Belge veya gönderi işlemi bulunan sipariş önce uzlaştırılmalıdır.');
            $items=$this->db->all('SELECT i.id,i.variant_id,i.quantity,d.warehouse_id,d.reserved FROM order_items i LEFT JOIN order_line_details d ON d.item_id=i.id AND d.tenant_id=i.tenant_id AND d.order_id=i.order_id WHERE i.tenant_id=? AND i.order_id=? ORDER BY i.variant_id,d.warehouse_id,i.id',[$tenant,$id]);
            if(!$items)throw new HttpError(409,'Sipariş kalemleri eksik.');
            $inventory=new Inventory($this->db);$reservations=new Reservations($this->db);
            $stockAllocations=new StockAllocations($this->db);
            foreach($items as $item){
                if(!$item['warehouse_id'])throw new HttpError(409,'Eski siparişte depo bilgisi yok; otomatik stok işlemi yapılamaz.');
                $variant=(int)$item['variant_id'];$warehouse=(int)$item['warehouse_id'];$qty=(int)$item['quantity'];
                if($order['status']==='pending'){
                    if(!(int)$item['reserved'])throw new HttpError(409,'Sipariş rezervasyonu eksik.');
                    $this->db->execute('UPDATE order_line_details SET reserved=0 WHERE tenant_id=? AND item_id=?',[$tenant,$item['id']]);
                    $connection=$stockAllocations->itemConnection($tenant,(int)$item['id']);
                    if($connection!==null)$stockAllocations->change($tenant,$variant,$warehouse,$connection,$action==='pay'?-$qty:0,-$qty);
                    $reservations->change($tenant,$variant,$warehouse,-$qty);
                    if($action==='pay')$inventory->change($tenant,$variant,$warehouse,-$qty,'order:'.$id);
                }else{
                    $inventory->change($tenant,$variant,$warehouse,$qty,'cancel:'.$id);
                    $stockAllocations->restore($tenant,(int)$item['id'],$variant,$warehouse,$qty);
                }
            }
            (new ReservationExpiry($this->db))->clear($tenant,$id);
            $this->db->execute('UPDATE orders SET status=? WHERE tenant_id=? AND id=?',[$action==='pay'?'paid':'cancelled',$tenant,$id]);
            if($action==='pay')$this->db->execute('UPDATE order_details SET paid_at=NOW() WHERE tenant_id=? AND order_id=?',[$tenant,$id]);
            $next=$action==='pay'?'paid':'cancelled';
            (new OrderOperations($this->db))->history($tenant,$id,$user,'payment',$next);
            AuditChanges::record($this->db,$tenant,$user,'order_payment',$id,['status'=>$order['status']],['status'=>$next,'origin'=>$user!==null?'panel':$origin]);
            (new Events($this->db))->emit($tenant,$action==='pay'?'order.paid':'order.cancelled',['order_id'=>$id]);
            if($action==='pay')FulfillmentRules::paid($this->db,$tenant,$id);
        });
    }
    private function requireActor(int $tenant,?int $user): void
    {
        if($user!==null&&!$this->db->one('SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 FOR UPDATE',[$tenant,$user]))throw new HttpError(403,'Geçersiz işlem kullanıcısı.');
    }
}
