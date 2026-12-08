<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class DamagedInventory
{
    public function __construct(private Database $db) {}

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT d.*,v.sku,w.name warehouse FROM damaged_inventory d JOIN variants v ON v.tenant_id=d.tenant_id AND v.id=d.variant_id JOIN warehouses w ON w.tenant_id=d.tenant_id AND w.id=d.warehouse_id WHERE d.tenant_id=? AND d.quantity>0 ORDER BY v.sku,w.name',[$tenant]);
    }

    public function movements(int $tenant): array
    {
        return $this->db->all('SELECT d.*,v.sku,w.name warehouse FROM damaged_movements d JOIN variants v ON v.tenant_id=d.tenant_id AND v.id=d.variant_id JOIN warehouses w ON w.tenant_id=d.tenant_id AND w.id=d.warehouse_id WHERE d.tenant_id=? ORDER BY d.id DESC LIMIT 100',[$tenant]);
    }

    private function change(int $tenant,int $variant,int $warehouse,int $delta,string $reason,?string $auditEntity=null,?int $actor=null): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Damage ledger requires transaction.');
        $keys=[$tenant,$variant,$warehouse];
        $this->db->execute('INSERT INTO damaged_inventory(tenant_id,variant_id,warehouse_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity',$keys);
        $current=(int)$this->db->one('SELECT quantity FROM damaged_inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',$keys)['quantity'];
        $next=$current+$delta;
        if($next<0||$next>2147483647)throw new HttpError(409,'Hasarlı stok miktarı yetersiz veya sınır aşıldı.');
        $this->db->execute('UPDATE damaged_inventory SET quantity=? WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$next,...$keys]);
        $this->db->execute('INSERT INTO damaged_movements(tenant_id,variant_id,warehouse_id,delta,reason) VALUES(?,?,?,?,?)',[$tenant,$variant,$warehouse,$delta,$reason]);
        if($auditEntity!==null)\KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,$auditEntity,$variant,['damaged_quantity'=>$current],['damaged_quantity'=>$next],['warehouse_id'=>$warehouse]);
    }

    public function move(int $tenant,int $variant,int $warehouse,int $qty,string $action,?int $actor=null): void
    {
        if($qty<1||!in_array($action,['quarantine','recover','writeoff'],true))throw new \InvalidArgumentException('Geçersiz hasarlı stok işlemi.');
        $this->db->transaction(function()use($tenant,$variant,$warehouse,$qty,$action,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $inventory=new Inventory($this->db);
            if($action==='quarantine'){
                $inventory->change($tenant,$variant,$warehouse,-$qty,'damage:quarantine','damage_sellable',$actor);
                $this->change($tenant,$variant,$warehouse,$qty,'quarantine','damage_quarantine',$actor);
            }else{
                // Lock sellable row before damaged row, consistent with quarantine.
                if($action==='recover')$inventory->change($tenant,$variant,$warehouse,$qty,'damage:recover','damage_sellable',$actor);
                $this->change($tenant,$variant,$warehouse,-$qty,$action,'damage_'.$action,$actor);
            }
        });
    }

    public function receiveReturn(int $tenant,int $request,int $variant,int $warehouse,int $qty,?int $actor=null): void
    {
        if($qty<1)throw new \InvalidArgumentException('Geçersiz iade adedi.');
        $this->change($tenant,$variant,$warehouse,$qty,'return-request:'.$request,'damage_return',$actor);
    }
}
