<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class Expenses
{
    public const CATEGORIES=['advertising'=>'Reklam','service'=>'Hizmet','rent'=>'Kira','other'=>'Diğer'];
    public function __construct(private Database $db) {}

    public function add(int $tenant,string $category,string $amount,string $date,string $description): int
    {
        $description=trim($description);
        if(!isset(self::CATEGORIES[$category])||$description===''||strlen($description)>1000||Money::minor($amount)<=0)throw new \InvalidArgumentException('Geçersiz gider.');
        $this->db->execute('INSERT INTO operating_expenses(tenant_id,category,amount,incurred_on,description) VALUES(?,?,?,?,?)',[$tenant,$category,Catalog::money($amount),Settlements::date($date),$description]);
        return $this->db->id();
    }

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT * FROM operating_expenses WHERE tenant_id=? ORDER BY incurred_on DESC,id DESC LIMIT 200',[$tenant]);
    }

    public function totals(int $tenant,string $since,string $until='9999-12-31 23:59:59'): array
    {
        return $this->db->all('SELECT category,SUM(amount) total FROM operating_expenses WHERE tenant_id=? AND incurred_on>=DATE(?) AND incurred_on<=DATE(DATE_SUB(?,INTERVAL 1 SECOND)) GROUP BY category ORDER BY category',[$tenant,$since,$until]);
    }
}
