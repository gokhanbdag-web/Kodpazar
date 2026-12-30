<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Config,Database,HttpError};
use KodPazar\Modules\HubOrderSync;

/** H05 stock coordination, not a marketplace order or ERP financial ledger.
 * Each whole order line has one immutable target identity and one ordered request/ERP receipt stream.
 * Caller must hold the projection (target) or authority (source) transaction boundary.
 */
final class HubOrderLifecycle
{
    public function __construct(private Database $db,private ?HubServiceIdentity $identity=null){}


    /** Publish the immutable H05 request to the authoritative source connection in the same transaction. */
    private function enqueueSourceRequest(array $order,array $event,array $projection,array $version): void
    {
        if(!$this->identity)throw new \LogicException('H06 service identity is required for order event delivery.');
        $binding=$this->db->one("SELECT b.app_id FROM hub_tenant_bindings b JOIN hub_binding_sectors bs ON bs.binding_id=b.id AND bs.active=1 JOIN hub_application_sectors aps ON aps.app_id=b.app_id AND aps.sector_id=bs.sector_id AND aps.active=1 JOIN hub_sector_profiles sp ON sp.id=bs.sector_id AND sp.active=1 JOIN hub_connection_bindings h ON h.binding_id=b.id AND h.tenant_id=b.tenant_id AND h.sector_id=bs.sector_id JOIN connections c ON c.tenant_id=h.tenant_id AND c.id=h.connection_id AND c.active=1 WHERE b.id=? AND b.tenant_id=? AND b.status='active' AND h.connection_id=? AND h.active=1 FOR UPDATE",
            [$projection['binding_id'],$projection['tenant_id'],$order['source_connection_id']]);
        if(!$binding)throw new HttpError(403,'H06 source order binding is not active.');
        $view=$this->view($order,$event,$projection,$version);
        $config=Config::read();if(!$config)throw new \RuntimeException('H06 signing configuration unavailable.');
        (new HubEventOutbox($this->db,$config,$this->identity))->enqueue((int)$binding['app_id'],(int)$projection['tenant_id'],(int)$order['source_connection_id'],
            'order.stock.requested',['order_id'=>$order['id'],'order_ref'=>$order['target_order_ref'],'order_revision'=>(int)$event['revision'],
                'action'=>$event['action'],'event_digest'=>$event['request_digest'],'projection_ref'=>$projection['ref'],
                'projection_revision'=>(int)$order['projection_revision'],'sku'=>$projection['sku'],'quantity'=>(int)$order['quantity'],
                'terms_digest'=>$view['terms_digest']],
            'order-request|'.$order['id'].'|'.$event['revision']);
    }

    /** Deliver the source-confirmed ERP receipt to the target connection; this is not a distributed commit. */
    private function enqueueTargetReceipt(array $order,array $event,array $projection): void
    {
        if(!$this->identity)throw new \LogicException('H06 service identity is required for order event delivery.');
        $config=Config::read();if(!$config)throw new \RuntimeException('H06 signing configuration unavailable.');
        (new HubEventOutbox($this->db,$config,$this->identity))->enqueue((int)$order['target_app_id'],(int)$projection['tenant_id'],(int)$projection['target_connection_id'],
            'order.stock.confirmed',['order_id'=>$order['id'],'order_ref'=>$order['target_order_ref'],'order_revision'=>(int)$event['revision'],
                'action'=>$event['action'],'event_digest'=>$event['request_digest'],'receipt_ref'=>$event['receipt_ref'],
                'accepted'=>(int)$event['accepted']===1,'state'=>$event['result_state'],'projection_ref'=>$projection['ref'],
                'projection_revision'=>(int)$order['projection_revision']],
            'order-confirm|'.$order['id'].'|'.$event['revision']);
    }

    /** A pending or reserved line never releases a listing allocation. */
    public function requireSettled(string $projection): void
    {
        if($this->db->one("SELECT id FROM hub_order_reservations WHERE projection_ref=? AND (pending_action IS NOT NULL OR state IN ('requested','reserved')) LIMIT 1 FOR UPDATE",[$projection]))throw new HttpError(409,'Sipariş stok mutabakatı tamamlanmadı.');
    }

