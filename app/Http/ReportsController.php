<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class ReportsController extends TenantContext
{
    public function read(string $route): void {
        $t=$this->tenant;$db=$this->db;$days=(int)($_GET['days']??30);if(!in_array($days,[7,30,90],true))$days=30;$since=date('Y-m-d H:i:s',strtotime('-'.$days.' days'));
        $metrics=['Ürünler'=>$db->one('SELECT COUNT(*) n FROM products WHERE tenant_id=?',[$t])['n'],'Siparişler'=>$db->one('SELECT COUNT(*) n FROM orders WHERE tenant_id=? AND created_at>=?',[$t,$since])['n'],'Ciro (TL)'=>$db->one("SELECT COALESCE(SUM(total),0) n FROM orders WHERE tenant_id=? AND status='paid' AND created_at>=?",[$t,$since])['n'],'Kullanılabilir stok'=>$db->one('SELECT COALESCE(SUM(quantity-reserved),0) n FROM inventory WHERE tenant_id=?',[$t])['n']];
        $financial=new \KodPazar\Domain\FinancialReports($db);
        $series=$financial->daily($t,$since);
        $comparison=(new \KodPazar\Domain\PeriodComparison($db))->compare($t,$days);
        $finance=$financial->totals($t,$since);
        $modules=[];foreach($this->registry->available($t) as $m){$counts=$db->one("SELECT COUNT(DISTINCT c.id) accounts,COUNT(j.id) jobs,COALESCE(SUM(j.status='review'),0) errors FROM connections c LEFT JOIN jobs j ON j.tenant_id=c.tenant_id AND j.connection_id=c.id AND j.available_at>=? WHERE c.tenant_id=? AND c.module_id=? AND c.active=1",[$since,$t,$m['id']]);$modules[]=['id'=>$m['id'],'name'=>$m['name'],'type'=>$m['type'],'reports'=>(new \KodPazar\Modules\MetricRegistry($db))->cards($t,$m,$since)]+$counts;}
        $layout=new \KodPazar\Domain\DashboardPreferences($db);
        $preferences=$layout->read($t,(int)$this->user['id']);
        $modules=$layout->arrange($modules,$preferences);
        $analytics=new \KodPazar\Domain\Analytics($db);
        $breakdowns=[];$stock=[];$returnReport=[];$expenseTotals=[];
        if(\KodPazar\Core\Permissions::allows($this->user,'reports')){
            foreach(['product'=>'Ürün','variant'=>'Varyasyon','category'=>'Kategori','brand'=>'Marka'] as $key=>$label)$breakdowns[$label]=$analytics->sales($t,$since,$key);
            $stock=$analytics->stock($t);$returnReport=$analytics->returns($t,$since);
            $expenseTotals=(new \KodPazar\Domain\Expenses($db))->totals($t,$since);
        }
        $this->render('dashboard',['finance'=>\KodPazar\Core\Permissions::allows($this->user,'reports')?$finance:null,'comparison'=>$comparison,'unsold'=>$route==='reports'?(new \KodPazar\Domain\PeriodComparison($db))->unsold($t,$since):[],'breakdowns'=>$breakdowns,'stockReport'=>$stock,'returnReport'=>$returnReport,'expenseTotals'=>$expenseTotals,'preferences'=>$preferences,'title'=>$route==='reports'?'Raporlar':'Genel bakış','metrics'=>$metrics,'series'=>$series,'modules'=>$modules,'days'=>$days,'route'=>$route]);
    }
}
}
