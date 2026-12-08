<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class Reservations
{
    public function __construct(private Database $db) {}

    public function adjust(int $tenant, int $variant, int $warehouse, int $delta,?int $actor=null): void
    {
        $this->db->transaction(function()use($tenant,$variant,$warehouse,$delta,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->change($tenant,$variant,$warehouse,$delta,true,$actor);
        });
    }

    public function change(int $tenant,int $variant,int $warehouse,int $delta,bool $audit=false,?int $actor=null): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Transaction required.');
        if($delta===0)throw new \InvalidArgumentException('Rezervasyon değişimi sıfır olamaz.');
        $allocations=new StockAllocations($this->db);$allocations->lock($tenant);
        $keys=[$tenant,$variant,$warehouse];
        $row=$this->db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',$keys);
        if(!$row)throw new HttpError(404,'Stok kaydı bulunamadı.');
        $next=(int)$row['reserved']+$delta;
        $protected=(int)$this->db->one(
            'SELECT COALESCE(SUM(i.quantity),0) n FROM order_line_details d JOIN order_items i ON i.id=d.item_id AND i.tenant_id=d.tenant_id AND i.order_id=d.order_id WHERE d.tenant_id=? AND i.variant_id=? AND d.warehouse_id=? AND d.reserved=1',
            $keys
        )['n'];
        $protected+=(int)$this->db->one('SELECT COALESCE(SUM(quantity),0) n FROM manual_reservations WHERE tenant_id=? AND variant_id=? AND warehouse_id=? AND released_at IS NULL',$keys)['n'];
        if($next<$protected||$next>(int)$row['quantity'])throw new HttpError(422,'Rezervasyon miktarı stok veya sipariş rezervasyonu sınırını aşıyor.');
        $allocations->protect($tenant,$variant,$warehouse,(int)$row['quantity'],$next);
        $this->db->execute('UPDATE inventory SET reserved=? WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$next,...$keys]);
        if($audit)\KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'stock_reservation',$variant,['reserved'=>(int)$row['reserved']],['reserved'=>$next],['warehouse_id'=>$warehouse]);
        (new SyncQueue($this->db))->forVariant($tenant,$variant,'sync_stock');
        (new StockThresholds($this->db))->crossing($tenant,$variant,$warehouse,(int)$row['quantity']-(int)$row['reserved'],(int)$row['quantity']-$next);
        (new Events($this->db))->emit($tenant,'stock.reserved',['variant_id'=>$variant,'warehouse_id'=>$warehouse,'delta'=>$delta,'reserved'=>$next,'available'=>(int)$row['quantity']-$next]);
    }
}
