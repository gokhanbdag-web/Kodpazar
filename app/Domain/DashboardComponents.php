<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,Permissions,ModulePageScope};
use KodPazar\Modules\{Registry,MetricRegistry};

final class DashboardComponents
{
    public function __construct(private Database $db,private Registry $registry) {}
    public function modules(int $tenant,array $user,ReportPeriod $period): array
    {
        if(isset($user['resource_scope'])||!Permissions::financial($user))return [];
        $out=[];
        foreach($this->registry->available($tenant) as $m){
            if($user['role']==='staff'&&(!array_key_exists($m['id'],$user['module_pages']??[])||isset($user['module_page_restrictions'][$m['id']])||(new ModulePageScope($this->db,$this->registry))->read($tenant,(int)$user['id'],$m['id'])!==null))continue;
            $counts=$this->db->one("SELECT COUNT(DISTINCT c.id) accounts,COUNT(j.id) jobs,COALESCE(SUM(j.status='review'),0) errors FROM connections c LEFT JOIN jobs j ON j.tenant_id=c.tenant_id AND j.connection_id=c.id AND j.available_at>=? AND j.available_at<? WHERE c.tenant_id=? AND c.module_id=? AND c.active=1",[$period->start,$period->end,$tenant,$m['id']]);
            $out[]=['id'=>$m['id'],'name'=>$m['name'],'type'=>$m['type'],'reports'=>(new MetricRegistry($this->db))->cards($tenant,$m,$period->start,$period->end),'charts'=>(new MetricRegistry($this->db))->dashboardSeries($tenant,$m,$period->start,$period->end)]+$counts;
        }
        return $out;
    }
    public function items(array $user,array $modules): array
    {
        $out=[['id'=>'core:sales','name'=>'Günlük satış cirosu','width'=>'12'],['id'=>'core:orders','name'=>'Günlük ödenmiş sipariş','width'=>'6']];
        if(Permissions::financial($user)&&!isset($user['resource_scope'])){
            $out=array_merge([['id'=>'core:summary','name'=>'İşletme özeti','width'=>'12'],['id'=>'core:comparison','name'=>'Önceki dönem karşılaştırması','width'=>'12']],$out);
            if(Permissions::allows($user,'reports'))$out=array_merge($out,[['id'=>'core:refund','name'=>'Günlük iade tutarı','width'=>'6'],['id'=>'core:finance','name'=>'Finansal özet','width'=>'12']]);
        }elseif(Permissions::financial($user)&&isset($user['resource_scope']))$out[]=['id'=>'core:scoped-finance','name'=>'Yetkili finansal katkı','width'=>'12'];
        foreach($modules as $m)$out[]=['id'=>$m['id'],'name'=>$m['name'],'width'=>'4','module'=>$m];
        return $out;
    }
}
