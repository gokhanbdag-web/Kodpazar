<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class SubscriptionPeriods
{
    public function __construct(private Database $db) {}

    public static function end(string $start,int $months): string
    {
        if(!in_array($months,[1,12],true))throw new \InvalidArgumentException('Invalid period.');
        $date=new \DateTimeImmutable($start);
        $target=$date->modify('first day of this month')->modify('+'.$months.' months');
        return $target->setDate((int)$target->format('Y'),(int)$target->format('m'),min((int)$date->format('d'),(int)$target->format('t')))->format('Y-m-d H:i:s');
    }

    public function record(int $tenant,int $plan,int $payment,int $months,string $start,string $end,string $price,string $paid): void
    {
        $this->db->execute('INSERT INTO subscription_periods(tenant_id,plan_id,payment_id,months,starts_at,ends_at,list_price,paid_price) VALUES(?,?,?,?,?,?,?,?)',[$tenant,$plan,$payment,$months,$start,$end,$price,$paid]);
    }
}
