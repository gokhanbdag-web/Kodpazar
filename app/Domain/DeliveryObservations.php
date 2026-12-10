<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class DeliveryObservations
{
    private const TABLES=['full'=>'shipments','partial'=>'partial_shipments','return'=>'return_shipments'];

    public function __construct(private Database $db) {}

    // Record the first validated transition to delivered, not a carrier-supplied delivery timestamp.
    public function record(string $kind,int $tenant,int $connection,int $id,string $previous,string $state): void
    {
        if($state!=='delivered'||$previous==='delivered')return;
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Delivery observation requires transaction.');
        $table=self::TABLES[$kind]??null;
        if($table===null)throw new \InvalidArgumentException('Unknown shipment kind.');
        $this->db->execute("INSERT INTO shipment_delivery_observations(tenant_id,connection_id,record_kind,record_id)
            SELECT tenant_id,connection_id,?,id FROM $table WHERE tenant_id=? AND connection_id=? AND id=? AND status='delivered'
            ON DUPLICATE KEY UPDATE observed_at=shipment_delivery_observations.observed_at",[$kind,$tenant,$connection,$id]);
    }

    public function summary(int $tenant,int $connection,string $start,string $end,bool $returns): array
    {
        $queries=[];$params=[];
        foreach($returns?['return']:['full','partial'] as $kind){
            $table=self::TABLES[$kind];
            $queries[]="SELECT TIMESTAMPDIFF(SECOND,s.created_at,d.observed_at) elapsed
                FROM $table s JOIN shipment_delivery_observations d ON d.tenant_id=s.tenant_id AND d.connection_id=s.connection_id AND d.record_id=s.id AND d.record_kind=?
                WHERE s.tenant_id=? AND s.connection_id=? AND s.created_at>=? AND s.created_at<? AND s.status='delivered' AND d.observed_at>=s.created_at";
            array_push($params,$kind,$tenant,$connection,$start,$end);
        }
        $row=$this->db->one('SELECT COUNT(*) timed_packages,AVG(elapsed) average_seconds,MIN(elapsed) minimum_seconds,MAX(elapsed) maximum_seconds FROM ('.implode(' UNION ALL ',$queries).') durations',$params);
        return ['timed_packages'=>(int)$row['timed_packages'],
            'average_hours'=>$row['average_seconds']===null?null:round((float)$row['average_seconds']/3600,2),
            'minimum_hours'=>$row['minimum_seconds']===null?null:round((float)$row['minimum_seconds']/3600,2),
            'maximum_hours'=>$row['maximum_seconds']===null?null:round((float)$row['maximum_seconds']/3600,2)];
    }
}
