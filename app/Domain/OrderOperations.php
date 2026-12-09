<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AuditChanges,Database,HttpError};

final class OrderOperations
{
    public const STAGES=['new'=>'Yeni','preparing'=>'Hazırlanıyor','packed'=>'Paketlendi','shipped'=>'Kargolandı','delivered'=>'Teslim edildi'];
    public function __construct(private Database $db) {}

    public function search(int $tenant,array $filters): array
    {
        $sql="SELECT o.*,COALESCE(op.stage,'new') stage,d.customer_name FROM orders o LEFT JOIN order_operations op ON op.tenant_id=o.tenant_id AND op.order_id=o.id LEFT JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE o.tenant_id=?";
        $args=[$tenant];
        $q=trim((string)($filters['q']??''));
        if($q!==''){$q='%'.substr($q,0,150).'%';$sql.=' AND (o.external_id LIKE ? OR d.customer_name LIKE ?)';array_push($args,$q,$q);}
        if(in_array($filters['status']??'',['paid','pending','cancelled'],true)){$sql.=' AND o.status=?';$args[]=$filters['status'];}
        if(isset(self::STAGES[$filters['stage']??''])){$sql.=" AND COALESCE(op.stage,'new')=?";$args[]=$filters['stage'];}
        if((int)($filters['before']??0)>0){$sql.=' AND o.id<?';$args[]=(int)$filters['before'];}
        return $this->db->all($sql.' ORDER BY o.id DESC LIMIT 50',$args);
    }

    public function detail(int $tenant,int $order): array
    {
        $record=$this->db->one("SELECT o.*,COALESCE(op.stage,'new') stage,rd.expires_at reservation_expires_at FROM orders o LEFT JOIN order_reservation_deadlines rd ON rd.tenant_id=o.tenant_id AND rd.order_id=o.id LEFT JOIN order_operations op ON op.tenant_id=o.tenant_id AND op.order_id=o.id WHERE o.tenant_id=? AND o.id=?",[$tenant,$order]);
        if(!$record)throw new HttpError(404,'Sipariş bulunamadı.');
        return ['order'=>$record,'coverage'=>(new ShipmentCoverage($this->db))->rows($tenant,$order),'details'=>$this->db->one('SELECT * FROM order_details WHERE tenant_id=? AND order_id=?',[$tenant,$order])??[],
            'items'=>$this->db->all('SELECT i.*,v.sku,w.name warehouse,d.vat_rate,d.vat_total,COALESCE(a.discount,0) discount,COALESCE(a.commission,0) allocated_commission,COALESCE(a.shipping_cost,0) allocated_shipping,COALESCE(a.other_cost,0) allocated_other FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id LEFT JOIN order_line_details d ON d.tenant_id=i.tenant_id AND d.order_id=i.order_id AND d.item_id=i.id LEFT JOIN order_line_adjustments a ON a.item_id=i.id AND a.tenant_id=i.tenant_id AND a.order_id=i.order_id LEFT JOIN warehouses w ON w.tenant_id=d.tenant_id AND w.id=d.warehouse_id WHERE i.tenant_id=? AND i.order_id=? ORDER BY i.id',[$tenant,$order]),
            'history'=>$this->db->all('SELECT h.*,u.email FROM order_history h LEFT JOIN account_identities u ON u.tenant_id=h.tenant_id AND u.id=h.user_id WHERE h.tenant_id=? AND h.order_id=? ORDER BY h.id DESC LIMIT 200',[$tenant,$order])];
    }

    public function history(int $tenant,int $order,?int $user,string $event,string $body): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Order history requires transaction.');
        $this->db->execute('INSERT INTO order_history(tenant_id,order_id,user_id,event_type,body) VALUES(?,?,?,?,?)',[$tenant,$order,$user,$event,$body]);
    }

    public function note(int $tenant,int $order,int $user,string $body): void
    {
        $body=trim($body);
        if($body===''||strlen($body)>2000)throw new \InvalidArgumentException('Not boş veya çok uzun.');
        $this->db->transaction(function()use($tenant,$order,$user,$body){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            if(!$this->db->one('SELECT id FROM orders WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$order]))throw new HttpError(404,'Sipariş bulunamadı.');
            if($this->db->one('SELECT order_id FROM order_privacy_erasure WHERE tenant_id=? AND order_id=?',[$tenant,$order]))throw new HttpError(409,'Kişisel alanları temizlenmiş siparişe not eklenemez.');
            if(!$this->db->one('SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 FOR UPDATE',[$tenant,$user]))throw new HttpError(403,'Geçersiz işlem kullanıcısı.');
            $this->history($tenant,$order,$user,'note',$body);
        });
    }

    public function stage(int $tenant,int $order,int $user,string $next): void
    {
        $this->db->transaction(function()use($tenant,$order,$user,$next){
            (new ShipmentCoverage($this->db))->lock($tenant,$order);
            $record=$this->db->one('SELECT status FROM orders WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$order]);
            if(!$record||$record['status']!=='paid')throw new HttpError(409,'Yalnız ödenmiş sipariş işlenebilir.');
            $current=$this->db->one('SELECT stage FROM order_operations WHERE tenant_id=? AND order_id=? FOR UPDATE',[$tenant,$order])['stage']??'new';
            if(!$this->db->one('SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 FOR UPDATE',[$tenant,$user]))throw new HttpError(403,'Geçersiz işlem kullanıcısı.');
            if($current===$next)return;
            $sequence=array_keys(self::STAGES);
            $position=array_search($current,$sequence,true);
            if(!isset($sequence[$position+1])||$sequence[$position+1]!==$next)throw new HttpError(409,'Geçersiz operasyon durumu geçişi.');
            (new ShipmentCoverage($this->db))->stageAllowed($tenant,$order,$next);
            $this->db->execute('INSERT INTO order_operations(tenant_id,order_id,stage) VALUES(?,?,?) ON DUPLICATE KEY UPDATE stage=VALUES(stage)',[$tenant,$order,$next]);
            $this->history($tenant,$order,$user,'stage',$current.' → '.$next);
            AuditChanges::record($this->db,$tenant,$user,'order_stage',$order,['stage'=>$current],['stage'=>$next]);
        });
    }

    public function bulkStage(int $tenant,int $user,array $ids,string $next): array
    {
        $ids=BulkCatalog::ids($ids);
        if(!in_array($next,['preparing','packed','shipped','delivered'],true))throw new HttpError(422,'Geçersiz operasyon durumu.');
        $updated=0;$errors=[];
        foreach($ids as $id){
            try{$this->stage($tenant,$id,$user,$next);$updated++;}
            catch(HttpError $e){$errors[]=['order'=>$id,'message'=>$e->getMessage()];}
        }
        return ['updated'=>$updated,'errors'=>$errors];
    }

    public function export(int $tenant,array $filters): void
    {
        $rows=[['Sipariş','Kaynak','Ödeme durumu','Operasyon','Müşteri','Tutar','Tarih']];
        foreach($this->search($tenant,$filters) as $o)$rows[]=[$o['external_id'],$o['source'],$o['status'],self::STAGES[$o['stage']],$o['customer_name'],(float)$o['total'],$o['created_at']];
        Xlsx::download('kodpazar-siparisler',$rows);
    }
}
