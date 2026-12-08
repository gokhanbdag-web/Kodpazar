<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

/** Measure only explicitly verified carrier custody-to-delivery intervals. */
final class CarrierTransitTimes
{
    private const TABLES=['full'=>'shipments','partial'=>'partial_shipments','return'=>'return_shipments'];
    public function __construct(private Database $db) {}

    public function summary(int $tenant,int $connection,string $start,string $end,bool $returns): array
    {
        $queries=[];$params=[];
        foreach($returns?['return']:['full','partial'] as $kind){
            $table=self::TABLES[$kind];
            $queries[]="SELECT h.versions handovers,o.versions deliveries,
                TIMESTAMPDIFF(SECOND,h.handed_over,o.delivered_at) elapsed
                FROM $table s
                JOIN (
                    SELECT record_id,COUNT(DISTINCT event_at) versions,MIN(event_at) handed_over
                    FROM shipping_tracking_events WHERE tenant_id=? AND connection_id=? AND record_kind=? AND event_status='handed_over'
                    GROUP BY record_id
                ) h ON h.record_id=s.id
                JOIN (
                    SELECT record_id,external_id,COUNT(DISTINCT delivered_at) versions,MIN(delivered_at) delivered_at
                    FROM shipping_provider_observations WHERE tenant_id=? AND connection_id=? AND record_kind=? AND delivered_at IS NOT NULL
                    GROUP BY record_id,external_id
                ) o ON o.record_id=s.id AND o.external_id=s.external_id
                WHERE s.tenant_id=? AND s.connection_id=? AND s.created_at>=? AND s.created_at<? AND s.status='delivered'";
            array_push($params,$tenant,$connection,$kind,$tenant,$connection,$kind,$tenant,$connection,$start,$end);
        }
        $valid='handovers=1 AND deliveries=1 AND elapsed>=0';
        $row=$this->db->one("SELECT COALESCE(SUM($valid),0) measured,
            COALESCE(SUM(NOT ($valid)),0) conflicting,
            AVG(CASE WHEN $valid THEN elapsed END) average_seconds,
            MIN(CASE WHEN $valid THEN elapsed END) minimum_seconds,
            MAX(CASE WHEN $valid THEN elapsed END) maximum_seconds
            FROM (".implode(' UNION ALL ',$queries).") durations",$params);
        $out=['transit_timed_packages'=>(int)$row['measured'],'transit_conflicting_packages'=>(int)$row['conflicting']];
        foreach(['average','minimum','maximum'] as $key){
            $value=$row[$key.'_seconds'];
            $out['transit_'.$key.'_hours']=$value===null?null:round((float)$value/3600,2);
        }
        return $out;
    }
}
