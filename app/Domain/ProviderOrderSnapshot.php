<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class ProviderOrderSnapshot
{
    public function __construct(private Database $db){}

    private static function identifier($value): string
    {
        if(!is_string($value)||$value===''||strlen($value)>190||trim($value)!==$value||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \InvalidArgumentException('Invalid provider identifier.');
        return $value;
    }

    public static function normalize(array $input,array $lines): array
    {
        $out=['payment_method'=>'','sales_channel'=>'','discounts'=>[],'packages'=>[]];
        foreach(['payment_method','sales_channel'] as $key)if(isset($input[$key]))$out[$key]=self::identifier($input[$key]);
        $discounts=$input['discounts']??[];
        if(!is_array($discounts)||count($discounts)>30)throw new \InvalidArgumentException('Invalid discount observations.');
        foreach($discounts as $key=>$amount)$out['discounts'][self::identifier($key)]=Money::decimal(Money::minor($amount));
        $packages=$input['packages']??[];
        if(!is_array($packages)||count($packages)>100)throw new \InvalidArgumentException('Invalid package observations.');
        $index=[];$expected=[];$active=[];$review=false;
        foreach($lines as $line){
            if(!is_array($line))throw new \InvalidArgumentException('Invalid order line.');
            $sku=self::identifier($line['sku']??null);$q=filter_var($line['quantity']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
            if($q===false)throw new \InvalidArgumentException('Invalid quantity.');
            $expected[$sku]=($expected[$sku]??0)+$q;
        }
        foreach($packages as $p){
            if(!is_array($p))throw new \InvalidArgumentException('Invalid package.');
            $id=self::identifier($p['id']??null);
            if(isset($index[$id]))throw new \InvalidArgumentException('Duplicate package.');
            $parent=isset($p['parent_id'])?self::identifier($p['parent_id']):null;
            $status=$p['status']??null;
            if(!in_array($status,['active','superseded','cancelled'],true))throw new \InvalidArgumentException('Invalid package status.');
            $items=$p['lines']??[];
            if(!is_array($items)||count($items)>100)throw new \InvalidArgumentException('Invalid package lines.');
            $normalized=[];
            foreach($items as $item){
                if(!is_array($item))throw new \InvalidArgumentException('Invalid package line.');
                $sku=self::identifier($item['sku']??null);$q=filter_var($item['quantity']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
                if($q===false)throw new \InvalidArgumentException('Invalid package quantity.');
                $normalized[]=['sku'=>$sku,'quantity'=>$q];
                if($status==='active')$active[$sku]=($active[$sku]??0)+$q;
            }
            if($status==='cancelled')$review=true;
            $index[$id]=['id'=>$id,'parent_id'=>$parent,'status'=>$status,'lines'=>$normalized];
        }
        foreach($index as $id=>$p){
            $seen=[$id=>true];$parent=$p['parent_id'];
            while($parent!==null){
                if(isset($seen[$parent])||!isset($index[$parent]))throw new \InvalidArgumentException('Invalid package lineage.');
                $seen[$parent]=true;
                if($index[$parent]['status']!=='superseded')$review=true;
                $parent=$index[$parent]['parent_id'];
            }
        }
        ksort($expected);ksort($active);
        if($index&&$active!==$expected)$review=true;
        $out['packages']=array_values($index);
        return ['state'=>$review?'review':'observed','data'=>$out];
    }

    public function record(array $job,array $row): bool
    {
        if(!array_key_exists('provider_order',$row)){
            // Once a provider supplies package metadata, missing subsequent metadata must not clear a review.
            $previous=$this->db->one('SELECT state FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=?',[$job['tenant_id'],$job['connection_id'],$row['external_id']]);
            if($previous!==null)$this->db->execute("UPDATE provider_order_snapshots SET state='review' WHERE tenant_id=? AND connection_id=? AND external_id=?",[$job['tenant_id'],$job['connection_id'],$row['external_id']]);
            return $previous===null;
        }
        if(!is_array($row['provider_order'])||!is_array($row['lines']??null))throw new \InvalidArgumentException('Invalid provider order metadata.');
        $snapshot=self::normalize($row['provider_order'],$row['lines']);
        $previous=$this->db->one('SELECT payload,state FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=? FOR UPDATE',[$job['tenant_id'],$job['connection_id'],$row['external_id']]);
        // Changed package allocation or a prior discrepancy requires explicit review; no stock mutation.
        if($previous){
            $old=json_decode($previous['payload'],true,32,JSON_THROW_ON_ERROR);
            if($previous['state']==='review'||$old['packages']!==$snapshot['data']['packages'])$snapshot['state']='review';
        }
        $json=json_encode($snapshot['data'],JSON_THROW_ON_ERROR);
        if(strlen($json)>262144)throw new \InvalidArgumentException('Provider snapshot too large.');
        $this->db->execute('INSERT INTO provider_order_snapshots(tenant_id,connection_id,external_id,state,payload,job_id) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE state=VALUES(state),payload=VALUES(payload),job_id=VALUES(job_id),observed_at=NOW()',[$job['tenant_id'],$job['connection_id'],$row['external_id'],$snapshot['state'],$json,$job['id']]);
        return $snapshot['state']==='observed';
    }
}
