<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\Database;
final class Orders {
    private Database $db;public function __construct(Database $db){$this->db=$db;}
    public function record(int $tenant,string $source,string $external,int $variant,int $warehouse,int $qty,string $price): int {
        if($qty<1||$qty>100000||trim($external)==='') throw new \InvalidArgumentException('Geçersiz sipariş.');$price=Catalog::money($price);
        return $this->db->transaction(function()use($tenant,$source,$external,$variant,$warehouse,$qty,$price){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $existing=$this->db->one('SELECT id FROM orders WHERE tenant_id=? AND source=? AND external_id=?',[$tenant,$source,$external]);if($existing) return (int)$existing['id'];
            $this->db->execute('INSERT INTO orders(tenant_id,source,external_id,status,total) VALUES(?,?,?,\'paid\',CAST(? AS DECIMAL(14,2))*?)',[$tenant,$source,$external,$price,$qty]);$id=$this->db->id();
            $this->db->execute('INSERT INTO order_items(tenant_id,order_id,variant_id,quantity,unit_price) VALUES(?,?,?,?,?)',[$tenant,$id,$variant,$qty,$price]);
            (new Inventory($this->db))->change($tenant,$variant,$warehouse,-$qty,'order:'.$id);return $id;
        });
    }
}
