<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError};

final class PlanTerms
{
    public function __construct(private Database $db) {}

    public function save(int $plan,string $annual): void
    {
        if(!$this->db->one('SELECT id FROM plans WHERE id=?',[$plan]))throw new HttpError(404,'Paket bulunamadı.');
        if(trim($annual)===''){$this->db->execute('DELETE FROM plan_yearly_prices WHERE plan_id=?',[$plan]);return;}
        $price=Money::decimal(Money::minor($annual));
        $this->db->execute('INSERT INTO plan_yearly_prices(plan_id,annual_price) VALUES(?,?) ON DUPLICATE KEY UPDATE annual_price=VALUES(annual_price)',[$plan,$price]);
    }

    public function quote(int $plan,int $months): string
    {
        if(!in_array($months,[1,12],true))throw new \InvalidArgumentException('Geçersiz ödeme dönemi.');
        $row=$this->db->one('SELECT p.monthly_price,y.annual_price FROM plans p LEFT JOIN plan_yearly_prices y ON y.plan_id=p.id WHERE p.id=? AND p.active=1',[$plan]);
        if(!$row)throw new HttpError(404,'Paket bulunamadı.');
        $price=$months===12?$row['annual_price']:$row['monthly_price'];
        if($price===null)throw new HttpError(422,'Bu paketin yıllık fiyatı tanımlı değil.');
        return $price;
    }

    public function options(): array
    {
        return $this->db->all("SELECT p.id,CONCAT(p.name,' - Aylık ',p.monthly_price,' TL',IF(y.annual_price IS NULL,'',CONCAT(' / Yıllık ',y.annual_price,' TL'))) name FROM plans p LEFT JOIN plan_yearly_prices y ON y.plan_id=p.id WHERE p.active=1 AND (p.monthly_price>0 OR y.annual_price>0) ORDER BY p.id");
    }
}
