<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\Database;

final class MetricRegistry
{
    public function __construct(private Database $db) {}

    public static function validate($reports): array
    {
        if(!is_array($reports)||count($reports)>20)throw new \InvalidArgumentException('Geçersiz rapor tanımı.');
        $keys=[];
        foreach($reports as $report){
            if(!is_array($report)||!is_string($report['key']??null)||!preg_match('/^[a-z][a-z0-9_]{1,63}$/D',$report['key'])||isset($keys[$report['key']])||!is_string($report['label']??null)||trim($report['label'])===''||strlen($report['label'])>120||!in_array($report['aggregate']??null,['sum','latest'],true)||!in_array($report['format']??null,['number','money'],true)){
                throw new \InvalidArgumentException('Geçersiz modül rapor ölçütü.');
            }
            $keys[$report['key']]=true;
        }
        return array_values($reports);
    }

    public function record(array $job,array $manifest,array $result): void
    {
        $metrics=$result['metrics']??[];
        if(!is_array($metrics))throw new \InvalidArgumentException('Geçersiz metrik sonucu.');
        $definitions=array_column($manifest['reports']??[],'key');
        foreach($metrics as $key=>$value){
            if(!in_array($key,$definitions,true)||(!is_string($value)&&!is_int($value))||!preg_match('/^-?\d{1,14}(\.\d{1,4})?$/D',(string)$value)){
                throw new \InvalidArgumentException('Tanımsız veya geçersiz rapor değeri.');
            }
            $this->db->execute(
                'INSERT INTO module_metrics(tenant_id,connection_id,job_id,metric_key,metric_value) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE metric_value=VALUES(metric_value)',
                [$job['tenant_id'],$job['connection_id'],$job['id'],$key,(string)$value]
            );
        }
    }

    public function cards(int $tenant,array $module,string $since,string $until='9999-12-31 23:59:59',?array $connections=null): array
    {
        $manifest=json_decode($module['manifest'],true,512,JSON_THROW_ON_ERROR);
        $cards=[];
        $scope=$connections===null?'':($connections?' AND m.connection_id IN ('.implode(',',array_fill(0,count($connections),'?')).')':' AND 1=0');
        foreach($manifest['reports']??[] as $report){
            if($report['aggregate']==='latest'){
                $sql='SELECT SUM(metric_value) value FROM (
                    SELECT m.metric_value,ROW_NUMBER() OVER(PARTITION BY m.connection_id ORDER BY m.id DESC) rn
                    FROM module_metrics m JOIN connections c ON c.id=m.connection_id AND c.tenant_id=m.tenant_id
                    WHERE m.tenant_id=? AND c.module_id=? AND c.active=1 AND m.metric_key=? AND m.recorded_at<?'.$scope.'
                ) ranked WHERE rn=1';
                $params=[$tenant,$module['id'],$report['key'],$until];
            }else{
                $sql='SELECT SUM(m.metric_value) value FROM module_metrics m JOIN connections c ON c.id=m.connection_id AND c.tenant_id=m.tenant_id
                    WHERE m.tenant_id=? AND c.module_id=? AND c.active=1 AND m.metric_key=? AND m.recorded_at>=? AND m.recorded_at<?'.$scope;
                $params=[$tenant,$module['id'],$report['key'],$since,$until];
            }
            $cards[]=['key'=>$report['key'],'label'=>$report['label'],'value'=>$this->db->one($sql,array_merge($params,$connections??[]))['value'],'format'=>$report['format']];
        }
        return $cards;
    }
    public function dashboardSeries(int $tenant,array $module,string $start,string $end): array
    {
        $manifest=json_decode($module['manifest'],true,512,JSON_THROW_ON_ERROR);
        $out=[];
        foreach($manifest['reports']??[] as $definition){
            $params=[$tenant,$module['id'],$definition['key'],$start,$end];
            $source="FROM module_metrics m JOIN connections c ON c.tenant_id=m.tenant_id AND c.id=m.connection_id WHERE m.tenant_id=? AND c.module_id=? AND c.active=1 AND m.metric_key=? AND m.recorded_at>=? AND m.recorded_at<?";
            if($definition['aggregate']==='latest'){
                $rows=$this->db->all("SELECT day,SUM(metric_value) value FROM (SELECT DATE(m.recorded_at) day,m.metric_value,ROW_NUMBER() OVER(PARTITION BY m.connection_id,DATE(m.recorded_at) ORDER BY m.recorded_at DESC,m.id DESC) rn ".$source.") observations WHERE rn=1 GROUP BY day ORDER BY day",$params);
            }else $rows=$this->db->all("SELECT DATE(m.recorded_at) day,SUM(m.metric_value) value ".$source." GROUP BY DATE(m.recorded_at) ORDER BY day",$params);
            $out[]=$definition+['rows'=>$rows];
        }
        return $out;
    }

    public function daily(int $tenant,array $module,string $key,?array $connections=null): array
    {
        $scope=$connections===null?'':($connections?' AND m.connection_id IN ('.implode(',',array_fill(0,count($connections),'?')).')':' AND 1=0');
        return $this->db->all("SELECT DATE(m.recorded_at) day,SUM(m.metric_value) value FROM module_metrics m JOIN connections c ON c.tenant_id=m.tenant_id AND c.id=m.connection_id WHERE m.tenant_id=? AND c.module_id=? AND c.active=1 AND m.metric_key=? AND m.recorded_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)".$scope." GROUP BY DATE(m.recorded_at) ORDER BY day",[$tenant,$module['id'],$key,...($connections??[])]);
    }
}
