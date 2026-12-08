<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class ReportsController extends TenantContext
{
    public function read(string $route): void {
        $t=$this->tenant;$db=$this->db;$period=\KodPazar\Domain\ReportPeriod::fromQuery($_GET);$days=$period->days;$since=$period->start;$until=$period->end;
        $components=new \KodPazar\Domain\DashboardComponents($db,$this->registry);
        $layout=new \KodPazar\Domain\DashboardPreferences($db);
        $preferences=$layout->read($t,(int)$this->user['id']);
        if($route==='dashboard'&&(isset($this->user['resource_scope'])||!\KodPazar\Core\Permissions::financial($this->user))){
            $scope=$this->user['resource_scope']??null;
            $series=\KodPazar\Domain\ReportSeries::calendar($period,(new \KodPazar\Domain\ScopedOrders($db))->daily($t,$scope,$period));
            $financialRows=$scope!==null&&\KodPazar\Core\Permissions::financial($this->user)?(new \KodPazar\Domain\ScopedFinancialReport($db))->rows($t,$scope,$period):[];
            $items=$layout->arrange($components->items($this->user,[]),$preferences);
            $this->render('dashboard_custom',['title'=>'Genel bakış','route'=>$route,'period'=>$period,'days'=>$days,'series'=>$series,'items'=>$items,'preferences'=>$preferences,'financialRows'=>$financialRows,'scoped'=>true]);return;
        }
        if(isset($this->user['resource_scope'])&&\KodPazar\Core\Permissions::financial($this->user)){
            $this->render('sales_scoped',['title'=>'Yetkili finansal rapor','route'=>$route,'period'=>$period,'rows'=>(new \KodPazar\Domain\ScopedOrders($db))->daily($t,$this->user['resource_scope'],$period),'financialRows'=>(new \KodPazar\Domain\ScopedFinancialReport($db))->rows($t,$this->user['resource_scope'],$period)]);return;
        }
        if(isset($this->user['resource_scope'])||!\KodPazar\Core\Permissions::financial($this->user)){
            $this->render('sales_scoped',['title'=>$route==='reports'?'Yetkili satış raporu':'Genel bakış','route'=>$route,'period'=>$period,'rows'=>(new \KodPazar\Domain\ScopedOrders($db))->daily($t,$this->user['resource_scope']??null,$period)]);return;
        }
        $metrics=['Ürünler'=>$db->one('SELECT COUNT(*) n FROM products WHERE tenant_id=?',[$t])['n'],'Siparişler'=>$db->one('SELECT COUNT(*) n FROM orders WHERE tenant_id=? AND created_at>=? AND created_at<?',[$t,$since,$until])['n'],'Ciro (TL)'=>(new \KodPazar\Domain\PeriodComparison($db))->totals($t,$since,$until)['gross'],'Kullanılabilir stok'=>$db->one('SELECT COALESCE(SUM(quantity-reserved),0) n FROM inventory WHERE tenant_id=?',[$t])['n']];
        $financial=new \KodPazar\Domain\FinancialReports($db);
        $series=\KodPazar\Domain\ReportSeries::calendar($period,$financial->daily($t,$since,$until));
        $comparison=(new \KodPazar\Domain\PeriodComparison($db))->comparePeriod($t,$period);
        $finance=$financial->totals($t,$since,$until);
        $modules=$components->modules($t,$this->user,$period);
        $modules=$layout->arrange($modules,$preferences);
        if($route==='dashboard'){
            if(!\KodPazar\Core\Permissions::allows($this->user,'products'))unset($metrics['Ürünler']);
            if(!\KodPazar\Core\Permissions::allows($this->user,'inventory'))unset($metrics['Kullanılabilir stok']);
            if(\KodPazar\Core\Permissions::allows($this->user,'reports')){
                $returns=$db->all('SELECT DATE(created_at) day,SUM(refund_amount) refund,SUM(quantity) quantity FROM order_returns WHERE tenant_id=? AND created_at>=? AND created_at<? GROUP BY DATE(created_at)',[$t,$since,$until]);
                $series=\KodPazar\Domain\ReportSeries::calendar($period,$financial->daily($t,$since,$until),$returns);
            }
            $items=$layout->arrange($components->items($this->user,$modules),$preferences);
            $this->render('dashboard_custom',compact('period','days','route','metrics','series','comparison','finance','items','preferences')+['title'=>'Genel bakış']);return;
        }
        $breakdowns=[];$stock=[];$returnReport=[];$expenseTotals=[];$storeFinance=[];$vatReport=[];$dailyDetails=[];$dailyComparison=[];$unsold=[];$shippingReport=null;
        if(\KodPazar\Core\Permissions::allows($this->user,'reports')){
            if($route==='reports'){
                $details=(new \KodPazar\Domain\ReportDetails($db,$this->registry))->read($t,$period);
                $breakdowns=$details['breakdowns'];$stock=$details['stockReport'];$returnReport=$details['returnReport'];
                $storeFinance=$details['storeFinance'];$vatReport=$details['vatReport'];$expenseTotals=$details['expenseTotals'];
                $dailyDetails=$details['daily'];$dailyComparison=$details['dailyComparison'];$unsold=$details['unsold'];$shippingReport=$details['shippingReport'];
                $series=$dailyDetails;$comparison=$details['comparison'];$finance=$details['finance'];
            }
        }
        $this->render('dashboard',['finance'=>\KodPazar\Core\Permissions::allows($this->user,'reports')?$finance:null,'comparison'=>$comparison,'unsold'=>$unsold,'dailyDetails'=>$dailyDetails,'dailyComparison'=>$dailyComparison,'shippingReport'=>$shippingReport,'storeFinance'=>$storeFinance,'vatReport'=>$vatReport,'breakdowns'=>$breakdowns,'stockReport'=>$stock,'returnReport'=>$returnReport,'expenseTotals'=>$expenseTotals,'preferences'=>$preferences,'title'=>$route==='reports'?'Raporlar':'Genel bakış','metrics'=>$metrics,'series'=>$series,'modules'=>$modules,'days'=>$days,'period'=>$period,'route'=>$route]);
    }
}
