<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class FinancialReports
{
    public function __construct(private Database $db) {}

    public function totals(int $tenant,string $since,string $until='9999-12-31 23:59:59'): array
    {
        $rows=$this->db->one(
            "SELECT sales.*,ret_totals.refund,ret_totals.return_vat,ret_totals.recovered_cost,
             (sales.contribution-ret_totals.refund+ret_totals.return_vat+ret_totals.recovered_cost) net_contribution
             FROM (
             SELECT COUNT(*) orders,COALESCE(SUM(o.total),0) gross,COALESCE(SUM(l.vat),0) vat,
             COALESCE(SUM(l.cost),0) cost,COALESCE(SUM(d.commission),0) commission,
             COALESCE(SUM(d.shipping_cost),0) shipping,COALESCE(SUM(d.other_cost),0) other,
             COALESCE(SUM(o.total-l.vat-l.cost-d.commission-d.shipping_cost-d.other_cost),0) contribution
             FROM orders o JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id
             JOIN (
                SELECT i.tenant_id,i.order_id,SUM(i.quantity*x.unit_cost) cost,SUM(x.vat_total) vat,
                COUNT(*) details_count
                FROM order_items i JOIN order_line_details x ON x.tenant_id=i.tenant_id AND x.order_id=i.order_id AND x.item_id=i.id
                JOIN order_details pd ON pd.tenant_id=i.tenant_id AND pd.order_id=i.order_id
                WHERE i.tenant_id=? AND pd.paid_at>=? AND pd.paid_at<? GROUP BY i.tenant_id,i.order_id
             ) l ON l.tenant_id=o.tenant_id AND l.order_id=o.id
             WHERE o.tenant_id=? AND o.status='paid' AND d.paid_at>=? AND d.paid_at<?
             AND l.details_count=(SELECT COUNT(*) FROM order_items oi WHERE oi.tenant_id=o.tenant_id AND oi.order_id=o.id)
             ) sales CROSS JOIN (
                SELECT COALESCE(SUM(refund_amount),0) refund,COALESCE(SUM(vat_adjustment),0) return_vat,COALESCE(SUM(recovered_cost),0) recovered_cost
                FROM order_returns WHERE tenant_id=? AND created_at>=? AND created_at<?
             ) ret_totals",
            [$tenant,$since,$until,$tenant,$since,$until,$tenant,$since,$until]
        );
        $all=$this->db->one("SELECT COUNT(*) n FROM orders o LEFT JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE o.tenant_id=? AND o.status='paid' AND COALESCE(d.paid_at,o.created_at)>=? AND COALESCE(d.paid_at,o.created_at)<?",[$tenant,$since,$until]);
        // Both aggregates are from one SQL statement; preserve DECIMAL rather than binary float.
        $rows['contribution']=$rows['net_contribution'];
        unset($rows['net_contribution']);
        $rows['excluded']=max(0,(int)$all['n']-(int)$rows['orders']);
        return $rows;
    }

    public function daily(int $tenant,string $since,string $until='9999-12-31 23:59:59'): array
    {
        return $this->db->all(
            "SELECT DATE(COALESCE(d.paid_at,o.created_at)) day,SUM(o.total) total,COUNT(*) orders
             FROM orders o LEFT JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id
             WHERE o.tenant_id=? AND o.status='paid' AND COALESCE(d.paid_at,o.created_at)>=? AND COALESCE(d.paid_at,o.created_at)<?
             GROUP BY DATE(COALESCE(d.paid_at,o.created_at)) ORDER BY day",
            [$tenant,$since,$until]
        );
    }

    public function exportXlsx(int $tenant,string $since,string $until='9999-12-31 23:59:59'): void
    {
        $rows=[['Tarih','Ciro (TL)','Sipariş sayısı']];
        foreach($this->daily($tenant,$since,$until) as $row)$rows[]=[$row['day'],(float)$row['total'],(int)$row['orders']];
        $rows[]=[];
        $rows[]=['Finansal özet','TL'];
        foreach($this->totals($tenant,$since,$until) as $key=>$value)$rows[]=[$key,(float)$value];
        Xlsx::download('kodpazar-satis-raporu',$rows);
    }

    public static function csvCell(string $value): string
    {
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u',$value)? "'".$value:$value;
    }

    public function exportCsv(int $tenant,string $since,string $until='9999-12-31 23:59:59'): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-satis-raporu.csv"');
        $out=fopen('php://output','w');
        fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,['Tarih','Ciro (TL)','Sipariş sayısı'],';','"','');
        foreach($this->daily($tenant,$since,$until) as $row){
            fputcsv($out,[self::csvCell((string)$row['day']),$row['total'],$row['orders']],';','"','');
        }
        fclose($out);
    }
}
