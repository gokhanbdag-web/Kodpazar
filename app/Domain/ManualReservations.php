<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class ManualReservations
{
    public function __construct(private Database $db) {}

    public function create(int $tenant,int $variant,int $warehouse,int $quantity,int $minutes,?int $actor=null): int
    {
        if($quantity<1||$minutes<5||$minutes>10080)throw new \InvalidArgumentException('Pozitif adet ve 5–10080 dakika gerekli.');
        return $this->db->transaction(function()use($tenant,$variant,$warehouse,$quantity,$minutes,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $this->db->execute('INSERT INTO manual_reservations(tenant_id,variant_id,warehouse_id,quantity,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL ? MINUTE))',[$tenant,$variant,$warehouse,$quantity,$minutes]);
            $id=$this->db->id();
            (new Reservations($this->db))->change($tenant,$variant,$warehouse,$quantity);
            $row=$this->db->one('SELECT expires_at FROM manual_reservations WHERE tenant_id=? AND id=?',[$tenant,$id]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'timed_reservation',$id,[],['quantity'=>$quantity,'active'=>1,'expires_at'=>$row['expires_at']],['variant_id'=>$variant,'warehouse_id'=>$warehouse]);
            return $id;
        });
    }

    public function release(int $tenant,int $id,bool $expiredOnly=false,?int $actor=null): bool
    {
        return $this->db->transaction(function()use($tenant,$id,$expiredOnly,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=$this->db->one('SELECT * FROM manual_reservations WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$row)throw new HttpError(404,'Rezervasyon bulunamadı.');
            if($row['released_at']!==null)return false;
            if($expiredOnly&&!$this->db->one('SELECT id FROM manual_reservations WHERE id=? AND expires_at<=NOW()',[$id]))return false;
            $this->db->execute('UPDATE manual_reservations SET released_at=NOW() WHERE tenant_id=? AND id=?',[$tenant,$id]);
            (new Reservations($this->db))->change($tenant,(int)$row['variant_id'],(int)$row['warehouse_id'],-(int)$row['quantity']);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$expiredOnly?null:$actor,$expiredOnly?'timed_reservation_expiry':'timed_reservation',$id,['active'=>1],['active'=>0],['variant_id'=>(int)$row['variant_id'],'warehouse_id'=>(int)$row['warehouse_id']]);
            return true;
        });
    }

    public function rows(int $tenant,?array $warehouses=null): array
    {
        $sql='SELECT r.*,v.sku,w.name warehouse FROM manual_reservations r JOIN variants v ON v.tenant_id=r.tenant_id AND v.id=r.variant_id JOIN warehouses w ON w.tenant_id=r.tenant_id AND w.id=r.warehouse_id WHERE r.tenant_id=? AND r.released_at IS NULL';
        $params=[$tenant];
        if($warehouses!==null){
            if(!$warehouses)return [];
            $sql.=' AND r.warehouse_id IN ('.implode(',',array_fill(0,count($warehouses),'?')).')';
            $params=array_merge($params,$warehouses);
        }
        return $this->db->all($sql.' ORDER BY r.expires_at,r.id LIMIT 200',$params);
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