    private function event(array $order,int $revision): array
    {
        $e=$this->db->one('SELECT * FROM hub_order_events WHERE order_id=? AND revision=? FOR UPDATE',[$order['id'],$revision]);
        if(!$e)throw new HttpError(409,'Sipariş olay kaydı eksik.');
        return $e;
    }

    private function view(array $order,array $event,array $projection,array $version,bool $duplicate=false): array
    {
        try{
            $payload=json_decode($version['payload_json'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($payload))throw new \RuntimeException('Invalid projection payload.');
            $terms=HubOrderSync::terms($payload);
        }catch(\RuntimeException|\JsonException $e){throw new HttpError(409,'Sipariş projeksiyon fiyat ve tarife kaydı geçersiz.');}
        if($payload['ref']!==$projection['ref']||$payload['revision']!==(int)$order['projection_revision']||$payload['sku']!==$projection['sku']||$terms['target_app_id']!==(int)$order['target_app_id']||$payload['quantity']<(int)$order['quantity'])throw new HttpError(409,'Sipariş projeksiyon bağlamı geçersiz.');
        return ['order_id'=>$order['id'],'order_ref'=>$order['target_order_ref'],'order_revision'=>(int)$event['revision'],'current_revision'=>(int)$order['order_revision'],'action'=>$event['action'],'event_digest'=>$event['request_digest'],
            'prior_state'=>$event['prior_state'],'state'=>$event['result_state']??$event['prior_state'],'created_at'=>$event['created_at'],'confirmed_at'=>$event['confirmed_at'],'pending'=>$event['confirmed_at']===null,'accepted'=>$event['accepted']===null?null:(int)$event['accepted']===1,'receipt_ref'=>$event['receipt_ref'],
            'ref'=>$projection['ref'],'revision'=>(int)$order['projection_revision'],'digest'=>$version['payload_digest'],'sku'=>$projection['sku'],'quantity'=>(int)$order['quantity'],'terms'=>$terms,'terms_digest'=>HubOrderSync::termsDigest($version['payload_digest'],$terms),'duplicate'=>$duplicate];
    }

    /** Target may retry an exact historical request; only new reserve needs live publication admission.
     * Later transitions/reads remain possible for an already-bound line after cutoff or listing closure.
     */
    public function target(array $p,array $v,string $action,array $args,callable $admit): array
    {
        $order=$this->db->one('SELECT * FROM hub_order_reservations WHERE target_app_id=? AND target_order_ref=? FOR UPDATE',[$p['target_app_id'],$args['order_ref']]);
        if($order&&($order['projection_ref']!==$p['ref']||(int)$order['projection_revision']!==$args['revision']))throw new HttpError(409,'Sipariş kimliği başka stok projeksiyonuna bağlı.');
        if(in_array($action,['order-status','order-event'],true)){
            if(!$order)throw new HttpError(404,'Sipariş stok kaydı bulunamadı.');
            return $this->view($order,$this->event($order,$action==='order-event'?$args['order_revision']:(int)$order['order_revision']),$p,$v);
        }
        $request=$args['action'];$expected=$args['order_revision'];
        if($expected>=2147483647)throw new HttpError(409,'Sipariş olay sürümü sınırı aşıldı.');
        $revision=$expected+1;$digest=hash('sha256',json_encode(['h05.order',$args],JSON_THROW_ON_ERROR));
        if($order){
            if((int)$order['quantity']!==$args['quantity'])throw new HttpError(409,'Sipariş satır miktarı değiştirilemez.');
            if($revision<=(int)$order['order_revision']){
                $old=$this->event($order,$revision);
                if(!hash_equals($old['request_digest'],$digest))throw new HttpError(409,'Sipariş olay sürümü başka talebe bağlı.');
                $view=$this->view($order,$old,$p,$v,true);$this->enqueueSourceRequest($order,$old,$p,$v);return $view;
            }
            if((int)$order['order_revision']!==$expected||$order['pending_action']!==null)throw new HttpError(409,'Önceki sipariş olayı teyit edilmedi.');
            $allowed=['reserved'=>['consume','cancel'],'consumed'=>['return']];
            if(!in_array($request,$allowed[$order['state']]??[],true))throw new HttpError(409,'Sipariş durumu bu işleme izin vermiyor.');
            $state=$order['state'];
            $this->db->execute('UPDATE hub_order_reservations SET order_revision=?,pending_action=? WHERE id=?',[$revision,$request,$order['id']]);
        }else{
            if($request!=='reserve'||$expected!==0)throw new HttpError(409,'İlk sipariş olayı rezervasyon olmalıdır.');
            if($p['state']!=='held'||(int)$p['revision']!==$args['revision'])throw new HttpError(409,'Rezervasyon için güncel açık tahsis gerekli.');
            // Includes the original source grant, authority, snapshot version/TTL, policy and current target proof.
            $admit();
            $authority=$this->db->one('SELECT connection_id FROM hub_stock_authorities WHERE tenant_id=? AND pool_ref=? AND binding_id=? AND sector_id=? FOR UPDATE',[$p['tenant_id'],$p['pool_ref'],$p['binding_id'],$p['sector_id']]);
            if(!$authority)throw new HttpError(403,'Sipariş stok kaynağı yetkili değil.');
            $used=0;
            foreach($this->db->all("SELECT quantity FROM hub_order_reservations WHERE projection_ref=? AND projection_revision=? AND (pending_action IS NOT NULL OR state IN ('requested','reserved','consumed')) FOR UPDATE",[$p['ref'],$args['revision']]) as $r)$used+=(int)$r['quantity'];
            if($used+$args['quantity']>(int)$p['quantity'])throw new HttpError(409,'Sipariş için ayrılmış stok yetersiz.');
            $id=bin2hex(random_bytes(16));$state='requested';
            $this->db->execute("INSERT INTO hub_order_reservations(id,target_app_id,target_order_ref,projection_ref,projection_revision,source_connection_id,quantity,order_revision,state,pending_action) VALUES(?,?,?,?,?,?,?,1,'requested','reserve')",[$id,$p['target_app_id'],$args['order_ref'],$p['ref'],$args['revision'],$authority['connection_id'],$args['quantity']]);
            $order=$this->db->one('SELECT * FROM hub_order_reservations WHERE id=? FOR UPDATE',[$id]);
        }
        $this->db->execute('INSERT INTO hub_order_events(order_id,revision,action,request_digest,prior_state,source_connection_id,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())',[$order['id'],$revision,$request,$digest,$state,$order['source_connection_id']]);
        Audit::record($this->db,['id'=>null,'tenant_id'=>$p['tenant_id']],'hub.order.request','order='.$order['id'].'; revision='.$revision);
        $order['order_revision']=$revision;
        $event=$this->event($order,$revision);$view=$this->view($order,$event,$p,$v);$this->enqueueSourceRequest($order,$event,$p,$v);return $view;
    }

    /** All current order lines for the exact stock authority and SKU, ordered by opaque local ID.
     * Restart pagination to discover new events on previously read IDs; no automatic acknowledgment on read.
     */
    public function listOrders(array $authority,array $args): array
    {
        $rows=$this->db->all('SELECT o.id FROM hub_order_reservations o JOIN hub_stock_projections p ON p.ref=o.projection_ref WHERE p.tenant_id=? AND p.pool_ref=? AND p.binding_id=? AND p.sector_id=? AND p.sku=? AND o.source_connection_id=? AND o.id>? ORDER BY o.id LIMIT '.($args['limit']+1).' FOR UPDATE',[$authority['tenant_id'],$authority['pool_ref'],$authority['binding_id'],$authority['sector_id'],$args['sku'],$authority['connection_id'],$args['after']]);
        $more=count($rows)>$args['limit'];if($more)array_pop($rows);
        $result=[];foreach($rows as $r){
            [$o,$p,$v]=$this->sourceOrder($authority,$r['id']);
            $result[]=$this->view($o,$this->event($o,(int)$o['order_revision']),$p,$v);
        }
        return ['orders'=>$result,'next_after'=>$more?$rows[count($rows)-1]['id']:null];
    }

    /** Read an exact historical event; receipt and terms remain available after listing closure. */
    public function sourceEvent(array $authority,array $args): array
    {
        [$o,$p,$v]=$this->sourceOrder($authority,$args['order_id']);
        return $this->view($o,$this->event($o,$args['order_revision']),$p,$v);
    }

    private function sourceOrder(array $authority,string $id): array
    {
        $o=$this->db->one('SELECT o.* FROM hub_order_reservations o JOIN hub_stock_projections p ON p.ref=o.projection_ref WHERE o.id=? AND o.source_connection_id=? AND p.tenant_id=? AND p.pool_ref=? AND p.binding_id=? AND p.sector_id=? FOR UPDATE',[$id,$authority['connection_id'],$authority['tenant_id'],$authority['pool_ref'],$authority['binding_id'],$authority['sector_id']]);
        if(!$o)throw new HttpError(403,'Sipariş stok kaynağı yetkili değil.');
        $p=$this->db->one('SELECT * FROM hub_stock_projections WHERE ref=? FOR UPDATE',[$o['projection_ref']]);
        $v=$this->db->one('SELECT * FROM hub_projection_versions WHERE projection_ref=? AND revision=? FOR UPDATE',[$o['projection_ref'],$o['projection_revision']]);
        if(!$p||!$v||!hash_equals($v['payload_digest'],hash('sha256',$v['payload_json'])))throw new HttpError(409,'Sipariş projeksiyon kaydı geçersiz.');
        return [$o,$p,$v];
    }

    /** Signed source acknowledgment after its own durable ERP transaction.
     * Source receipt is an opaque, non-reusable commit digest, not proof of a distributed transaction.
     */
    public function confirm(array $context,array $authority,array $args): array
    {
        [$o,$p,$v]=$this->sourceOrder($authority,$args['order_id']);
        $e=$this->event($o,$args['order_revision']);
        if(!hash_equals($e['request_digest'],$args['event_digest']))throw new HttpError(409,'Sipariş olay özeti uyuşmuyor.');
        if($e['confirmed_at']!==null){
            if($e['receipt_ref']!==$args['receipt_ref']||((int)$e['accepted']===1)!==$args['accepted'])throw new HttpError(409,'Sipariş teyidi değiştirilemez.');
            $view=$this->view($o,$e,$p,$v,true);$this->enqueueTargetReceipt($o,$e,$p);return $view;
        }
        if((int)$o['order_revision']!==$args['order_revision']||$o['pending_action']!==$e['action']||$o['state']!==$e['prior_state'])throw new HttpError(409,'Sipariş teyidi sırası geçersiz.');
        if($this->db->one('SELECT order_id FROM hub_order_events WHERE source_connection_id=? AND receipt_ref=? FOR UPDATE',[$authority['connection_id'],$args['receipt_ref']]))throw new HttpError(409,'ERP teyidi başka olaya bağlı.');
        $states=['reserve'=>'reserved','consume'=>'consumed','cancel'=>'cancelled','return'=>'returned'];
        $state=$args['accepted']?$states[$e['action']]:($e['action']==='reserve'?'rejected':$o['state']);
        // After terminal success or a rejected reservation, require a strictly newer authoritative stock snapshot.
        // Existing holds remain unchanged until individually signed closure. No returned quantity is inferred.
        if(($args['accepted']&&$e['action']!=='reserve')||(!$args['accepted']&&$e['action']==='reserve')){
            $key=[$p['tenant_id'],$p['pool_ref'],$p['sku']];
            $snapshot=$this->db->one('SELECT source_version FROM hub_stock_snapshots WHERE tenant_id=? AND pool_ref=? AND sku=? FOR UPDATE',$key);
            if(!$snapshot)throw new HttpError(409,'Sipariş stok snapshot eksik.');
            $this->db->execute('INSERT INTO hub_stock_recovery_floors(tenant_id,pool_ref,sku,minimum_version) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE minimum_version=GREATEST(minimum_version,VALUES(minimum_version))',[...$key,$snapshot['source_version']]);
        }
        $this->db->execute('UPDATE hub_order_events SET receipt_ref=?,accepted=?,result_state=?,confirmed_at=UTC_TIMESTAMP() WHERE order_id=? AND revision=?',[$args['receipt_ref'],(int)$args['accepted'],$state,$o['id'],$e['revision']]);
        $this->db->execute('UPDATE hub_order_reservations SET state=?,pending_action=NULL WHERE id=?',[$state,$o['id']]);
        Audit::record($this->db,['id'=>$context['owner_id'],'tenant_id'=>$p['tenant_id']],'hub.order.confirm','order='.$o['id'].'; revision='.$e['revision']);
        $event=$this->event($o,(int)$e['revision']);$view=$this->view($o,$event,$p,$v);$this->enqueueTargetReceipt($o,$event,$p);return $view;
    }
}
