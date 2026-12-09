<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,PlanLimits};
use KodPazar\Modules\Dependencies;

final class PublicPlans
{
    public function __construct(private Database $db) {}

    public function rows(): array
    {
        BillingGuard::paidMode();
        $rows=$this->db->all('SELECT p.id,p.name,p.monthly_price,p.product_limit,p.connection_limit,y.annual_price,COALESCE(s.description,\'\') description,COALESCE(s.featured,0) featured FROM plans p LEFT JOIN plan_yearly_prices y ON y.plan_id=p.id LEFT JOIN public_plan_profiles s ON s.plan_id=p.id WHERE p.active=1 AND COALESCE(s.listed,1)=1 AND (p.monthly_price>0 OR y.annual_price>0) ORDER BY COALESCE(s.position,100),p.monthly_price,p.id');
        $limits=[];
        foreach($this->db->all('SELECT l.* FROM plan_resource_limits l JOIN plans p ON p.id=l.plan_id AND p.active=1') as $limit)$limits[$limit['plan_id']][$limit['resource']]=$limit['maximum'];
        $modules=[];
        foreach($this->db->all('SELECT pm.plan_id,m.id,m.name,m.version,m.manifest FROM plan_modules pm JOIN modules m ON m.id=pm.module_id AND m.active=1 AND m.installed=1 JOIN plans p ON p.id=pm.plan_id AND p.active=1 ORDER BY m.name,m.id') as $module)$modules[$module['plan_id']][]=$module;
        foreach($rows as &$row){
            $row['limits']=['Ürün'=>$row['product_limit'],'Bağlantı'=>$row['connection_limit']];
            foreach(PlanLimits::LABELS as $key=>$label)$row['limits'][$label]=$limits[$row['id']][$key]??null;
            $row['modules']=array_column(Dependencies::filter($modules[$row['id']]??[]),'name');
        }
        unset($row);return $rows;
    }
}
