<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AuditChanges,Database,HttpError};
use KodPazar\Modules\Registry;

/** Quantity includes its reserved units. Inventory reserved includes all store reservations. */
final class StockAllocations
{
    public function __construct(private Database $db) {}

    public function lock(int $tenant): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Stock transaction required.');
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]))throw new HttpError(404,'Firma bulunamadı.');
    }

    public function exclusive(int $tenant,int $variant): bool
    {
        // Retain zero rows: releasing the last allocation must not silently publish shared stock.
        return $this->db->one('SELECT connection_id FROM channel_stock_allocations WHERE tenant_id=? AND variant_id=? LIMIT 1'.($this->db->pdo->inTransaction()?' FOR UPDATE':''),[$tenant,$variant])!==null;
    }

    public function totals(int $tenant,int $variant,int $warehouse): array
    {
        $rows=$this->db->all('SELECT quantity,reserved FROM channel_stock_allocations WHERE tenant_id=? AND variant_id=? AND warehouse_id=?'.($this->db->pdo->inTransaction()?' FOR UPDATE':''),[$tenant,$variant,$warehouse]);
        return [array_sum(array_map('intval',array_column($rows,'quantity'))),array_sum(array_map('intval',array_column($rows,'reserved')))];
    }

    public function protect(int $tenant,int $variant,int $warehouse,int $physical,int $reserved): void
    {
        [$allocated,$held]=$this->totals($tenant,$variant,$warehouse);
        if($reserved<$held||$physical<$allocated+$reserved-$held)throw new HttpError(409,'Tahsisli veya rezerve stok başka işlemde kullanılamaz.');
    }

    public function connection(int $tenant,string $source): ?int
    {
        if(!str_starts_with($source,'connection:'))return null;
        $raw=substr($source,11);
        if(!preg_match('/^[1-9][0-9]{0,18}$/D',$raw)||(string)(int)$raw!==$raw)throw new HttpError(422,'Geçersiz mağaza kaynağı.');
        if(!$this->db->one("SELECT c.id FROM connections c JOIN modules m ON m.id=c.module_id AND m.type='marketplace' WHERE c.tenant_id=? AND c.id=?",[$tenant,(int)$raw]))throw new HttpError(404,'Mağaza bulunamadı.');
        return (int)$raw;
    }

    public function available(int $tenant,int $variant,int $warehouse,?int $connection): int
    {
        $stock=$this->db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?'.($this->db->pdo->inTransaction()?' FOR UPDATE':''),[$tenant,$variant,$warehouse]);
        if(!$stock)return 0;
        if($connection!==null&&$this->exclusive($tenant,$variant)){
            $row=$this->db->one('SELECT quantity,reserved FROM channel_stock_allocations WHERE tenant_id=? AND variant_id=? AND warehouse_id=? AND connection_id=?'.($this->db->pdo->inTransaction()?' FOR UPDATE':''),[$tenant,$variant,$warehouse,$connection]);
            return $row?(int)$row['quantity']-(int)$row['reserved']:0;
        }
        [$allocated,$held]=$this->totals($tenant,$variant,$warehouse);
        return max(0,(int)$stock['quantity']-(int)$stock['reserved']-$allocated+$held);
    }

    public function published(int $tenant,int $variant,int $connection,int $shared): int
    {
        if(!$this->exclusive($tenant,$variant))return $shared;
        return (int)$this->db->one('SELECT COALESCE(SUM(GREATEST(0,CAST(a.quantity AS SIGNED)-CAST(a.reserved AS SIGNED)-CAST(COALESCE(p.safety_stock,0) AS SIGNED))),0) n FROM channel_stock_allocations a LEFT JOIN inventory_policies p ON p.tenant_id=a.tenant_id AND p.variant_id=a.variant_id AND p.warehouse_id=a.warehouse_id WHERE a.tenant_id=? AND a.variant_id=? AND a.connection_id=?',[$tenant,$variant,$connection])['n'];
    }

    public function save(int $tenant,int $variant,int $warehouse,int $connection,int $quantity,array $actor,Registry $registry): void
    {
        if($quantity<0||$quantity>2147483647)throw new \InvalidArgumentException('Geçersiz tahsis adedi.');
        $this->db->transaction(function()use($tenant,$variant,$warehouse,$connection,$quantity,$actor,$registry){
            $this->lock($tenant);
            if(($actor['role']??null)!=='owner'||(int)($actor['tenant_id']??0)!==$tenant||!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='owner' AND active=1 FOR UPDATE",[$tenant,$actor['id']]))throw new HttpError(403,'Tahsis için firma yöneticisi gerekli.');
            $active=in_array($connection,array_map('intval',array_column($registry->connections($tenant,'marketplace'),'id')),true);
            $stock=$this->db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=? FOR UPDATE',[$tenant,$variant,$warehouse]);
            if(!$stock)throw new HttpError(404,'Stok kaydı bulunamadı.');
            $key=[$tenant,$variant,$warehouse,$connection];
            $old=$this->db->one('SELECT quantity,reserved FROM channel_stock_allocations WHERE tenant_id=? AND variant_id=? AND warehouse_id=? AND connection_id=? FOR UPDATE',$key);
            $before=(int)($old['quantity']??0);$reserved=(int)($old['reserved']??0);
            if(!$active&&(!$old||$quantity>$before))throw new HttpError(404,'Etkin mağaza bulunamadı.');
            if($quantity<$reserved)throw new HttpError(409,'Tahsis bekleyen mağaza siparişlerinin altına düşemez.');
            [$allocated,$held]=$this->totals($tenant,$variant,$warehouse);
            if($allocated-$before+$quantity+(int)$stock['reserved']-$held>(int)$stock['quantity'])throw new HttpError(409,'Tahsis edilebilir fiziksel stok yetersiz.');
            $this->db->execute('INSERT INTO channel_stock_allocations(tenant_id,variant_id,warehouse_id,connection_id,quantity) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)',[...$key,$quantity]);
            AuditChanges::record($this->db,$tenant,(int)$actor['id'],'channel_stock_allocation',$variant,$old?['quantity'=>$before]:[],['quantity'=>$quantity],['warehouse_id'=>$warehouse,'connection_id'=>$connection]);
            (new SyncQueue($this->db))->forVariant($tenant,$variant,'sync_stock');
        });
    }

    /** Called within the order transaction before changing the physical/reserved ledger. */
    public function change(int $tenant,int $variant,int $warehouse,int $connection,int $quantityDelta,int $reservedDelta): void
    {
        $this->lock($tenant);
        $key=[$tenant,$variant,$warehouse,$connection];
        $row=$this->db->one('SELECT quantity,reserved FROM channel_stock_allocations WHERE tenant_id=? AND variant_id=? AND warehouse_id=? AND connection_id=? FOR UPDATE',$key);
        if(!$row)throw new HttpError(409,'Mağaza stok tahsisi bulunamadı.');
        $next=(int)$row['quantity']+$quantityDelta;$held=(int)$row['reserved']+$reservedDelta;
        if($next<0||$next>2147483647||$held<0||$held>$next)throw new HttpError(409,'Mağaza tahsisi veya rezervasyonu yetersiz.');
        $this->db->execute('UPDATE channel_stock_allocations SET quantity=?,reserved=? WHERE tenant_id=? AND variant_id=? AND warehouse_id=? AND connection_id=?',[$next,$held,...$key]);
    }

    public function recordItem(int $tenant,int $item,int $connection): void
    {
        $this->db->execute('INSERT INTO order_stock_allocations(item_id,tenant_id,connection_id) VALUES(?,?,?)',[$item,$tenant,$connection]);
    }

    public function itemConnection(int $tenant,int $item): ?int
    {
        $row=$this->db->one('SELECT connection_id FROM order_stock_allocations WHERE tenant_id=? AND item_id=?',[$tenant,$item]);
        return $row?(int)$row['connection_id']:null;
    }

    public function restore(int $tenant,int $item,int $variant,int $warehouse,int $quantity): void
    {
        $connection=$this->itemConnection($tenant,$item);
        if($connection===null)return;
        $this->change($tenant,$variant,$warehouse,$connection,$quantity,0);
        $stock=$this->db->one('SELECT quantity,reserved FROM inventory WHERE tenant_id=? AND variant_id=? AND warehouse_id=?'.($this->db->pdo->inTransaction()?' FOR UPDATE':''),[$tenant,$variant,$warehouse]);
        $this->protect($tenant,$variant,$warehouse,(int)$stock['quantity'],(int)$stock['reserved']);
    }

    /** Move only unreserved units of the same store, atomically with the physical transfer. */
    public function transfer(int $tenant,int $variant,int $from,int $to,int $connection,int $quantity,array $actor,Registry $registry): void
    {
        if($from===$to||$quantity<1)throw new \InvalidArgumentException('Geçersiz tahsisli transfer.');
        $this->db->transaction(function()use($tenant,$variant,$from,$to,$connection,$quantity,$actor,$registry){
            $this->lock($tenant);
            $old=$this->db->one('SELECT quantity,reserved FROM channel_stock_allocations WHERE tenant_id=? AND variant_id=? AND warehouse_id=? AND connection_id=? FOR UPDATE',[$tenant,$variant,$from,$connection]);
            if(!$old||(int)$old['quantity']-(int)$old['reserved']<$quantity)throw new HttpError(409,'Transfer için serbest tahsis yetersiz.');
            $target=$this->db->one('SELECT quantity FROM channel_stock_allocations WHERE tenant_id=? AND variant_id=? AND warehouse_id=? AND connection_id=? FOR UPDATE',[$tenant,$variant,$to,$connection]);
            $this->save($tenant,$variant,$from,$connection,(int)$old['quantity']-$quantity,$actor,$registry);
            (new Inventory($this->db))->transfer($tenant,$variant,$from,$to,$quantity,(int)$actor['id']);
            $this->save($tenant,$variant,$to,$connection,(int)($target['quantity']??0)+$quantity,$actor,$registry);
        });
    }

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT a.*,v.sku,w.name warehouse,c.name store FROM channel_stock_allocations a JOIN variants v ON v.tenant_id=a.tenant_id AND v.id=a.variant_id JOIN warehouses w ON w.tenant_id=a.tenant_id AND w.id=a.warehouse_id JOIN connections c ON c.tenant_id=a.tenant_id AND c.id=a.connection_id WHERE a.tenant_id=? ORDER BY v.sku,w.name,c.name',[$tenant]);
    }
}
