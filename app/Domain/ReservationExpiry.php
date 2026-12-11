<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;
use KodPazar\Core\HttpError;

final class ReservationExpiry
{
    public function __construct(private Database $db) {}

    public static function minutes(array $details,string $source,string $status): ?int
    {
        $raw=$details['reservation_minutes']??'';
        if($raw==='')return null;
        if((!in_array($source,['manual','api'],true)&&!preg_match('/^connection:[1-9][0-9]*$/D',$source))||$status!=='pending')throw new \InvalidArgumentException('Süre yalnız bekleyen siparişler için tanımlanabilir.');
        if(!is_scalar($raw)||!ctype_digit((string)$raw)||(int)$raw<5||(int)$raw>10080)throw new \InvalidArgumentException('Rezervasyon süresi 5–10080 dakika olmalıdır.');
        return (int)$raw;
    }

    public function schedule(int $tenant,int $order,int $minutes): void
    {
        $this->db->execute("INSERT INTO order_reservation_deadlines(tenant_id,order_id,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL ? MINUTE))",[$tenant,$order,$minutes]);
    }

    public function clear(int $tenant,int $order): void
    {
        $this->db->execute('DELETE FROM order_reservation_deadlines WHERE tenant_id=? AND order_id=?',[$tenant,$order]);
    }

    public function due(int $tenant,int $order): bool
    {
        return $this->db->transaction(function()use($tenant,$order){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=$this->db->one("SELECT d.order_id FROM order_reservation_deadlines d JOIN orders o ON o.tenant_id=d.tenant_id AND o.id=d.order_id WHERE d.tenant_id=? AND d.order_id=? AND d.expires_at<=NOW() AND o.status='pending' AND (o.source IN ('manual','api') OR o.source LIKE 'connection:%') FOR UPDATE",[$tenant,$order]);
            if(!$row)return false;
            (new Orders($this->db))->transition($tenant,$order,'cancel',null,'expiry');
            (new OrderOperations($this->db))->history($tenant,$order,null,'reservation.expired','Rezervasyon süresi doldu; bekleyen siparişin yerel rezervasyonu kapatıldı.');
            return true;
        });
    }

    public function tick(): int
    {
        $rows=$this->db->all("SELECT d.tenant_id,d.order_id FROM order_reservation_deadlines d JOIN orders o ON o.tenant_id=d.tenant_id AND o.id=d.order_id WHERE d.expires_at<=NOW() AND o.status='pending' AND (o.source IN ('manual','api') OR o.source LIKE 'connection:%') ORDER BY d.expires_at LIMIT 100");
        $count=0;
        foreach($rows as $row){
            try{if($this->due((int)$row['tenant_id'],(int)$row['order_id']))$count++;}
            catch(HttpError $e){error_log('KodPazar reservation expiry requires review: order '.(int)$row['order_id']);}
        }
        return $count;
    }
}
