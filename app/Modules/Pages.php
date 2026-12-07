<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError};

final class Pages
{
    public function __construct(private Database $db,private Registry $registry) {}

    public static function validate($pages,array $actions,array $reports): array
    {
        if(!is_array($pages)||count($pages)>20)throw new \InvalidArgumentException('Geçersiz modül sayfaları.');
        $actionKeys=array_column($actions,'operation');$reportKeys=array_column($reports,'key');$seen=[];
        foreach($pages as $page){
            if(!is_array($page)||!is_string($page['id']??null)||!preg_match('/^[a-z][a-z0-9-]{1,39}$/D',$page['id'])||isset($seen[$page['id']])||!is_string($page['label']??null)||trim($page['label'])===''||strlen($page['label'])>120)throw new \InvalidArgumentException('Geçersiz modül sayfası.');
            foreach(['actions'=>$actionKeys,'reports'=>$reportKeys] as $key=>$allowed){
                $values=$page[$key]??[];
                if(!is_array($values)||count($values)>40)throw new \InvalidArgumentException('Geçersiz sayfa içeriği.');
                foreach($values as $value)if(!is_string($value)||!in_array($value,$allowed,true))throw new \InvalidArgumentException('Tanımsız modül sayfası içeriği.');
            }
            $seen[$page['id']]=true;
        }
        return array_values($pages);
    }

    public function page(int $tenant,string $module,string $id): array
    {
        $m=$this->registry->require($tenant,$module);
        $manifest=json_decode($m['manifest'],true,512,JSON_THROW_ON_ERROR);
        foreach($manifest['pages']??[] as $page){
            if($page['id']!==$id)continue;
            $actions=array_values(array_filter($manifest['actions'],fn($a)=>in_array($a['operation'],$page['actions']??[],true)));
            $metrics=new MetricRegistry($this->db);
            $cards=array_values(array_filter($metrics->cards($tenant,$m,date('Y-m-d H:i:s',strtotime('-30 days'))),fn($card)=>in_array($card['key'],$page['reports']??[],true)));
            $charts=[];
            foreach($manifest['reports'] as $report)if(in_array($report['key'],$page['reports']??[],true)&&$report['aggregate']==='sum')$charts[]=['label'=>$report['label'],'points'=>$metrics->daily($tenant,$m,$report['key'])];
            return ['page'=>$page,'module'=>$m,'actions'=>$actions,'cards'=>$cards,'charts'=>$charts,'connections'=>array_values(array_filter($this->registry->connections($tenant),fn($c)=>$c['module_id']===$module))];
        }
        throw new HttpError(404,'Modül sayfası bulunamadı.');
    }
}
