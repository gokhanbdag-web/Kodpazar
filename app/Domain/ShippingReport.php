<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;
use KodPazar\Modules\Registry;

final class ShippingReport
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function read(int $tenant,string $start,string $end): array
    {
        // Order-level cost is counted once, never once per package.
        $cost=$this->db->one("SELECT COUNT(*) orders,COALESCE(SUM(d.shipping_cost),0) cost,
            COALESCE(SUM(d.shipping_cost>0),0) cost_orders,COALESCE(SUM(d.shipping_desi),0) desi
            FROM order_details d JOIN orders o ON o.tenant_id=d.tenant_id AND o.id=d.order_id
            WHERE d.tenant_id=? AND o.status='paid' AND d.paid_at>=? AND d.paid_at<?",[$tenant,$start,$end]);
        $rows=[];$returns=[];$timing=new DeliveryObservations($this->db);$carrierTiming=new CarrierDeliveryTimes($this->db);$transitTiming=new CarrierTransitTimes($this->db);
        // Do not reveal inactive or uninstalled provider identities.
        foreach($this->registry->connections($tenant,'shipping') as $account){
            $id=(int)$account['id'];
            $counts=$this->db->one("SELECT COUNT(*) packages,COALESCE(SUM(kind='full'),0) full_packages,
                COALESCE(SUM(kind='partial'),0) partial_packages,COALESCE(SUM(status='delivered'),0) delivered,
                COALESCE(SUM(status IN ('cancelled','rejected','returned')),0) unsuccessful,
                COALESCE(SUM(status NOT IN ('delivered','cancelled','rejected','returned')),0) unresolved
                FROM (
                    SELECT 'full' kind,status FROM shipments WHERE tenant_id=? AND connection_id=? AND created_at>=? AND created_at<?
                    UNION ALL
                    SELECT 'partial' kind,status FROM partial_shipments WHERE tenant_id=? AND connection_id=? AND created_at>=? AND created_at<?
                ) records",[$tenant,$id,$start,$end,$tenant,$id,$start,$end]);
            $returnCounts=$this->db->one("SELECT COUNT(*) packages,
                COALESCE(SUM(s.status='delivered'),0) delivered,
                COALESCE(SUM(s.status IN ('cancelled','rejected','returned')),0) unsuccessful,
                COALESCE(SUM(s.status NOT IN ('delivered','cancelled','rejected','returned')),0) unresolved
                FROM return_shipments s
                WHERE s.tenant_id=? AND s.connection_id=? AND s.created_at>=? AND s.created_at<?",[$tenant,$id,$start,$end]);
            if((int)$returnCounts['packages']>0)$returns[]=['name'=>$account['module_name'].' / '.$account['name']]+$returnCounts+[
                'delivered_percent'=>round(100*(int)$returnCounts['delivered']/(int)$returnCounts['packages'],2),
            ]+$timing->summary($tenant,$id,$start,$end,true)+$carrierTiming->summary($tenant,$id,$start,$end,true)+$transitTiming->summary($tenant,$id,$start,$end,true);
            if((int)$counts['packages']===0)continue;
            $rows[]=['name'=>$account['module_name'].' / '.$account['name']]+$counts+[
                'delivered_percent'=>round(100*(int)$counts['delivered']/(int)$counts['packages'],2),
            ]+$timing->summary($tenant,$id,$start,$end,false)+$carrierTiming->summary($tenant,$id,$start,$end,false)+$transitTiming->summary($tenant,$id,$start,$end,false);
        }
        return ['cost'=>$cost,'accounts'=>$rows,'return_accounts'=>$returns,'charges'=>(new ShippingCharges($this->db,$this->registry))->summary($tenant,$start,$end)];
    }
}
