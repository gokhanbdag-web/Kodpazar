<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class AuditRetention
{
    public function __construct(private Database $db) {}

    public function run(int $days,bool $apply=false): array
    {
        if($days<365||$days>36500)throw new \InvalidArgumentException('Audit retention must be at least 365 days.');
        $cutoff=(new \DateTimeImmutable('now'))->modify('-'.$days.' days')->format('Y-m-d H:i:s');
        $count=(int)$this->db->one('SELECT COUNT(*) n FROM audit_log WHERE created_at<?',[$cutoff])['n'];
        if(!$apply)return ['eligible'=>$count,'deleted'=>0,'cutoff'=>$cutoff];
        if(!Maintenance::enabled())throw new \RuntimeException('Enable maintenance before applying audit retention.');
        $deleted=$this->db->transaction(function()use($cutoff){
            $deleted=$this->db->execute('DELETE FROM audit_log WHERE created_at<? ORDER BY id LIMIT 10000',[$cutoff])->rowCount();
            if($deleted)$this->db->execute('INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(NULL,NULL,?,?)',['system.audit_retention','Cutoff '.$cutoff.'; deleted '.$deleted.' rows']);
            return $deleted;
        });
        return ['eligible'=>$count,'deleted'=>$deleted,'cutoff'=>$cutoff];
    }
}
