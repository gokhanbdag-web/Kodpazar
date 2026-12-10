<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;
use KodPazar\Modules\Registry;

final class ReportDetails
{
    public function __construct(private Database $db,private Registry $registry) {}

    private function dailyReturns(int $tenant,string $from,string $to): array
    {
        return $this->db->all('SELECT DATE(created_at) day,SUM(refund_amount) refund,SUM(quantity) quantity FROM order_returns WHERE tenant_id=? AND created_at>=? AND created_at<? GROUP BY DATE(created_at) ORDER BY day',[$tenant,$from,$to]);
    }

    public function read(int $tenant,ReportPeriod $period): array
    {
        $from=$period->start;$to=$period->end;
        $financial=new FinancialReports($this->db);
        $analytics=new Analytics($this->db);
        $breakdown=new FinanceBreakdown($this->db,$this->registry);
        $comparison=new PeriodComparison($this->db);
        $groups=[];
        foreach(['product'=>'Ürün','variant'=>'Varyasyon','category'=>'Kategori','brand'=>'Marka'] as $key=>$label){
            $groups[$label]=$analytics->sales($tenant,$from,$key,$to);
        }
        $sales=$financial->daily($tenant,$from,$to);
        $returns=$this->dailyReturns($tenant,$from,$to);
        return [
            'daily'=>ReportSeries::calendar($period,$sales,$returns),
            'dailyComparison'=>ReportSeries::comparison($period,$sales,$financial->daily($tenant,$period->previousStart(),$from),$returns,$this->dailyReturns($tenant,$period->previousStart(),$from)),
            'comparison'=>$comparison->comparePeriod($tenant,$period),
            'finance'=>$financial->totals($tenant,$from,$to),
            'breakdowns'=>$groups,
            'stockReport'=>$analytics->stock($tenant),
            'returnReport'=>$analytics->returns($tenant,$from,$to),
            'expenseTotals'=>(new Expenses($this->db))->totals($tenant,$from,$to),
            'storeFinance'=>$breakdown->stores($tenant,$from,$to),
            'vatReport'=>$breakdown->vat($tenant,$from,$to),
            'unsold'=>$comparison->unsold($tenant,$from,$to),
            'shippingReport'=>(new ShippingReport($this->db,$this->registry))->read($tenant,$from,$to),
        ];
    }
}
