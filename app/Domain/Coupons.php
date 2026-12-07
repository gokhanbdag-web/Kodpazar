<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class Coupons
{
    public function __construct(private Database $db) {}

    public function create(string $code,int $percent,?int $maxUses,?string $expiry): void
    {
        $code=strtoupper(trim($code));
        if(!preg_match('/^[A-Z0-9_-]{3,40}$/D',$code)||$percent<1||$percent>100||($maxUses!==null&&$maxUses<1))throw new \InvalidArgumentException('Geçersiz kupon.');
        if($expiry!==null){
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$expiry);
            if(!$date||$date->format('Y-m-d')!==$expiry)throw new \InvalidArgumentException('Geçersiz tarih.');
        }
        $this->db->execute('INSERT INTO subscription_coupons(code,percent,max_uses,expires_at) VALUES(?,?,?,?)',[$code,$percent,$maxUses,$expiry===null?null:$expiry.' 23:59:59']);
    }

    public function toggle(int $id): void
    {
        $this->db->execute('UPDATE subscription_coupons SET active=1-active WHERE id=?',[$id]);
    }

    public function reserve(string $code,int $tenant,string $price): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Coupon must be reserved with payment.');
        $coupon=$this->db->one('SELECT * FROM subscription_coupons WHERE code=? AND active=1 AND (expires_at IS NULL OR expires_at>=NOW()) FOR UPDATE',[strtoupper(trim($code))]);
        if(!$coupon)throw new HttpError(422,'Kupon geçersiz veya süresi dolmuş.');
        $used=$this->db->one("SELECT COUNT(*) n,COALESCE(SUM(r.tenant_id=?),0) tenant_uses FROM coupon_redemptions r JOIN subscription_payments p ON p.id=r.payment_id WHERE r.coupon_id=? AND p.status IN ('pending','confirmed')",[$tenant,$coupon['id']]);
        if((int)$used['tenant_uses']>0||($coupon['max_uses']!==null&&(int)$used['n']>=(int)$coupon['max_uses']))throw new HttpError(409,'Kupon kullanım sınırı doldu.');
        $gross=Money::minor($price);
        $discount=intdiv($gross*(int)$coupon['percent']+50,100);
        return ['id'=>$coupon['id'],'original'=>Money::decimal($gross),'discount'=>Money::decimal($discount),'amount'=>Money::decimal($gross-$discount)];
    }

    public function rows(): array
    {
        return $this->db->all('SELECT * FROM subscription_coupons ORDER BY id DESC LIMIT 200');
    }
}
