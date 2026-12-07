<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class ManualReservations
{
    public function __construct(private Database $db) {}

    public function create(int $tenant,int $variant,int $warehouse,int $quantity,int $minutes): int
    {
        if($quantity<1||$minutes<5||$minutes>10080)throw new \InvalidArgumentException('Pozitif adet ve 5–10080 dakika gerekli.');
        return $this->db->transaction(function()use($tenant,$variant,$warehouse,$quantity,$minutes){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->db->execute('INSERT INTO manual_reservations(tenant_id,variant_id,warehouse_id,quantity,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL ? MINUTE))',[$tenant,$variant,$warehouse,$quantity,$minutes]);
            $id=$this->db->id();
            (new Reservations($this->db))->change($tenant,$variant,$warehouse,$quantity);
            return $id;
        });
    }

    public function release(int $tenant,int $id,bool $expiredOnly=false): bool
    {
        return $this->db->transaction(function()use($tenant,$id,$expiredOnly){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=$this->db->one('SELECT * FROM manual_reservations WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$row)throw new HttpError(404,'Rezervasyon bulunamadı.');
            if($row['released_at']!==null)return false;
            if($expiredOnly&&!$this->db->one('SELECT id FROM manual_reservations WHERE id=? AND expires_at<=NOW()',[$id]))return false;
            $this->db->execute('UPDATE manual_reservations SET released_at=NOW() WHERE tenant_id=? AND id=?',[$tenant,$id]);
            (new Reservations($this->db))->change($tenant,(int)$row['variant_id'],(int)$row['warehouse_id'],-(int)$row['quantity']);
            return true;
        });
    }

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT r.*,v.sku,w.name warehouse FROM manual_reservations r JOIN variants v ON v.tenant_id=r.tenant_id AND v.id=r.variant_id JOIN warehouses w ON w.tenant_id=r.tenant_id AND w.id=r.warehouse_id WHERE r.tenant_id=? AND r.released_at IS NULL ORDER BY r.expires_at LIMIT 200',[$tenant]);
    }

    public function tick(): int
    {
        $count=0;
        foreach($this->db->all('SELECT tenant_id,id FROM manual_reservations WHERE released_at IS NULL AND expires_at<=NOW() ORDER BY expires_at LIMIT 100') as $row){
            if($this->release((int)$row['tenant_id'],(int)$row['id'],true))$count++;
        }
        return $count;
    }
}
