<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};
use KodPazar\Modules\Registry;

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
        foreach(['payment_method','sales_channel'] as $key)if(isset($input[$key])&&$input[$key]!=='')$out[$key]=self::identifier($input[$key]);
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
        ksort($index,SORT_STRING);
        foreach($index as &$package)usort($package['lines'],static fn($a,$b)=>strcmp($a['sku'],$b['sku'])?:($a['quantity']<=>$b['quantity']));
        unset($package);
        $out['packages']=array_values($index);
        if(array_key_exists('pending_revision',$input)){
            if(!is_array($input['pending_revision']))throw new \InvalidArgumentException('Invalid pending revision.');
            $out['pending_revision']=ProviderPendingRevision::normalize($input['pending_revision'],$out['packages'],$lines);
            $review=true;
        }
        if(array_key_exists('cancellations',$input)){
            if(!is_array($input['cancellations']))throw new \InvalidArgumentException('Invalid cancellation list.');
            $out['cancellations']=ProviderCancellation::normalize($input['cancellations'],$out['packages'],$lines);
        }
        return ['state'=>$review?'review':'observed','data'=>$out];
    }

    public function record(array $job,array $row): bool
    {
        if(!array_key_exists('provider_order',$row)){
            // Once a provider supplies package metadata, missing subsequent metadata must not clear a review.
            $previous=$this->db->one('SELECT state,payload,job_id FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=? FOR UPDATE',[$job['tenant_id'],$job['connection_id'],$row['external_id']]);
            if($previous===null)return true;
            $missing=['metadata_missing'=>true];
            $fresh=$this->observe($job,$row['external_id'],'review',json_encode($missing,JSON_THROW_ON_ERROR));
            if($fresh&&(int)$job['id']>(int)$previous['job_id'])$this->db->execute("UPDATE provider_order_snapshots SET state='review',job_id=?,payload=JSON_SET(payload,'$.metadata_missing',true),observed_at=NOW() WHERE tenant_id=? AND connection_id=? AND external_id=?",[$job['id'],$job['tenant_id'],$job['connection_id'],$row['external_id']]);
            return false;
        }
        if(!is_array($row['provider_order'])||!is_array($row['lines']??null))throw new \InvalidArgumentException('Invalid provider order metadata.');
        $snapshot=self::normalize($row['provider_order'],$row['lines']);
        $previous=$this->db->one('SELECT payload,state,job_id FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=? FOR UPDATE',[$job['tenant_id'],$job['connection_id'],$row['external_id']]);
        // Changed package allocation or a prior discrepancy requires explicit review; no stock mutation.
        if($previous){
            $old=json_decode($previous['payload'],true,32,JSON_THROW_ON_ERROR);
            if($previous['state']==='review'||$old['packages']!==$snapshot['data']['packages'])$snapshot['state']='review';
        }
        $canonical=[];
        if(count($row['lines'])>100)throw new \InvalidArgumentException('Too many order lines.');
        foreach($row['lines'] as $line)$canonical[]=['sku'=>$line['sku'],'quantity'=>(int)$line['quantity'],'price'=>Money::decimal(Money::minor($line['price']??'')),'vat_rate'=>Money::decimal(Money::minor($line['vat_rate']??'0'))];
        $status=$row['status']??'pending';
        if(!in_array($status,['pending','paid','cancelled'],true))throw new \InvalidArgumentException('Invalid order state.');
        if(isset($snapshot['data']['pending_revision'])&&($status!=='pending'||!empty($snapshot['data']['cancellations'])))throw new \InvalidArgumentException('Pending revision requires an unpaid order without refund claims.');
        $amounts=[];
        foreach(['discount','commission','shipping_cost','other_cost'] as $key)$amounts[$key]=Money::decimal(Money::minor($row['details'][$key]??'0'));
        $snapshot['data']['canonical_order']=['external_id'=>$row['external_id'],'status'=>$status,'lines'=>$canonical,'details'=>$amounts];
        $json=json_encode($snapshot['data'],JSON_THROW_ON_ERROR);
        if(strlen($json)>262144)throw new \InvalidArgumentException('Provider snapshot too large.');
        if(!$this->observe($job,$row['external_id'],$snapshot['state'],$json))return false;
        if($previous&&(int)$job['id']<=(int)$previous['job_id'])return false;
        $this->db->execute('INSERT INTO provider_order_snapshots(tenant_id,connection_id,external_id,state,payload,job_id) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE state=VALUES(state),payload=VALUES(payload),job_id=VALUES(job_id),observed_at=NOW()',[$job['tenant_id'],$job['connection_id'],$row['external_id'],$snapshot['state'],$json,$job['id']]);
        return $snapshot['state']==='observed';
    }

    /** Normalize object key order, but never coerce numbers, booleans or strings. */
    public static function canonicalEvidence(array $value): array
    {
        if($value&&array_keys($value)!==range(0,count($value)-1))ksort($value,SORT_STRING);
        foreach($value as &$child)if(is_array($child))$child=self::canonicalEvidence($child);
        unset($child);
        return $value;
    }

    /** The immutable ledger retains normalized observations even if a job is later removed.
     * A repeated job cannot replace its original evidence or regress the current snapshot. */
    private function observe(array $job,string $external,string $state,string $json): bool
    {
        $key=[$job['tenant_id'],$job['connection_id'],$external,$job['id']];
        $existing=$this->db->one('SELECT payload,payload_hash FROM provider_order_observations WHERE tenant_id=? AND connection_id=? AND external_id=? AND job_id=? FOR UPDATE',$key);
        if($existing){
            if(!hash_equals($existing['payload_hash'],hash('sha256',$existing['payload']))||self::canonicalEvidence(json_decode($existing['payload'],true,32,JSON_THROW_ON_ERROR))!==self::canonicalEvidence(json_decode($json,true,32,JSON_THROW_ON_ERROR)))throw new \RuntimeException('Provider observation identity reused with different evidence.');
            return false;
        }
        $this->db->execute('INSERT INTO provider_order_observations(tenant_id,connection_id,external_id,job_id,state,payload,payload_hash) VALUES(?,?,?,?,?,?,?)',[...$key,$state,$json,hash('sha256',$json)]);
        return true;
    }

    /** Acknowledges a consistent reallocation only; never accepts cancelled quantities or changes payment. */
    public function resolve(array $actor,Registry $registry,string $module,int $recordId,int $expectedJob,string $reference): void
    {
        $tenant=(int)($actor['tenant_id']??0);$reference=trim($reference);
        if(($actor['role']??'')!=='owner'||$reference===''||strlen($reference)>200)throw new HttpError(422,'Firma sahibi onayı ve doğrulama referansı gerekli.');
        $this->db->transaction(function()use($actor,$registry,$module,$recordId,$expectedJob,$reference,$tenant){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $identity=(new \KodPazar\Core\ModuleActorRevision($this->db))->lock($tenant,(int)$actor['id']);
            if(!$identity['active']||$identity['role']!=='owner')throw new HttpError(403,'Firma sahibi etkin değil.');
            $inbound=$this->db->one("SELECT * FROM inbound_records WHERE tenant_id=? AND id=? AND kind='order' FOR UPDATE",[$tenant,$recordId]);
            if(!$inbound)throw new HttpError(404,'Sipariş aktarımı bulunamadı.');
            $connection=(int)$inbound['connection_id'];
            $registry->lockEntitlements($tenant,$module);
            (new ChannelRecords($this->db,$registry))->account($tenant,$module,$connection,'import_orders');
            $snapshot=$this->db->one("SELECT * FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=? AND state='review' FOR UPDATE",[$tenant,$connection,$inbound['external_id']]);
            if(!$snapshot||(int)$snapshot['job_id']!==$expectedJob)throw new HttpError(409,'Gözlem değişti; sayfayı yenileyin.');
            $data=json_decode($snapshot['payload'],true,32,JSON_THROW_ON_ERROR);
            $order=$data['canonical_order']??null;
            if(!is_array($order)||!empty($data['metadata_missing'])||isset($data['pending_revision'])||self::normalize($data,$order['lines'])['state']!=='observed'||$order['status']==='cancelled')throw new HttpError(409,'Eksik veya iptal edilmiş paketler otomatik olarak uzlaştırılamaz.');
            if($inbound['status']==='applied'){
                $local=$this->db->one('SELECT status FROM orders WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$inbound['local_id']]);
                $revisedPayment=$local&&$local['status']==='pending'&&$order['status']==='paid'&&$this->db->one('SELECT order_id FROM provider_pending_revisions WHERE tenant_id=? AND connection_id=? AND external_id=? AND order_id=?',[$tenant,$connection,$inbound['external_id'],$inbound['local_id']]);
                if(!$local||($local['status']!==$order['status']&&!$revisedPayment))throw new HttpError(409,'Ödeme durumu farklı; ayrı ödeme veya iade incelemesi gerekli.');
                if($revisedPayment){
                    $financial=$this->db->one('SELECT commission,shipping_cost,other_cost FROM order_details WHERE tenant_id=? AND order_id=? FOR UPDATE',[$tenant,$inbound['local_id']]);
                    foreach(['commission','shipping_cost','other_cost'] as $key)if(!$financial||!isset($order['details'][$key])||Money::minor($financial[$key])!==Money::minor($order['details'][$key]))throw new HttpError(409,'Ödeme maliyetleri onaylanmış siparişle eşleşmiyor.');
                }
                // The transaction rolls back this clearance if canonical totals or payment checks fail.
                if($revisedPayment)$this->db->execute("UPDATE provider_order_snapshots SET state='observed' WHERE tenant_id=? AND connection_id=? AND external_id=?",[$tenant,$connection,$inbound['external_id']]);
                (new InboundOrderStatus($this->db))->synchronize($tenant,$connection,(int)$inbound['local_id'],$order);
            }elseif($inbound['status']!=='pending')throw new HttpError(409,'Aktarım durumu değişti.');
            $this->db->execute("UPDATE provider_order_snapshots SET state='observed' WHERE tenant_id=? AND connection_id=? AND external_id=?",[$tenant,$connection,$inbound['external_id']]);
            Audit::record($this->db,$actor,'provider.package.review','record='.$recordId.'; job='.$expectedJob.'; hash='.hash('sha256',$snapshot['payload']).'; reference='.$reference);
        });
    }
}
