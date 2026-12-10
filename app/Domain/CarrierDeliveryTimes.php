<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

/** Carrier timestamps are UTC and must not be confused with polling observations. */
final class CarrierDeliveryTimes
{
    private const TABLES=['full'=>'shipments','partial'=>'partial_shipments','return'=>'return_shipments'];

    public function __construct(private Database $db) {}

    public function summary(int $tenant,int $connection,string $start,string $end,bool $returns): array
    {
        $queries=[];$params=[];
        foreach($returns?['return']:['full','partial'] as $kind){
            $table=self::TABLES[$kind];
            $queries[]="SELECT COUNT(DISTINCT o.delivered_at) versions,
                TIMESTAMPDIFF(SECOND,'1970-01-01 00:00:00',MIN(o.delivered_at))-CAST(UNIX_TIMESTAMP(s.created_at) AS SIGNED) elapsed
                FROM $table s JOIN shipping_provider_observations o
                ON o.tenant_id=s.tenant_id AND o.connection_id=s.connection_id AND o.record_id=s.id
                AND o.record_kind=? AND o.external_id=s.external_id AND o.delivered_at IS NOT NULL
                WHERE s.tenant_id=? AND s.connection_id=? AND s.created_at>=? AND s.created_at<? AND s.status='delivered'
                GROUP BY s.id,s.created_at";
            array_push($params,$kind,$tenant,$connection,$start,$end);
        }
        $row=$this->db->one("SELECT COALESCE(SUM(versions=1 AND elapsed>=0),0) measured,
            COALESCE(SUM(versions>1 OR elapsed<0),0) conflicting,
            AVG(CASE WHEN versions=1 AND elapsed>=0 THEN elapsed END) average_seconds,
            MIN(CASE WHEN versions=1 AND elapsed>=0 THEN elapsed END) minimum_seconds,
            MAX(CASE WHEN versions=1 AND elapsed>=0 THEN elapsed END) maximum_seconds
            FROM (".implode(' UNION ALL ',$queries).") durations",$params);
        $summary=['carrier_timed_packages'=>(int)$row['measured'],'carrier_conflicting_packages'=>(int)$row['conflicting']];
        foreach(['average','minimum','maximum'] as $metric){
            $value=$row[$metric.'_seconds'];
            $summary['carrier_'.$metric.'_hours']=$value===null?null:round((float)$value/3600,2);
        }
        return $summary;
    }
}
