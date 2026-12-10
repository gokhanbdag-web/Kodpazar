<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError};
final class Inventory {
    private Database $db;public function __construct(Database $db){$this->db=$db;}
    public function adjust(int $tenant,int $variant,int $warehouse,int $delta,string $reason,?int $actor=null): void {$this->db->transaction(function()use($tenant,$variant,$warehouse,$delta,$reason,$actor){$this->change($tenant,$variant,$warehouse,$delta,$reason,'stock_adjustment',$actor);});}
    public function transfer(int $tenant,int $variant,int $from,int $to,int $quantity,?int $actor=null): void {
        if($from===$to||$quantity<1) throw new \InvalidArgumentException('Geçersiz transfer.');
        $this->db->transaction(function()use($tenant,$variant,$from,$to,$quantity,$actor){$changes=[$from=>-$quantity,$to=>$quantity];ksort($changes);foreach($changes as $warehouse=>$delta)$this->change($tenant,$variant,(int)$warehouse,$delta,'transfer','stock_transfer',$actor);});
    }
    public function change(int $tenant,int $variant,int $warehouse,int $delta,string $reason,?string $auditEntity=null,?int $actor=null): void {
        if(!$this->db->pdo->inTransaction()) throw new \LogicException('Transaction required.');
        if(!$delta) throw new \InvalidArgumentException('Stok değişimi sıfır olamaz.');
        $allocations=new StockAllocations($this->db);$allocations->lock($tenant);
        $p=[$tenant,$variant,$warehouse];$this->db->execute('INSERT INTO inventory(tenant_id,variant_id,warehouse_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity',$p);
        $row=$this->db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',$p);$next=(int)$row['quantity']+$delta;
        if($next<(int)$row['reserved']||$next>2147483647) throw new HttpError(409,'Yetersiz stok veya stok sınırı.');
        $allocations->protect($tenant,$variant,$warehouse,$next,(int)$row['reserved']);
        $this->db->execute('UPDATE inventory SET quantity=? WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$next,...$p]);
        $this->db->execute('INSERT INTO stock_movements(tenant_id,variant_id,warehouse_id,delta,reason) VALUES(?,?,?,?,?)',[$tenant,$variant,$warehouse,$delta,$reason]);
        if($auditEntity!==null){
            if(!in_array($auditEntity,['stock_adjustment','stock_transfer','damage_sellable','return_restock'],true))throw new \LogicException('Invalid inventory audit entity.');
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,$auditEntity,$variant,['quantity'=>(int)$row['quantity']],['quantity'=>$next],['warehouse_id'=>$warehouse]);
        }
        (new SyncQueue($this->db))->forVariant($tenant,$variant,'sync_stock');
        (new StockThresholds($this->db))->crossing($tenant,$variant,$warehouse,(int)$row['quantity']-(int)$row['reserved'],$next-(int)$row['reserved']);
        (new Events($this->db))->emit($tenant,'stock.changed',['variant_id'=>$variant,'warehouse_id'=>$warehouse,'delta'=>$delta,'quantity'=>$next,'available'=>$next-(int)$row['reserved']]);
    }
}
