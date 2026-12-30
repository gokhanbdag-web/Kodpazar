<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class ScopedFinancialReport
{
    public const HEADERS=['source'=>'Mağaza kaynağı','warehouse'=>'Depo','gross'=>'Brüt satış','vat'=>'KDV','cost'=>'Alış maliyeti','fees'=>'Komisyon ve giderler','refund'=>'İade','return_vat'=>'İade KDV','recovered'=>'Geri kazanılan maliyet','contribution'=>'Finansal katkı'];
    public function __construct(private Database $db) {}

    public function rows(int $tenant,array $scope,ReportPeriod $period): array
    {
        [$where,$args]=ScopedOrders::condition($scope);
        // Full-order scope protects aggregates; returns are preaggregated per line.
        $gross='SUM(i.quantity*i.unit_price-a.discount)';
        $vat='SUM(x.vat_total)';$cost='SUM(i.quantity*x.unit_cost)';
        $fees='SUM(a.commission+a.shipping_cost+a.other_cost)';
        $refund='SUM(COALESCE(r.refund,0))';$returnVat='SUM(COALESCE(r.vat,0))';$recovered='SUM(COALESCE(r.cost,0))';
        return $this->db->all("SELECT o.source,w.name warehouse,$gross gross,$vat vat,$cost cost,$fees fees,$refund refund,$returnVat return_vat,$recovered recovered,($gross-$vat-$cost-$fees-$refund+$returnVat+$recovered) contribution
            FROM orders o JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id
            JOIN order_items i ON i.tenant_id=o.tenant_id AND i.order_id=o.id
            JOIN order_line_details x ON x.tenant_id=i.tenant_id AND x.order_id=i.order_id AND x.item_id=i.id
            JOIN order_line_adjustments a ON a.tenant_id=i.tenant_id AND a.order_id=i.order_id AND a.item_id=i.id
            JOIN warehouses w ON w.tenant_id=x.tenant_id AND w.id=x.warehouse_id
            LEFT JOIN (SELECT tenant_id,order_id,item_id,SUM(refund_amount) refund,SUM(vat_adjustment) vat,SUM(recovered_cost) cost FROM order_returns WHERE tenant_id=? AND created_at<? GROUP BY tenant_id,order_id,item_id) r ON r.tenant_id=i.tenant_id AND r.order_id=i.order_id AND r.item_id=i.id
            WHERE o.tenant_id=? AND o.status='paid' AND d.paid_at>=? AND d.paid_at<?".$where." AND NOT EXISTS (SELECT 1 FROM order_items z LEFT JOIN order_line_adjustments za ON za.tenant_id=z.tenant_id AND za.order_id=z.order_id AND za.item_id=z.id WHERE z.tenant_id=o.tenant_id AND z.order_id=o.id AND za.item_id IS NULL) GROUP BY o.source,w.id,w.name ORDER BY o.source,w.name,w.id",[$tenant,$period->end,$tenant,$period->start,$period->end,...$args]);
    }

    public function export(int $tenant,array $scope,ReportPeriod $period,string $format): void
    {
        $rows=[array_values(self::HEADERS)];
        foreach($this->rows($tenant,$scope,$period) as $r){
            $row=[];foreach(array_keys(self::HEADERS) as $key)$row[]=in_array($key,['source','warehouse'],true)?($format==='csv'?FinancialReports::csvCell((string)$r[$key]):$r[$key]):FinancialReports::exportNumber($r[$key]);
            $rows[]=$row;
        }
        if($format==='xlsx'){Xlsx::download('kodpazar-yetkili-finans',$rows);return;}
        header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="kodpazar-yetkili-finans.csv"');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");foreach($rows as $row)fputcsv($out,$row,';','"','');fclose($out);
    }
}
