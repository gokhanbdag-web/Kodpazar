<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Audit;
use KodPazar\Core\Database;
use KodPazar\Core\HttpError;
use KodPazar\Domain\HubServiceIdentity;
use KodPazar\Modules\HubEventEnvelope;

/** H06 durable, app/tenant/connection-isolated pull queue. Enqueue is part of the caller's transaction. */
final class HubEventOutbox
{
    public function __construct(private Database $db,private array $config,private HubServiceIdentity $identity){}

    public function enqueue(int $app,int $tenant,int $connection,string $type,array $payload,string $dedupe): string
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('H06 outbox enqueue requires the business transaction.');
        if($app<1||$tenant<1||$connection<1||!preg_match('/\A[a-z][a-z0-9._-]{1,99}\z/D',$type)||$dedupe===''||strlen($dedupe)>190)
            throw new \InvalidArgumentException('Invalid H06 event identity.');
        $fields=match($type){
            'stock.projection.held'=>['projection_ref','revision','sku','quantity','payload_digest'],
            'stock.projection.closed'=>['projection_ref','revision','payload_digest'],
            'order.stock.requested'=>['order_id','order_ref','order_revision','action','event_digest','projection_ref','projection_revision','sku','quantity','terms_digest'],
            'order.stock.confirmed'=>['order_id','order_ref','order_revision','action','event_digest','receipt_ref','accepted','state','projection_ref','projection_revision'],
            default=>throw new \InvalidArgumentException('Unsupported H06 event type.')
        };
        if(array_keys($payload)!==$fields)throw new \InvalidArgumentException('H06 event payload fields are not canonical.');
        foreach(['projection_ref','order_id'] as $field)if(isset($payload[$field])&&(!is_string($payload[$field])||!preg_match('/\A[a-f0-9]{32}\z/D',$payload[$field])))throw new \InvalidArgumentException('Invalid H06 reference.');
        foreach(['payload_digest','event_digest','terms_digest','receipt_ref'] as $field)if(isset($payload[$field])&&(!is_string($payload[$field])||!preg_match('/\A[a-f0-9]{64}\z/D',$payload[$field])))throw new \InvalidArgumentException('Invalid H06 digest.');
        foreach(['revision','projection_revision','order_revision'] as $field)if(isset($payload[$field])&&(!is_int($payload[$field])||$payload[$field]<1))throw new \InvalidArgumentException('Invalid H06 revision.');
        if(isset($payload['order_ref'])&&(!is_string($payload['order_ref'])||!preg_match('/\A[a-f0-9]{64}\z/D',$payload['order_ref'])))throw new \InvalidArgumentException('Invalid H06 external order reference.');
        if(isset($payload['sku'])&&(!is_string($payload['sku'])||!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._:-]{0,189}\z/D',$payload['sku'])))throw new \InvalidArgumentException('Invalid H06 SKU.');
        if(isset($payload['quantity'])&&(!is_int($payload['quantity'])||$payload['quantity']<1))throw new \InvalidArgumentException('Invalid H06 quantity.');
        if(isset($payload['action'])&&!in_array($payload['action'],['reserve','consume','cancel','return'],true))throw new \InvalidArgumentException('Invalid H06 order action.');
        if(isset($payload['accepted'])&&!is_bool($payload['accepted']))throw new \InvalidArgumentException('Invalid H06 order receipt.');
        if(isset($payload['state'])&&!in_array($payload['state'],['reserved','consumed','cancelled','returned','rejected'],true))throw new \InvalidArgumentException('Invalid H06 order state.');
        $allowQuarantined=in_array($type,['stock.projection.closed','order.stock.confirmed'],true);
        $authorized=$type==='order.stock.requested'
            ?$this->activeBinding($app,$tenant,$connection)
            :$this->activeProjectionTarget($app,$tenant,$connection,$payload,true,$allowQuarantined,$type==='stock.projection.closed');
        if(!$authorized)throw new HttpError(403,'H06 event target is not an active authorized H05 binding.');
        $payloadJson=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(strlen($payloadJson)>65536)throw new \InvalidArgumentException('H06 event payload too large.');
        $dedupeKey=hash('sha256',$dedupe);
        $this->db->execute('INSERT IGNORE INTO hub_event_tenant_fairness(app_id,tenant_id,last_served_at) VALUES(?,?,UTC_TIMESTAMP(6))',[$app,$tenant]);
        $this->db->execute("INSERT IGNORE INTO hub_event_streams(app_id,tenant_id,connection_id,stream_name,created_at,updated_at) VALUES(?,?,?,'default',UTC_TIMESTAMP(),UTC_TIMESTAMP())",[$app,$tenant,$connection]);
        $stream=$this->db->one("SELECT * FROM hub_event_streams WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default' FOR UPDATE",[$app,$tenant,$connection]);
        if(!$stream||(int)$stream['paused']!==0)throw new HttpError(409,'H06 event stream is paused for reconciliation.');
        $existing=$this->db->one("SELECT event_id,payload_digest,event_type FROM hub_event_outbox WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default' AND dedupe_key=? FOR UPDATE",[$app,$tenant,$connection,$dedupeKey]);
        $digest=hash('sha256',$payloadJson);
        if($existing){
            if($existing['event_type']!==$type||!hash_equals($existing['payload_digest'],$digest))throw new HttpError(409,'H06 idempotency key reused with different event content.');
            return $existing['event_id'];
        }
        $eventId=bin2hex(random_bytes(16));$sequence=(int)$stream['next_sequence'];
        if($sequence<1||$sequence>=PHP_INT_MAX)throw new \RuntimeException('H06 event sequence exhausted.');
        $event=['version'=>1,'event_id'=>$eventId,'app_id'=>$app,'tenant_id'=>$tenant,'connection_id'=>$connection,
            'stream_name'=>'default','sequence'=>$sequence,'event_type'=>$type,'occurred_at'=>gmdate('Y-m-d H:i:s'),'payload'=>$payload];
        $signed=HubEventEnvelope::create($this->config,$event);
        $this->db->execute("INSERT INTO hub_event_outbox(event_id,app_id,tenant_id,connection_id,stream_name,sequence,dedupe_key,event_type,payload_json,payload_digest,signature,signing_key_id,status,attempts,available_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,'queued',0,UTC_TIMESTAMP(),?)",
            [$eventId,$app,$tenant,$connection,'default',$sequence,$dedupeKey,$type,$payloadJson,$signed['event']['payload_digest'],base64_decode($signed['signature'],true),$signed['key_id'],$event['occurred_at']]);
        $this->db->execute("UPDATE hub_event_streams SET next_sequence=next_sequence+1,updated_at=UTC_TIMESTAMP() WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default'",[$app,$tenant,$connection]);
        return $eventId;
    }

