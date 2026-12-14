<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;
use KodPazar\Modules\Registry;

final class FinanceBreakdown
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function stores(int $tenant,string $start,string $end): array
    {
        $accounts=$this->registry->connections($tenant,'marketplace');
        $rows=[];
        foreach($accounts as $account){
            $source='connection:'.$account['id'];
            $totals=$this->db->one("SELECT sales.orders,sales.gross,ret_totals.refund,
            (sales.contribution+ret_totals.adjustment) contribution FROM (
            SELECT COUNT(*) orders,COALESCE(SUM(o.total),0) gross,COALESCE(SUM(o.total-l.vat-l.cost-d.commission-d.shipping_cost-d.other_cost),0) contribution FROM orders o JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id
            JOIN (SELECT i.tenant_id,i.order_id,SUM(x.vat_total) vat,SUM(x.unit_cost*i.quantity) cost,COUNT(*) n FROM order_items i JOIN order_line_details x ON x.tenant_id=i.tenant_id AND x.order_id=i.order_id AND x.item_id=i.id WHERE i.tenant_id=? GROUP BY i.tenant_id,i.order_id) l ON l.tenant_id=o.tenant_id AND l.order_id=o.id
            WHERE o.tenant_id=? AND o.source=? AND o.status='paid' AND d.paid_at>=? AND d.paid_at<? AND l.n=(SELECT COUNT(*) FROM order_items z WHERE z.tenant_id=o.tenant_id AND z.order_id=o.id)
            ) sales CROSS JOIN (
            SELECT COALESCE(SUM(r.refund_amount),0) refund,COALESCE(SUM(r.vat_adjustment+r.recovered_cost-r.refund_amount),0) adjustment FROM order_returns r JOIN orders o ON o.tenant_id=r.tenant_id AND o.id=r.order_id WHERE r.tenant_id=? AND o.source=? AND r.created_at>=? AND r.created_at<?
            ) ret_totals",[$tenant,$tenant,$source,$start,$end,$tenant,$source,$start,$end]);
            // One statement gives a consistent snapshot and retains signed DECIMAL cents.
            $rows[]=['name'=>$account['module_name'].' / '.$account['name']]+$totals;
        }
        return $rows;
    }

    public function vat(int $tenant,string $start,string $end): array
    {
        return $this->db->all("SELECT rate,SUM(gross) gross,SUM(vat) vat,SUM(refund) refund,SUM(return_vat) return_vat,SUM(vat-return_vat) net_vat FROM (
            SELECT x.vat_rate rate,SUM(i.quantity*i.unit_price-COALESCE(a.discount,0)) gross,SUM(x.vat_total) vat,0 refund,0 return_vat
            FROM order_line_details x JOIN order_items i ON i.tenant_id=x.tenant_id AND i.order_id=x.order_id AND i.id=x.item_id JOIN orders o ON o.tenant_id=x.tenant_id AND o.id=x.order_id JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id LEFT JOIN order_line_adjustments a ON a.tenant_id=i.tenant_id AND a.order_id=i.order_id AND a.item_id=i.id
            WHERE x.tenant_id=? AND o.status='paid' AND d.paid_at>=? AND d.paid_at<? GROUP BY x.vat_rate
            UNION ALL SELECT x.vat_rate,0,0,SUM(r.refund_amount),SUM(r.vat_adjustment) FROM order_returns r JOIN order_line_details x ON x.tenant_id=r.tenant_id AND x.order_id=r.order_id AND x.item_id=r.item_id WHERE r.tenant_id=? AND r.created_at>=? AND r.created_at<? GROUP BY x.vat_rate
        ) t GROUP BY rate ORDER BY rate",[$tenant,$start,$end,$tenant,$start,$end]);
    }
}
