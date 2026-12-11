<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError,ModuleActorRevision};
use KodPazar\Modules\Registry;

/** Reconcile a paid, unshipped partial cancellation only after confirmed refund evidence.
 * The original order is immutable; the existing return ledger owns stock and refund accounting. */
final class ProviderCancellation
{
    public function __construct(private Database $db,private Registry $registry){}

    private static function id($value): string
    {
        if(!is_string($value)||$value===''||strlen($value)>190||trim($value)!==$value||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \InvalidArgumentException('Invalid cancellation identity.');
        return $value;
    }

    public static function normalize(array $claims,array $packages,array $lines): array
    {
        if(count($claims)>100)throw new \InvalidArgumentException('Too many cancellations.');
        // A refund claim must refer to an unambiguous leaf allocation. A
        // superseded parent is historical, never an additional active unit.
        if($claims){
            $index=[];
            foreach($packages as $p){
                $id=self::id($p['id']??null);
                if(isset($index[$id])||!in_array($p['status']??null,['active','cancelled','superseded'],true))throw new \InvalidArgumentException('Invalid cancellation package lineage.');
                $index[$id]=$p;
            }
            foreach($index as $id=>$p){
                if($p['status']!=='superseded'&&empty($p['lines']))throw new \InvalidArgumentException('Cancellation package has no allocation.');
                $seen=[$id=>true];$parent=$p['parent_id']??null;
                while($parent!==null){
                    if(!is_string($parent)||isset($seen[$parent])||!isset($index[$parent])||$index[$parent]['status']!=='superseded')throw new \InvalidArgumentException('Ambiguous cancellation package lineage.');
                    $seen[$parent]=true;
                    $parent=$index[$parent]['parent_id']??null;
                }
            }
        }
        $cancelled=[];$active=[];$expected=[];
        foreach($packages as $p)foreach($p['lines'] as $line){
            if($p['status']==='cancelled')$cancelled[$p['id']][$line['sku']]=($cancelled[$p['id']][$line['sku']]??0)+$line['quantity'];
            if($p['status']==='active')$active[$line['sku']]=($active[$line['sku']]??0)+$line['quantity'];
        }
        foreach($lines as $line)$expected[$line['sku']]=($expected[$line['sku']]??0)+(int)$line['quantity'];
        $allocation=$active;
        foreach($cancelled as $items)foreach($items as $sku=>$qty)$allocation[$sku]=($allocation[$sku]??0)+$qty;
        ksort($allocation);ksort($expected);
        $out=[];$seenRefunds=[];
        foreach($claims as $claim){
            if(!is_array($claim))throw new \InvalidArgumentException('Invalid cancellation.');
            $id=self::id($claim['id']??null);$package=self::id($claim['package_id']??null);$sku=self::id($claim['sku']??null);$ref=self::id($claim['refund_reference']??null);
            $qty=filter_var($claim['quantity']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
            $amount=Money::minor($claim['refund_amount']??'');
            if(isset($out[$id])||isset($seenRefunds[$ref])||$qty===false||$amount<1||($cancelled[$package][$sku]??0)<$qty||!$active||$allocation!==$expected)throw new \InvalidArgumentException('Cancellation allocation or refund evidence invalid.');
            $cancelled[$package][$sku]-=$qty;$seenRefunds[$ref]=true;
            $out[$id]=['id'=>$id,'package_id'=>$package,'sku'=>$sku,'quantity'=>$qty,'refund_reference'=>$ref,'refund_amount'=>Money::decimal($amount)];
        }
        ksort($out,SORT_STRING);
        return array_values($out);
    }

    public function apply(array $actor,string $module,int $record,int $expectedJob,string $claimId,string $proof): int
    {
        $tenant=(int)($actor['tenant_id']??0);
        if(($actor['role']??'')!=='owner')throw new HttpError(403,'Firma sahibi yetkisi gerekli.');
        $proof=self::id($proof);$claimId=self::id($claimId);
        return $this->db->transaction(function()use($actor,$module,$record,$expectedJob,$claimId,$proof,$tenant){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $identity=(new ModuleActorRevision($this->db))->lock($tenant,(int)$actor['id']);
            if(!$identity['active']||$identity['role']!=='owner')throw new HttpError(403,'Firma sahibi etkin değil.');
            $inbound=$this->db->one("SELECT * FROM inbound_records WHERE tenant_id=? AND id=? AND kind='order' AND status='applied' FOR UPDATE",[$tenant,$record]);
            if(!$inbound)throw new HttpError(404,'Aktarılmış sipariş bulunamadı.');
            $connection=(int)$inbound['connection_id'];$order=(int)$inbound['local_id'];
            $this->registry->lockEntitlements($tenant,$module);
            (new ChannelRecords($this->db,$this->registry))->account($tenant,$module,$connection,'import_orders');
            $snapshot=$this->db->one('SELECT * FROM provider_order_snapshots WHERE tenant_id=? AND connection_id=? AND external_id=? FOR UPDATE',[$tenant,$connection,$inbound['external_id']]);
            if(!$snapshot||(int)$snapshot['job_id']!==$expectedJob)throw new HttpError(409,'Gözlem değişti; sayfayı yenileyin.');
            $data=json_decode($snapshot['payload'],true,32,JSON_THROW_ON_ERROR);$canonical=$data['canonical_order']??null;
            if(!is_array($canonical)||!empty($data['metadata_missing'])||$canonical['status']!=='paid')throw new HttpError(409,'Ödenmiş ve doğrulanmış sipariş gerekli.');
            $claims=self::normalize($data['cancellations']??[],$data['packages'],$canonical['lines']);
            $claimIndex=array_column($claims,null,'id');
            foreach($this->db->all('SELECT claim_id,claim_hash FROM provider_cancellation_resolutions WHERE tenant_id=? AND connection_id=? AND external_id=? FOR UPDATE',[$tenant,$connection,$inbound['external_id']]) as $resolved){
                $current=$claimIndex[$resolved['claim_id']]??null;
                if(!$current||!hash_equals($resolved['claim_hash'],hash('sha256',json_encode($current,JSON_THROW_ON_ERROR))))throw new HttpError(409,'Önceki iptal kanıtı değişmiş; yeni stok veya ödeme işlemi engellendi.');
            }
            $claim=$claimIndex[$claimId]??null;
            if(!$claim||!hash_equals($claim['refund_reference'],$proof))throw new HttpError(422,'İade ödeme referansı eşleşmiyor.');
            $fingerprint=hash('sha256',json_encode($claim,JSON_THROW_ON_ERROR));
            $prior=$this->db->one('SELECT claim_hash,return_id FROM provider_cancellation_resolutions WHERE tenant_id=? AND connection_id=? AND external_id=? AND claim_id=? FOR UPDATE',[$tenant,$connection,$inbound['external_id'],$claimId]);
            if($prior){
                if(!hash_equals($prior['claim_hash'],$fingerprint))throw new HttpError(409,'İptal kaydı değişmiş; yeni ödeme veya stok işlemi engellendi.');
                return (int)$prior['return_id'];
            }
            $local=$this->db->one("SELECT id FROM orders WHERE tenant_id=? AND id=? AND source=? AND external_id=? AND status='paid' FOR UPDATE",[$tenant,$order,'connection:'.$connection,$inbound['external_id']]);
            if(!$local)throw new HttpError(409,'Ödenmiş yerel sipariş eşleşmiyor.');
            (new InboundOrderStatus($this->db))->synchronize($tenant,$connection,$order,$canonical);
            $items=$this->db->all('SELECT i.id FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE i.tenant_id=? AND i.order_id=? AND v.sku=?',[$tenant,$order,$claim['sku']]);
            if(count($items)!==1)throw new HttpError(409,'İptal kalemi tek yerel SKU ile eşleşmeli.');
            $item=(int)$items[0]['id'];$coverage=new ShipmentCoverage($this->db);
            $coverage->lock($tenant,$order);
            // A delivered cancellation is reconciled against an already completed
            // provider-linked physical return. Never execute a second refund/restock.
            $existingReturn=$this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND reference=? FOR UPDATE',[$tenant,$proof]);
            if($existingReturn){
                $return=(int)$existingReturn['id'];
                $linked=$this->db->all("SELECT r.quantity,r.refund_amount,c.payload,s.delivered_quantity FROM order_returns r JOIN return_requests q ON q.tenant_id=r.tenant_id AND q.order_id=r.order_id AND q.item_id=r.item_id AND q.resolution_id=r.id AND q.status='completed' JOIN channel_records c ON c.tenant_id=q.tenant_id AND c.local_id=q.id AND c.kind='return' AND c.connection_id=? JOIN return_shipment_coverage s ON s.return_id=r.id WHERE r.tenant_id=? AND r.id=? AND r.order_id=? AND r.item_id=? FOR UPDATE",[$connection,$tenant,$return,$order,$item]);
                if(count($linked)!==1||$this->db->one('SELECT return_id FROM provider_cancellation_resolutions WHERE return_id=? FOR UPDATE',[$return]))throw new HttpError(409,'Ödeme referansı başka bir işlemde kullanılmış veya fiziksel iade eşleşmiyor.');
                $entry=$linked[0];$remote=json_decode($entry['payload'],true,32,JSON_THROW_ON_ERROR);
                if((int)$entry['quantity']!==$claim['quantity']||(int)$entry['delivered_quantity']!==$claim['quantity']||Money::minor($entry['refund_amount'])!==Money::minor($claim['refund_amount'])||
                    ($remote['order_external_id']??null)!==$inbound['external_id']||($remote['sku']??null)!==$claim['sku']||(int)($remote['quantity']??0)!==$claim['quantity']||($remote['status']??null)!=='refunded'||
                    ($remote['refund_reference']??null)!==$proof||!isset($remote['refund_amount'])||Money::minor($remote['refund_amount'])!==Money::minor($claim['refund_amount']))throw new HttpError(409,'Fiziksel iade, teslimat ve sağlayıcı ödeme kanıtı eşleşmiyor.');
                return $this->recordResolution($actor,$connection,$inbound['external_id'],$record,$claimId,$fingerprint,$return,$expectedJob);
            }
            $units=array_column($coverage->rows($tenant,$order),null,'id')[$item];
            if((int)$units['packaged']>0||(int)$units['pending_returns']>0||(int)$units['remaining']<$claim['quantity']||
                $this->db->one("SELECT id FROM shipments WHERE tenant_id=? AND order_id=? AND status NOT IN ('cancelled','rejected')",[$tenant,$order])||
                $this->db->one("SELECT order_id FROM order_operations WHERE tenant_id=? AND order_id=? AND stage IN ('shipped','delivered')",[$tenant,$order]))throw new HttpError(409,'Gönderilmiş veya açık iade içeren kalem için fiziksel iade sürecini kullanın.');
            if($this->db->one('SELECT r.id FROM order_returns r LEFT JOIN provider_cancellation_resolutions c ON c.return_id=r.id WHERE r.tenant_id=? AND r.item_id=? AND c.return_id IS NULL',[$tenant,$item]))throw new HttpError(409,'Önce mevcut iade kaydını uzlaştırın.');
            if($this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND reference=?',[$tenant,$proof]))throw new HttpError(409,'Ödeme referansı daha önce kullanılmış.');
            $return=(new OrderReturns($this->db))->record($tenant,$order,$item,$claim['quantity'],true,$proof,null,$claim['refund_amount'],(int)$actor['id']);
            return $this->recordResolution($actor,$connection,$inbound['external_id'],$record,$claimId,$fingerprint,$return,$expectedJob);
        });
    }

    private function recordResolution(array $actor,int $connection,string $external,int $record,string $claimId,string $fingerprint,int $return,int $expectedJob): int
    {
        $tenant=(int)$actor['tenant_id'];
        $this->db->execute('INSERT INTO provider_cancellation_resolutions(tenant_id,connection_id,external_id,claim_id,claim_hash,return_id,job_id) VALUES(?,?,?,?,?,?,?)',[$tenant,$connection,$external,$claimId,$fingerprint,$return,$expectedJob]);
        Audit::record($this->db,$actor,'provider.cancellation.confirm','record='.$record.'; claim_hash='.$fingerprint.'; return='.$return);
        return $return;
    }
}