    /** One stream turn per poll gives other tenants/connections a chance before a busy stream drains. */
    public function signed(array $claim,string $signature,string $action,array $args): array
    {
        if(!in_array($action,['events-pull','events-ack'],true))throw new HttpError(403,'H06 event operation denied.');
        $operation=$action==='events-pull'?'events.pull':'events.ack';
        $payload=json_encode(['h06.events.v1',$action,$args],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        return $this->db->transaction(function()use($claim,$signature,$operation,$action,$args,$payload){
            $app=$this->identity->consume($claim,$signature,$operation,$payload);
            return $action==='events-pull'?$this->pullOne($app):$this->acknowledge($app,$args);
        });
    }

    private function pullOne(int $app): array
    {
        $fairness=$this->db->one("SELECT f.tenant_id FROM hub_event_tenant_fairness f WHERE f.app_id=? AND EXISTS (
            SELECT 1 FROM hub_event_streams s JOIN hub_event_outbox o ON o.app_id=s.app_id AND o.tenant_id=s.tenant_id
                AND o.connection_id=s.connection_id AND o.stream_name=s.stream_name AND o.sequence=s.acknowledged_sequence+1
            WHERE s.app_id=f.app_id AND s.tenant_id=f.tenant_id AND s.paused=0 AND o.available_at<=UTC_TIMESTAMP()
                AND (o.status='queued' OR (o.status='leased' AND o.lease_until<=UTC_TIMESTAMP()))
        ) ORDER BY f.last_served_at,f.tenant_id LIMIT 1 FOR UPDATE SKIP LOCKED",[$app]);
        if(!$fairness)return ['event'=>null];
        $stream=$this->db->one("SELECT s.* FROM hub_event_streams s WHERE s.app_id=? AND s.tenant_id=? AND s.paused=0 AND EXISTS (
            SELECT 1 FROM hub_event_outbox o WHERE o.app_id=s.app_id AND o.tenant_id=s.tenant_id AND o.connection_id=s.connection_id
                AND o.stream_name=s.stream_name AND o.sequence=s.acknowledged_sequence+1 AND o.available_at<=UTC_TIMESTAMP()
                AND (o.status='queued' OR (o.status='leased' AND o.lease_until<=UTC_TIMESTAMP()))
        ) ORDER BY (s.last_served_at IS NOT NULL),s.last_served_at,s.connection_id,s.stream_name LIMIT 1 FOR UPDATE",[$app,$fairness['tenant_id']]);
        if(!$stream)return ['event'=>null];
        $event=$this->db->one("SELECT *, (lease_until>UTC_TIMESTAMP()) AS lease_active FROM hub_event_outbox WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name=? AND sequence=? FOR UPDATE",
            [$app,$stream['tenant_id'],$stream['connection_id'],$stream['stream_name'],(int)$stream['acknowledged_sequence']+1]);
        if(!$event||!in_array($event['status'],['queued','leased'],true)||($event['status']==='leased'&&(int)$event['lease_active']===1))return ['event'=>null];
        $eventPayload=json_decode($event['payload_json'],true,64,JSON_THROW_ON_ERROR);
        if(!$this->eventTargetAuthorized($app,(int)$event['tenant_id'],(int)$event['connection_id'],$event['event_type'],$eventPayload,false))
            throw new HttpError(403,'H06 event stream target is no longer authorized.');
        if((int)$event['attempts']>=10){
            $this->db->execute("UPDATE hub_event_outbox SET status='review',lease_token=NULL,lease_until=NULL,last_error='Delivery retry limit reached.' WHERE event_id=?",[$event['event_id']]);
            return ['event'=>null];
        }
        $lease=bin2hex(random_bytes(16));
        $this->db->execute("UPDATE hub_event_outbox SET status='leased',attempts=attempts+1,lease_token=?,lease_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND),last_error=NULL WHERE event_id=?",[$lease,$event['event_id']]);
        $this->db->execute("UPDATE hub_event_streams SET last_served_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name=?",
            [$app,$stream['tenant_id'],$stream['connection_id'],$stream['stream_name']]);
        $this->db->execute('UPDATE hub_event_tenant_fairness SET last_served_at=UTC_TIMESTAMP(6) WHERE app_id=? AND tenant_id=?',[$app,$stream['tenant_id']]);
        $payload=json_decode($event['payload_json'],true,64,JSON_THROW_ON_ERROR);
        $envelope=['version'=>1,'event_id'=>$event['event_id'],'app_id'=>$app,'tenant_id'=>(int)$event['tenant_id'],
            'connection_id'=>(int)$event['connection_id'],'stream_name'=>$event['stream_name'],'sequence'=>(int)$event['sequence'],
            'event_type'=>$event['event_type'],'occurred_at'=>$event['created_at'],'payload'=>$payload,'payload_digest'=>$event['payload_digest']];
        $publicKey=base64_encode(HubEventEnvelope::publicKey($this->config));
        $eventSignature=base64_encode($event['signature']);
        if(!hash_equals($event['signing_key_id'],HubEventEnvelope::keyId($this->config))||
            !HubEventEnvelope::verify($envelope,$eventSignature,$publicKey))throw new \RuntimeException('Stored H06 event signature or digest mismatch.');
        return ['event'=>$envelope,'signature'=>$eventSignature,'key_id'=>$event['signing_key_id'],
            'public_key'=>$publicKey,'lease_token'=>$lease,'attempt'=>(int)$event['attempts']+1];
    }

    private function acknowledge(int $app,array $args): array
    {
        $identity=$this->db->one('SELECT tenant_id,connection_id,stream_name,event_type,payload_json FROM hub_event_outbox WHERE app_id=? AND event_id=?',[$app,$args['event_id']]);
        if(!$identity)throw new HttpError(404,'H06 event not found.');
        $identityPayload=json_decode($identity['payload_json'],true,64,JSON_THROW_ON_ERROR);
        if(!$this->eventTargetAuthorized($app,(int)$identity['tenant_id'],(int)$identity['connection_id'],$identity['event_type'],$identityPayload,true))
            throw new HttpError(403,'H06 event acknowledgment target is no longer authorized.');
        $this->db->one('SELECT * FROM hub_event_streams WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name=? FOR UPDATE',[$app,$identity['tenant_id'],$identity['connection_id'],$identity['stream_name']]);
        $event=$this->db->one('SELECT *, (lease_until>UTC_TIMESTAMP()) AS lease_active FROM hub_event_outbox WHERE app_id=? AND event_id=? FOR UPDATE',[$app,$args['event_id']]);
        if(!$event)throw new HttpError(404,'H06 event not found.');
        if(!hash_equals($event['payload_digest'],$args['payload_digest'])||(int)$event['sequence']!==$args['sequence'])
            throw new HttpError(409,'H06 event receipt does not match the immutable event.');
        $prior=$this->db->one('SELECT payload_digest,sequence FROM hub_event_inbox WHERE app_id=? AND event_id=? FOR UPDATE',[$app,$args['event_id']]);
        if($prior){
            if(!hash_equals($prior['payload_digest'],$args['payload_digest'])||(int)$prior['sequence']!==$args['sequence'])throw new HttpError(409,'Conflicting H06 inbox receipt.');
            return ['acknowledged'=>true,'duplicate'=>true];
        }
        if($event['status']!=='leased'||!is_string($event['lease_token'])||(int)$event['lease_active']!==1||!hash_equals($event['lease_token'],$args['lease_token']))
            throw new HttpError(409,'H06 delivery lease is stale or invalid.');
        $stream=$this->db->one('SELECT * FROM hub_event_streams WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name=? FOR UPDATE',
            [$app,$event['tenant_id'],$event['connection_id'],$event['stream_name']]);
        if(!$stream||(int)$stream['acknowledged_sequence']+1!==(int)$event['sequence'])throw new HttpError(409,'H06 out-of-order acknowledgment denied.');
        $this->db->execute("INSERT INTO hub_event_inbox(app_id,event_id,payload_digest,sequence,outcome,received_at) VALUES(?,?,?,?,'acknowledged',UTC_TIMESTAMP())",
            [$app,$event['event_id'],$event['payload_digest'],$event['sequence']]);
        $updated=$this->db->execute("UPDATE hub_event_outbox SET status='acked',lease_token=NULL,lease_until=NULL,acked_at=UTC_TIMESTAMP(),last_error=NULL WHERE event_id=? AND status='leased' AND lease_token=? AND lease_until>UTC_TIMESTAMP()",[$event['event_id'],$args['lease_token']]);
        if($updated->rowCount()!==1)throw new HttpError(409,'H06 delivery lease expired before acknowledgment commit.');
        $this->db->execute('UPDATE hub_event_streams SET acknowledged_sequence=?,updated_at=UTC_TIMESTAMP() WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name=?',
            [$event['sequence'],$app,$event['tenant_id'],$event['connection_id'],$event['stream_name']]);
        return ['acknowledged'=>true,'duplicate'=>false];
    }

    /** Expired leases are replayed only with the same immutable event ID and signature. */
    public function recoverExpired(int $limit=100): int
    {
        if($limit<1||$limit>1000)throw new \InvalidArgumentException('Invalid H06 recovery limit.');
        return $this->db->transaction(function()use($limit){
            $rows=$this->db->all("SELECT event_id,attempts FROM hub_event_outbox WHERE status='leased' AND lease_until<=UTC_TIMESTAMP() ORDER BY lease_until,event_id LIMIT $limit FOR UPDATE");
            foreach($rows as $row){
                $attempts=(int)$row['attempts'];
                if($attempts>=10){
                    $this->db->execute("UPDATE hub_event_outbox SET status='review',lease_token=NULL,lease_until=NULL,last_error='Delivery retry limit reached.' WHERE event_id=?",[$row['event_id']]);
                    continue;
                }
                $delay=min(900,30*(2**max(0,$attempts-1))+random_int(0,10));
                $this->db->execute("UPDATE hub_event_outbox SET status='queued',lease_token=NULL,lease_until=NULL,available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND),last_error='Lease expired; immutable event scheduled for retry.' WHERE event_id=?",[$delay,$row['event_id']]);
            }
            return count($rows);
        });
    }

    private function activeBinding(int $app,int $tenant,int $connection,bool $lock=true): bool
    {
        $suffix=$lock?' FOR UPDATE':'';
        if($this->db->one("SELECT a.id FROM hub_applications a JOIN hub_tenant_bindings b ON b.app_id=a.id AND b.tenant_id=? AND b.status='active' JOIN hub_binding_sectors bs ON bs.binding_id=b.id AND bs.active=1 JOIN hub_application_sectors aps ON aps.app_id=a.id AND aps.sector_id=bs.sector_id AND aps.active=1 JOIN hub_sector_profiles sp ON sp.id=bs.sector_id AND sp.active=1 JOIN hub_connection_bindings h ON h.binding_id=b.id AND h.tenant_id=b.tenant_id AND h.sector_id=bs.sector_id AND h.connection_id=? AND h.active=1 JOIN connections c ON c.tenant_id=h.tenant_id AND c.id=h.connection_id AND c.active=1 WHERE a.id=? AND a.status='active'".$suffix,[$tenant,$connection,$app])!==null)return true;
        return $this->db->one("SELECT p.ref FROM hub_stock_projections p
            JOIN hub_projection_targets t ON t.target_app_id=p.target_app_id AND t.active=1
            JOIN hub_applications a ON a.id=p.target_app_id AND a.status='active'
            JOIN hub_application_sectors aps ON aps.app_id=p.target_app_id AND aps.sector_id=p.sector_id AND aps.active=1
            JOIN hub_sector_profiles sp ON sp.id=p.sector_id AND sp.active=1
            JOIN connections c ON c.tenant_id=p.tenant_id AND c.id=p.target_connection_id AND c.active=1
            WHERE p.target_app_id=? AND p.tenant_id=? AND p.target_connection_id=?".$suffix,[$app,$tenant,$connection])!==null;
    }

    private function activeProjectionTarget(int $app,int $tenant,int $connection,array $payload,bool $lock=true,bool $allowQuarantined=false,bool $requireClosed=false): bool
    {
        $projection=$payload['projection_ref']??null;
        if(!is_string($projection)||!preg_match('/\\A[a-f0-9]{32}\\z/D',$projection))return false;
        $targetState=$allowQuarantined?"(t.active=1 OR EXISTS (SELECT 1 FROM hub_target_recovery_state r WHERE r.target_app_id=t.target_app_id AND r.state IN ('prepared','quarantined')))":"t.active=1";
        $connectionState=$allowQuarantined?'1=1':"c.active=1";
        $sql="SELECT p.ref FROM hub_stock_projections p JOIN hub_projection_targets t ON t.target_app_id=p.target_app_id AND ".$targetState."
            JOIN hub_applications a ON a.id=p.target_app_id AND a.status='active'
            JOIN hub_application_sectors aps ON aps.app_id=p.target_app_id AND aps.sector_id=p.sector_id AND aps.active=1
            JOIN hub_sector_profiles sp ON sp.id=p.sector_id AND sp.active=1
            JOIN connections c ON c.tenant_id=p.tenant_id AND c.id=p.target_connection_id AND ".$connectionState."
            WHERE p.ref=? AND p.target_app_id=? AND p.tenant_id=? AND p.target_connection_id=?";
        $args=[$projection,$app,$tenant,$connection];
        if($requireClosed)$sql.=" AND p.state='closed'";
        if(($payload['projection_revision']??null)!==null){
            $sql.=" AND EXISTS (SELECT 1 FROM hub_projection_versions v WHERE v.projection_ref=p.ref AND v.revision=?) AND EXISTS (SELECT 1 FROM hub_order_reservations o WHERE o.id=? AND o.projection_ref=p.ref AND o.target_app_id=p.target_app_id AND o.projection_revision=? AND o.order_revision=?)";
            array_push($args,(int)$payload['projection_revision'],$payload['order_id']??'',(int)$payload['projection_revision'],(int)($payload['order_revision']??0));
        }else{
            $sql.=" AND p.revision=? AND EXISTS (SELECT 1 FROM hub_projection_versions v WHERE v.projection_ref=p.ref AND v.revision=p.revision AND v.payload_digest=?)";
            array_push($args,(int)($payload['revision']??0),$payload['payload_digest']??'');
        }
        if($lock)$sql.=' FOR UPDATE';
        return $this->db->one($sql,$args)!==null;
    }

    private function eventTargetAuthorized(int $app,int $tenant,int $connection,string $type,array $payload,bool $lock): bool
    {
        if($type==='order.stock.requested')return $this->activeBinding($app,$tenant,$connection,$lock);
        return in_array($type,['stock.projection.held','stock.projection.closed','order.stock.confirmed'],true)
            &&$this->activeProjectionTarget($app,$tenant,$connection,$payload,$lock);
    }

    /** Replay is an explicit operator action and only permits the next immutable event. */
    public function replay(string $eventId,bool $confirmed): void
    {
        if(!$confirmed||!preg_match('/\A[a-f0-9]{32}\z/D',$eventId))throw new \InvalidArgumentException('Explicit H06 replay confirmation and event ID required.');
        $this->db->transaction(function()use($eventId){
            $row=$this->db->one('SELECT app_id,tenant_id,connection_id,stream_name FROM hub_event_outbox WHERE event_id=?',[$eventId]);
            if(!$row)throw new HttpError(404,'H06 event not found.');
            $app=(int)$row['app_id'];$tenant=(int)$row['tenant_id'];$connection=(int)$row['connection_id'];
            if(!$this->activeBinding($app,$tenant,$connection))throw new HttpError(403,'H06 event binding is not active.');
            $stream=$this->db->one('SELECT * FROM hub_event_streams WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name=? FOR UPDATE',[$app,$tenant,$connection,$row['stream_name']]);
            $event=$this->db->one('SELECT * FROM hub_event_outbox WHERE event_id=? FOR UPDATE',[$eventId]);
            if(!$stream||!$event||$event['status']!=='review'||(int)$event['sequence']!==(int)$stream['acknowledged_sequence']+1)
                throw new HttpError(409,'H06 event is not the next reviewed event.');
            $payload=json_decode($event['payload_json'],true,64,JSON_THROW_ON_ERROR);
            $envelope=['version'=>1,'event_id'=>$event['event_id'],'app_id'=>$app,'tenant_id'=>$tenant,'connection_id'=>$connection,
                'stream_name'=>$event['stream_name'],'sequence'=>(int)$event['sequence'],'event_type'=>$event['event_type'],
                'occurred_at'=>$event['created_at'],'payload'=>$payload,'payload_digest'=>$event['payload_digest']];
            $publicKey=base64_encode(HubEventEnvelope::publicKey($this->config));
            if(!hash_equals($event['signing_key_id'],HubEventEnvelope::keyId($this->config))||
                !HubEventEnvelope::verify($envelope,base64_encode($event['signature']),$publicKey))
                throw new HttpError(409,'H06 event signature cannot be revalidated; replay denied.');
            $previous=(int)$event['attempts'];
            $this->db->execute("UPDATE hub_event_outbox SET status='queued',attempts=0,available_at=UTC_TIMESTAMP(),lease_token=NULL,lease_until=NULL,last_error=? WHERE event_id=?",
                ['Operator-approved replay; previous attempts='.$previous,$eventId]);
            Audit::record($this->db,['id'=>null,'tenant_id'=>$tenant],'hub.event.replay','event='.$eventId.'; previous_attempts='.$previous);
        });
    }

    public function pauseStream(int $app,int $tenant,int $connection,bool $confirmed): void
    {
        if(!$confirmed||$app<1||$tenant<1||$connection<1)throw new \InvalidArgumentException('Explicit H06 pause confirmation and valid scope required.');
        $this->db->transaction(function()use($app,$tenant,$connection){
            if(!$this->activeBinding($app,$tenant,$connection))throw new HttpError(403,'H06 event binding is not active.');
            $stream=$this->db->one("SELECT * FROM hub_event_streams WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default' FOR UPDATE",[$app,$tenant,$connection]);
            if(!$stream)throw new HttpError(404,'H06 event stream not found.');
            $this->db->execute("UPDATE hub_event_streams SET paused=1,updated_at=UTC_TIMESTAMP() WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default'",[$app,$tenant,$connection]);
            Audit::record($this->db,['id'=>null,'tenant_id'=>$tenant],'hub.event.pause','app='.$app.'; connection='.$connection);
        });
    }

    public function resumeStream(int $app,int $tenant,int $connection,bool $confirmed): void
    {
        if(!$confirmed||$app<1||$tenant<1||$connection<1)throw new \InvalidArgumentException('Explicit H06 resume confirmation and valid scope required.');
        $this->db->transaction(function()use($app,$tenant,$connection){
            if(!$this->activeBinding($app,$tenant,$connection))throw new HttpError(403,'H06 event binding is not active.');
            $stream=$this->db->one("SELECT * FROM hub_event_streams WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default' FOR UPDATE",[$app,$tenant,$connection]);
            if(!$stream)throw new HttpError(404,'H06 event stream not found.');
            $review=$this->db->one("SELECT event_id FROM hub_event_outbox WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default' AND status='review' LIMIT 1 FOR UPDATE",[$app,$tenant,$connection]);
            if($review)throw new HttpError(409,'H06 review events must be reconciled before stream resume.');
            $this->db->execute("UPDATE hub_event_streams SET paused=0,updated_at=UTC_TIMESTAMP() WHERE app_id=? AND tenant_id=? AND connection_id=? AND stream_name='default'",[$app,$tenant,$connection]);
            Audit::record($this->db,['id'=>null,'tenant_id'=>$tenant],'hub.event.resume','app='.$app.'; connection='.$connection);
        });
    }

}
