<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\Database;

final class ConnectionHealth
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function rows(int $tenant,?string $module=null): array
    {
        $accounts=array_values(array_filter($this->registry->connections($tenant),static fn($a)=>$module===null||$a['module_id']===$module));
        if(!$accounts)return [];
        $ids=array_map('intval',array_column($accounts,'id'));
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $counts=array_column($this->db->all("SELECT connection_id,
            SUM(status='queued' AND available_at<=NOW()) ready,
            SUM(status='queued' AND available_at>NOW()) deferred,
            SUM(status='running') running,
            SUM(status='running' AND claimed_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)) stale,
            SUM(status='review') review_count,
            SUM(status='done') completed,
            MIN(CASE WHEN status='queued' AND available_at<=NOW() THEN available_at END) oldest_ready
            FROM jobs WHERE tenant_id=? AND connection_id IN ($marks) GROUP BY connection_id",[$tenant,...$ids]),null,'connection_id');
        $out=[];
        foreach($accounts as $account){
            $row=$counts[$account['id']]??[];
            $data=[];
            foreach(['ready','deferred','running','stale','review_count','completed'] as $key)$data[$key]=(int)($row[$key]??0);
            $out[]=['connection_id'=>(int)$account['id'],'name'=>$account['module_name'].' / '.$account['name'],
                'oldest_ready'=>$row['oldest_ready']??null,'attention'=>$data['review_count']>0||$data['stale']>0]+$data;
        }
        return $out;
    }
}
