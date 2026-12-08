<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class SaasContractMetrics
{
    public function __construct(private Database $db) {BillingGuard::paidMode();}

    // Historical base rate comes from the original payment, not the mutable period or present-day catalog.
    // Upgrade history replaces the full recurring quote at its effective time; the one-off prorated payment is cash only.
    // The original term's discount remains attributed to that term. Annual equivalent is summed before rounding.
    private static function upgrades(): string
    {
        return "SELECT q.period_id,h.id,h.effective_at,h.created_at,h.to_plan_id,pt.quoted_price
            FROM subscription_change_history h JOIN subscription_payment_quotes q ON q.payment_id=h.payment_id
            JOIN payment_terms pt ON pt.payment_id=h.payment_id
            JOIN subscription_payments b ON b.id=h.payment_id AND b.status='confirmed'
            WHERE h.kind='upgrade' AND q.kind='upgrade' AND b.confirmed_at IS NOT NULL";
    }

    private static function snapshots(): string
    {
        return "WITH boundaries AS (SELECT 'opening' point,CAST(? AS DATETIME) boundary UNION ALL SELECT 'closing',CAST(? AS DATETIME)),
            ranked AS (
            SELECT d.point,s.tenant_id,COALESCE(u.to_plan_id,b.plan_id) plan_id,
            GREATEST(0,COALESCE(u.quoted_price,pt.quoted_price)-GREATEST(pt.quoted_price-b.amount,0))*IF(s.months=1,12,1) annual_rate,
            ROW_NUMBER() OVER(PARTITION BY d.point,s.tenant_id ORDER BY s.starts_at DESC,s.id DESC,u.effective_at DESC,u.id DESC) rn
            FROM boundaries d JOIN subscription_periods s ON s.starts_at<d.boundary AND s.ends_at>=d.boundary
            JOIN subscription_payments b ON b.id=s.payment_id AND b.status='confirmed' AND b.confirmed_at<d.boundary
            JOIN payment_terms pt ON pt.payment_id=b.id AND pt.months=s.months
            LEFT JOIN (".self::upgrades().") u ON u.period_id=s.id AND u.effective_at<d.boundary AND u.created_at<d.boundary
            WHERE s.months IN (1,12) AND b.amount>0 AND pt.quoted_price>0 AND (?=0 OR s.tenant_id=?)),
            opening AS (SELECT tenant_id,plan_id,annual_rate FROM ranked WHERE rn=1 AND point='opening'),
            closing AS (SELECT tenant_id,plan_id,annual_rate FROM ranked WHERE rn=1 AND point='closing') ";
    }

    public function movement(string $start,string $end,int $plan,int $tenant): array
    {
        $sql=self::snapshots()."
            SELECT
            (SELECT COUNT(*) FROM opening WHERE (?=0 OR plan_id=?)) opening_customers,
            (SELECT COUNT(*) FROM closing WHERE (?=0 OR plan_id=?)) closing_customers,
            (SELECT COALESCE(ROUND(SUM(annual_rate)/12,2),0.00) FROM opening WHERE (?=0 OR plan_id=?)) opening_mrr,
            (SELECT COALESCE(ROUND(SUM(annual_rate)/12,2),0.00) FROM closing WHERE (?=0 OR plan_id=?)) mrr,
            (SELECT COALESCE(ROUND(SUM(annual_rate),2),0.00) FROM closing WHERE (?=0 OR plan_id=?)) arr,
            (SELECT COUNT(*) FROM opening o LEFT JOIN closing c ON c.tenant_id=o.tenant_id WHERE c.tenant_id IS NULL AND (?=0 OR o.plan_id=?)) churned,
            (SELECT COUNT(*) FROM closing c LEFT JOIN opening o ON o.tenant_id=c.tenant_id WHERE o.tenant_id IS NULL AND (?=0 OR c.plan_id=?)) added,
            (SELECT COUNT(*) FROM opening o JOIN closing c ON c.tenant_id=o.tenant_id WHERE o.plan_id<>c.plan_id AND (?=0 OR o.plan_id=?)) migrated_out";
        $args=[$start,$end,$tenant,$tenant];
        for($i=0;$i<8;$i++){$args[]=$plan;$args[]=$plan;}
        $row=$this->db->one($sql,$args);
        $row['churn_rate']=self::rate((int)$row['churned'],(int)$row['opening_customers']);
        return $row;
    }

    public static function rate(int $numerator,int $denominator): ?string
    {
        if(!$denominator)return null;
        $bp=intdiv($numerator*10000+intdiv($denominator,2),$denominator);
        return intdiv($bp,100).'.'.str_pad((string)($bp%100),2,'0',STR_PAD_LEFT);
    }

    public function byPlan(string $start,string $end,int $plan,int $tenant): array
    {
        return $this->db->all(self::snapshots()."SELECT plan_id,COUNT(*) customers,ROUND(SUM(annual_rate)/12,2) mrr,ROUND(SUM(annual_rate),2) arr
            FROM closing WHERE (?=0 OR plan_id=?) GROUP BY plan_id ORDER BY plan_id",[$start,$end,$tenant,$tenant,$plan,$plan]);
    }

    /** Count due contract periods, not unique customers. On-time renewal requires a paid contiguous successor. */
    public function renewals(string $start,string $end,int $plan,int $tenant): array
    {
        $sql="WITH ranked AS (
            SELECT s.id,s.tenant_id,s.ends_at,COALESCE(u.to_plan_id,b.plan_id) plan_id,
            ROW_NUMBER() OVER(PARTITION BY s.id ORDER BY u.effective_at DESC,u.id DESC) rn
            FROM subscription_periods s JOIN subscription_payments b ON b.id=s.payment_id AND b.status='confirmed'
            JOIN payment_terms pt ON pt.payment_id=b.id AND pt.months=s.months
            LEFT JOIN (".self::upgrades().") u ON u.period_id=s.id AND u.effective_at<s.ends_at AND u.created_at<s.ends_at
            WHERE s.ends_at>=? AND s.ends_at<? AND s.starts_at<s.ends_at AND b.confirmed_at<s.ends_at
            AND b.amount>0 AND pt.quoted_price>0 AND s.months IN (1,12) AND (?=0 OR s.tenant_id=?)),
            due AS (SELECT * FROM ranked WHERE rn=1 AND (?=0 OR plan_id=?))
            SELECT COUNT(*) due,COALESCE(SUM(EXISTS(SELECT 1 FROM subscription_periods n
            JOIN subscription_payments p ON p.id=n.payment_id AND p.status='confirmed'
            JOIN payment_terms t ON t.payment_id=p.id AND t.months=n.months
            WHERE n.tenant_id=due.tenant_id AND n.starts_at=due.ends_at AND n.ends_at>n.starts_at
            AND p.confirmed_at<=due.ends_at AND p.amount>0 AND t.quoted_price>0 AND n.months IN (1,12))),0) renewed,
            COALESCE(SUM(EXISTS(SELECT 1 FROM subscription_periods n
            JOIN subscription_payments p ON p.id=n.payment_id AND p.status='confirmed'
            JOIN payment_terms t ON t.payment_id=p.id AND t.months=n.months
            WHERE n.tenant_id=due.tenant_id AND n.starts_at>=due.ends_at AND n.starts_at<? AND n.ends_at>n.starts_at
            AND p.confirmed_at<? AND p.amount>0 AND t.quoted_price>0 AND n.months IN (1,12))),0) renewed_by_close FROM due";
        $row=$this->db->one($sql,[$start,$end,$tenant,$tenant,$plan,$plan,$end,$end]);
        $row['renewal_rate']=self::rate((int)$row['renewed'],(int)$row['due']);
        $row['renewal_by_close_rate']=self::rate((int)$row['renewed_by_close'],(int)$row['due']);
        return $row;
    }

    public function legacyCount(int $plan=0,int $tenant=0): int
    {
        return (int)$this->db->one("SELECT COUNT(*) n FROM subscriptions s JOIN tenants t ON t.id=s.tenant_id
            WHERE s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW()) AND t.active=1
            AND (?=0 OR s.plan_id=?) AND (?=0 OR s.tenant_id=?)
            AND NOT EXISTS(SELECT 1 FROM subscription_periods p JOIN subscription_payments b ON b.id=p.payment_id AND b.status='confirmed'
            JOIN payment_terms pt ON pt.payment_id=b.id AND pt.months=p.months WHERE p.tenant_id=s.tenant_id
            AND p.starts_at<=NOW() AND p.ends_at>NOW() AND b.amount>0 AND pt.quoted_price>0 AND b.confirmed_at<=NOW())",[$plan,$plan,$tenant,$tenant])['n'];
    }

    public function history(SaasFinanceRange $range,int $limit=51,int $offset=0): array
    {
        if($limit<1||$limit>10001||$offset<0||$offset>100000)throw new \InvalidArgumentException('Invalid history page.');
        return $this->db->all("SELECT h.id,h.tenant_id,t.name company,h.kind,h.amount,h.created_at,h.effective_at,h.payment_id,
            h.from_plan_id,h.to_plan_id,f.name from_plan,p.name to_plan FROM subscription_change_history h
            JOIN tenants t ON t.id=h.tenant_id LEFT JOIN plans f ON f.id=h.from_plan_id LEFT JOIN plans p ON p.id=h.to_plan_id
            WHERE h.created_at>=? AND h.created_at<? AND (?=0 OR h.tenant_id=?) AND (?=0 OR h.from_plan_id=? OR h.to_plan_id=?)
            ORDER BY h.created_at DESC,h.id DESC LIMIT $limit OFFSET $offset",
            [$range->start,$range->end,$range->tenant,$range->tenant,$range->plan,$range->plan,$range->plan]);
    }
}
