<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class PeriodComparison
{
    public function __construct(private Database $db) {}

    public function totals(int $tenant,string $start,string $end): array
    {
        return $this->db->one("SELECT COUNT(*) orders,COALESCE(SUM(o.total),0) gross FROM orders o LEFT JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE o.tenant_id=? AND o.status='paid' AND COALESCE(d.paid_at,o.created_at)>=? AND COALESCE(d.paid_at,o.created_at)<?",[$tenant,$start,$end]);
    }

    public function compare(int $tenant,int $days): array
    {
        // Stored timestamps have second precision; include the entire current second.
        $end=(new \DateTimeImmutable('now'))->modify('+1 second');
        $start=$end->modify('-'.$days.' days');
        $previous=$start->modify('-'.$days.' days');
        $format=static fn($d)=>$d->format('Y-m-d H:i:s');
        return ['current'=>$this->totals($tenant,$format($start),$format($end)),'previous'=>$this->totals($tenant,$format($previous),$format($start)),'start'=>$format($start),'end'=>$format($end),'previous_start'=>$format($previous)];
    }

    public function comparePeriod(int $tenant,ReportPeriod $period): array
    {
        return ['current'=>$this->totals($tenant,$period->start,$period->end),'previous'=>$this->totals($tenant,$period->previousStart(),$period->start),'start'=>$period->start,'end'=>$period->end,'previous_start'=>$period->previousStart()];
    }

    public function unsold(int $tenant,string $since,string $until='9999-12-31 23:59:59'): array
    {
        return $this->db->all("SELECT p.sku,p.name FROM products p WHERE p.tenant_id=? AND p.active=1 AND NOT EXISTS(SELECT 1 FROM variants v JOIN order_items i ON i.tenant_id=v.tenant_id AND i.variant_id=v.id JOIN orders o ON o.tenant_id=i.tenant_id AND o.id=i.order_id LEFT JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE v.tenant_id=p.tenant_id AND v.product_id=p.id AND o.status='paid' AND COALESCE(d.paid_at,o.created_at)>=? AND COALESCE(d.paid_at,o.created_at)<?) ORDER BY p.id DESC LIMIT 100",[$tenant,$since,$until]);
    }
}
