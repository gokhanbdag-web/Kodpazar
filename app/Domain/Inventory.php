<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\Database;
final class Inventory {
    private Database $db;public function __construct(Database $db){$this->db=$db;}
    public function adjust(int $tenant,int $variant,int $warehouse,int $delta,string $reason): void {$this->db->transaction(function()use($tenant,$variant,$warehouse,$delta,$reason){$this->change($tenant,$variant,$warehouse,$delta,$reason);});}
    public function transfer(int $tenant,int $variant,int $from,int $to,int $quantity): void {
        if($from===$to||$quantity<1) throw new \InvalidArgumentException('Geçersiz transfer.');
        $this->db->transaction(function()use($tenant,$variant,$from,$to,$quantity){$changes=[$from=>-$quantity,$to=>$quantity];ksort($changes);foreach($changes as $warehouse=>$delta)$this->change($tenant,$variant,(int)$warehouse,$delta,'transfer');});
    }
    public function change(int $tenant,int $variant,int $warehouse,int $delta,string $reason): void {
        if(!$this->db->pdo->inTransaction()) throw new \LogicException('Transaction required.');
        if(!$delta) throw new \InvalidArgumentException('Stok değişimi sıfır olamaz.');
        $p=[$tenant,$variant,$warehouse];$this->db->execute('INSERT INTO inventory(tenant_id,variant_id,warehouse_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity',$p);
        $row=$this->db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',$p);$next=(int)$row['quantity']+$delta;
        if($next<(int)$row['reserved']||$next>2147483647) throw new \RuntimeException('Yetersiz stok veya stok sınırı.');
        $this->db->execute('UPDATE inventory SET quantity=? WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$next,...$p]);
        $this->db->execute('INSERT INTO stock_movements(tenant_id,variant_id,warehouse_id,delta,reason) VALUES(?,?,?,?,?)',[$tenant,$variant,$warehouse,$delta,$reason]);
        (new SyncQueue($this->db))->forVariant($tenant,$variant,'sync_stock');
        $minimum=(int)($this->db->one('SELECT minimum_stock FROM inventory_policies WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',$p)['minimum_stock']??0);
        $available=$next-(int)$row['reserved'];
        if($minimum>0&&(int)$row['quantity']-(int)$row['reserved']>$minimum&&$available<=$minimum)(new Events($this->db))->emit($tenant,'stock.low',['variant_id'=>$variant,'warehouse_id'=>$warehouse,'available'=>$available,'minimum'=>$minimum]);
        (new Events($this->db))->emit($tenant,'stock.changed',['variant_id'=>$variant,'warehouse_id'=>$warehouse,'delta'=>$delta,'quantity'=>$next,'available'=>$next-(int)$row['reserved']]);
    }
}
