<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class SaasCashLedger
{
    public function __construct(private Database $db) {BillingGuard::paidMode();}

    /** A paid, unactivated purchase is cash received, not a tenant or recurring contract.
     * Once activated its linked confirmed payment replaces the intent, with the original paid timestamp.
     */
    private static function source(): string
    {
        return "SELECT 'payment' source,CAST(b.id AS CHAR) record_id,b.tenant_id,t.name company,b.plan_id,
            COALESCE(pt.months,1) months,b.amount,
            CASE WHEN b.status='pending' AND q.expires_at<=NOW() THEN 'expired' ELSE b.status END state,
            CASE WHEN EXISTS(SELECT 1 FROM purchase_intents i WHERE i.payment_id=b.id) THEN 'initial_purchase' ELSE COALESCE(q.kind,h.kind,'renewal') END kind,
            b.reference,COALESCE(b.confirmed_at,b.created_at) event_at,b.confirmed_at received_at
            FROM subscription_payments b JOIN tenants t ON t.id=b.tenant_id
            LEFT JOIN payment_terms pt ON pt.payment_id=b.id LEFT JOIN subscription_payment_quotes q ON q.payment_id=b.id
            LEFT JOIN subscription_change_history h ON h.payment_id=b.id
            UNION ALL
            SELECT 'purchase',i.id,NULL,i.company,i.plan_id,i.months,i.amount,
            CASE WHEN i.state='paid' THEN 'paid_unactivated' WHEN i.state='pending' AND i.expires_at<=NOW() THEN 'expired' ELSE i.state END,
            'initial_purchase',i.reference,COALESCE(i.paid_at,i.created_at),i.paid_at
            FROM purchase_intents i WHERE i.payment_id IS NULL AND i.state<>'activated'";
    }

    private static function where(string $start,string $end,int $plan,int $tenant,bool $cash,string $state='all'): array
    {
        $column=$cash?'received_at':'event_at';
        $sql="$column>=? AND $column<?";$args=[$start,$end];
        if($cash)$sql.=" AND state IN ('confirmed','paid_unactivated') AND amount>0";
        elseif($state!=='all'){$sql.=' AND state=?';$args[]=$state;}
        if($plan){$sql.=' AND plan_id=?';$args[]=$plan;}
        if($tenant){$sql.=' AND tenant_id=?';$args[]=$tenant;}
        return [$sql,$args];
    }

    public function totals(string $start,string $end,int $plan=0,int $tenant=0): array
    {
        [$where,$args]=self::where($start,$end,$plan,$tenant,true);
        return $this->db->one("SELECT COUNT(*) payments,COALESCE(SUM(amount),0.00) amount,
            COALESCE(SUM(CASE WHEN state='paid_unactivated' THEN amount ELSE 0 END),0.00) unactivated_amount,
            COALESCE(SUM(state='paid_unactivated'),0) unactivated_count,
            COALESCE(SUM(CASE WHEN kind='upgrade' THEN amount ELSE 0 END),0.00) upgrade_amount
            FROM (".self::source().") ledger WHERE ".$where,$args);
    }

    public function byPlan(string $start,string $end,int $plan,int $tenant): array
    {
        [$where,$args]=self::where($start,$end,$plan,$tenant,true);
        return $this->db->all('SELECT plan_id,COUNT(*) payments,SUM(amount) amount FROM ('.self::source().') ledger WHERE '.$where.' GROUP BY plan_id ORDER BY plan_id',$args);
    }

    public function history(SaasFinanceRange $range,int $limit=51,int $offset=0): array
    {
        [$where,$args]=self::where($range->start,$range->end,$range->plan,$range->tenant,false,$range->paymentState);
        if($limit<1||$limit>10001||$offset<0||$offset>100000)throw new \InvalidArgumentException('Invalid history page.');
        return $this->db->all('SELECT ledger.*,p.name plan FROM ('.self::source().') ledger JOIN plans p ON p.id=ledger.plan_id WHERE '.str_replace(['plan_id=?','tenant_id=?'],['ledger.plan_id=?','ledger.tenant_id=?'],$where)." ORDER BY event_at DESC,source,record_id DESC LIMIT $limit OFFSET $offset",$args);
    }
}
