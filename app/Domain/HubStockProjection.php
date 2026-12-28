<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AccountCredentials,Audit,Config,Database,HttpError};

/** H05 held projection and source-confirmed stock coordination. No Core inventory or financial ledger writes. */
final class HubStockProjection
{
    public function __construct(private Database $db,private HubCapabilities $hub,private HubServiceIdentity $identity){}

    private static function digest(array $data): string
    {
        return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
    }

    public function signed(array $claim,string $signature,string $grant,string $subject,string $clientVersion,string $action,array $args): array
    {
        return $this->hub->projectionSigned($claim,$signature,$grant,$subject,$clientVersion,$action,$args,
            function(array $row,array $metadata)use($action,$args,$clientVersion){
                if($action==='source-cutoff')return $this->cutoff($row);
                if($action==='source-reconcile')return $this->reconcile($row,$args['sku']);
                if(in_array($action,['source-order-list','source-order-confirm','source-order-event'],true)){
                    if(!isset($metadata['operations']['sync_stock']))throw new HttpError(403,'Kaynak stok işlem yetkisi yok.');
                    $authority=$this->authority($row,true);$orders=new HubOrderLifecycle($this->db,$this->identity);
                    return match($action){'source-order-list'=>$orders->listOrders($authority,$args),'source-order-event'=>$orders->sourceEvent($authority,$args),default=>$orders->confirm($row,$authority,$args)};
                }
                return $this->stage($row,$metadata,$clientVersion,$args);
            });
    }

    private function authority(array $context,bool $allowCutoff=false): array
    {
        $row=$this->db->one('SELECT a.* FROM hub_stock_authorities a JOIN hub_source_pool_reviews r ON r.tenant_id=a.tenant_id AND r.pool_ref=a.pool_ref AND r.binding_id=a.binding_id AND r.connection_id=a.connection_id AND r.sector_id=a.sector_id JOIN hub_connection_bindings h ON h.binding_id=a.binding_id AND h.tenant_id=a.tenant_id AND h.connection_id=a.connection_id AND h.sector_id=a.sector_id AND h.authority_pool_ref=a.pool_ref WHERE a.tenant_id=? AND a.binding_id=? AND a.connection_id=? AND a.sector_id=? AND h.active=1 FOR UPDATE',[$context['tenant_id'],$context['binding_id'],$context['connection_id'],$context['sector_id']]);
        if(!$row||(!$allowCutoff&&$this->db->one('SELECT tenant_id FROM hub_stock_cutoffs WHERE tenant_id=? AND pool_ref=? FOR SHARE',[$row['tenant_id'],$row['pool_ref']])))throw new HttpError(403,'Stok kaynağı kapalı veya yetkisiz.');
        return $row;
    }

    private function cutoff(array $context): array
    {
        $a=$this->authority($context,true);
        $this->db->execute('INSERT INTO hub_stock_cutoffs(tenant_id,pool_ref,cut_at) VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE cut_at=cut_at',[$a['tenant_id'],$a['pool_ref']]);
        Audit::record($this->db,['id'=>$context['owner_id'],'tenant_id'=>$context['tenant_id']],'hub.stock.cutoff','connection='.$context['connection_id']);
        return ['cutoff'=>true,'held_allocations_preserved'=>true];
    }

    /** Source sees the exact current hold/closure state after cutoff; never infer return of stock from timeout. */
    private function reconcile(array $context,string $sku): array
    {
        $a=$this->authority($context,true);
        $s=$this->db->one('SELECT source_version,offered_quantity FROM hub_stock_snapshots WHERE tenant_id=? AND pool_ref=? AND sku=? FOR UPDATE',[$a['tenant_id'],$a['pool_ref'],$sku]);
        if(!$s)throw new HttpError(404,'Kaynak snapshot bulunamadı.');
        $rows=$this->db->all('SELECT p.ref,p.target_connection_id,p.revision,p.quantity,p.state,v.payload_digest,v.closed_at FROM hub_stock_projections p JOIN hub_projection_versions v ON v.projection_ref=p.ref AND v.revision=p.revision WHERE p.tenant_id=? AND p.pool_ref=? AND p.sku=? ORDER BY p.target_connection_id FOR UPDATE',[$a['tenant_id'],$a['pool_ref'],$sku]);
        if(count($rows)>100)throw new HttpError(409,'Mutabakat için bölünmüş inceleme gerekli.');
        $records=[];$held=0;
        foreach($rows as $p){
            if($p['state']==='held')$held+=(int)$p['quantity'];
            elseif($p['closed_at']===null)throw new HttpError(409,'Kapanış kaydı eksik.');
            $records[]=['ref'=>$p['ref'],'target_connection_id'=>(int)$p['target_connection_id'],'revision'=>(int)$p['revision'],'quantity'=>(int)$p['quantity'],'state'=>$p['state'],'digest'=>$p['payload_digest'],'closed_at'=>$p['closed_at']];
        }
        return ['sku'=>$sku,'source_version'=>(int)$s['source_version'],'offered_quantity'=>(int)$s['offered_quantity'],'held_quantity'=>$held,'cutoff'=>$this->db->one('SELECT tenant_id FROM hub_stock_cutoffs WHERE tenant_id=? AND pool_ref=? FOR SHARE',[$a['tenant_id'],$a['pool_ref']])!==null,'records'=>$records];
    }

    private function snapshot(array $context,array $metadata,array $authority,string $sku,int $version): array
    {
        $ttl=(Config::read()??[])['hub_source_snapshot_ttl']??null;
        if(!is_int($ttl)||$ttl<1||$ttl>300)throw new HttpError(503,'Kaynak tazelik politikası yapılandırılmamış.');
        $s=$this->db->one('SELECT *,TIMESTAMPDIFF(SECOND,received_at,UTC_TIMESTAMP()) age_seconds FROM hub_stock_snapshots WHERE tenant_id=? AND pool_ref=? AND sku=? FOR UPDATE',[$context['tenant_id'],$authority['pool_ref'],$sku]);
        $floor=$this->db->one('SELECT minimum_version FROM hub_stock_recovery_floors WHERE tenant_id=? AND pool_ref=? AND sku=? FOR SHARE',[$context['tenant_id'],$authority['pool_ref'],$sku]);
        if(($floor&&$version<=(int)$floor['minimum_version'])||!$s||(int)$s['source_version']!==$version||(int)$s['age_seconds']<0||(int)$s['age_seconds']>$ttl||(int)$s['app_revision']!==(int)$context['app_revision']||(int)$s['binding_revision']!==(int)$context['binding_revision']||!hash_equals($s['policy_digest'],self::digest($metadata))||
            !isset($metadata['operations']['sync_stock'])||!in_array(HubCategoryTargets::categoryKey((int)$s['category_id']),$metadata['categories'],true)||!in_array($s['product_type'],$metadata['products'],true)||!in_array($s['country'],$metadata['countries'],true))throw new HttpError(409,'Kaynak snapshot güncel değil.');
        return $s;
    }

    private function target(array $context,array $snapshot,int $connection,string $version,array $attributes=[]): array
    {
        if($connection===(int)$context['connection_id'])throw new HttpError(403,'Kaynak hedef olamaz.');
        $metadata=$this->hub->relatedMetadata($context,$connection,$version);
        if(!in_array($snapshot['product_type'],$metadata['products'],true)||!in_array($snapshot['country'],$metadata['countries'],true))throw new HttpError(403,'Hedef ürün kapsamı yetkili değil.');
        return [$metadata,(new HubProjectionPolicy($this->db))->resolve($context,$metadata,(int)$snapshot['category_id'],$attributes)];
    }

    private function currency(string $currency): int
    {
        $currencies=(Config::read()??[])['hub_projection_currency_scales']??[];
        $scale=is_array($currencies)?($currencies[$currency]??null):null;
        if(!is_int($scale)||$scale<0||$scale>3)throw new HttpError(403,'Para birimi politikası yok.');
        return $scale;
    }

    private function totalHolds(array $snapshot): int
    {
        // Authority row and snapshot are locked before any hold mutation. Current reads defeat repeatable-read snapshots.
        $rows=$this->db->all("SELECT quantity FROM hub_stock_projections WHERE tenant_id=? AND pool_ref=? AND sku=? AND state='held' FOR UPDATE",[$snapshot['tenant_id'],$snapshot['pool_ref'],$snapshot['sku']]);
        $total=0;
        foreach($rows as $row)$total+=(int)$row['quantity'];
        return $total;
    }

    private function stage(array $context,array $metadata,string $clientVersion,array $args): array
    {
        $a=$this->authority($context);
        $s=$this->snapshot($context,$metadata,$a,$args['sku'],$args['source_version']);
        [$targetMeta,$policy]=$this->target($context,$s,$args['target_connection_id'],$clientVersion,$args['attributes']??[]);
        if($policy['variation_values']&&!isset($args['product_ref']))throw new HttpError(422,'Varyasyon için değişmez ürün kimliği gerekli.');
        $productRef=$args['product_ref']??$args['sku'];
        $variantDigest=self::digest($policy['variation_values']);
        $scale=$this->currency($args['currency']);
        $key=[$context['tenant_id'],$a['pool_ref'],$args['sku'],$args['target_connection_id']];
        $old=$this->db->one('SELECT * FROM hub_stock_projections WHERE tenant_id=? AND pool_ref=? AND sku=? AND target_connection_id=? FOR UPDATE',$key);
        $request=self::digest($args);
        $oldRevision=(int)($old['revision']??0);
        if($old){
            if((int)$old['target_app_id']!==$policy['target_app_id'])throw new HttpError(409,'Hedef kimliği değişti; mutabakat gerekli.');
            $stored=$this->version($old['ref'],$oldRevision);
            $oldPayload=json_decode($stored['payload_json'],true,32,JSON_THROW_ON_ERROR);
            if((int)$oldPayload['category_id']!==(int)$s['category_id'])throw new HttpError(409,'Merkezi kategori kimliği örtük değiştirilemez; yeniden eşleme gerekli.');
            if(hash_equals($stored['request_digest'],$request)&&$oldRevision===$args['expected_revision']+1){
                if($old['state']!=='held'||!hash_equals($stored['source_policy_digest'],self::digest($metadata))||!hash_equals($stored['target_policy_digest'],self::digest($targetMeta))||(int)$stored['target_app_revision']!==$policy['target_app_revision']||$stored['source_grant']!==$context['id'])throw new HttpError(409,'Önceki projeksiyon artık güncel değil.');
                $payload=json_decode($stored['payload_json'],true,32,JSON_THROW_ON_ERROR);
                if(!$this->db->one('SELECT projection_ref FROM hub_projection_variant_keys WHERE projection_ref=? AND tenant_id=? AND pool_ref=? AND target_connection_id=? AND product_ref=? AND variant_digest=? FOR UPDATE',[$old['ref'],$key[0],$key[1],$key[3],$productRef,$variantDigest])||$payload['policy']!==$policy||$payload['currency_scale']!==$scale||$this->totalHolds($s)>(int)$s['offered_quantity'])throw new HttpError(409,'Önceki projeksiyon artık güncel değil.');
                return ['ref'=>$old['ref'],'revision'=>$oldRevision,'digest'=>$stored['payload_digest'],'duplicate'=>true,'state'=>'held'];
            }
        }
        if($old)(new HubOrderLifecycle($this->db,$this->identity))->requireSettled($old['ref']);
        $identity=$this->db->one('SELECT projection_ref FROM hub_projection_variant_keys WHERE tenant_id=? AND pool_ref=? AND target_connection_id=? AND product_ref=? AND variant_digest=? FOR UPDATE',[$key[0],$key[1],$key[3],$productRef,$variantDigest]);
        if($identity&&(!$old||$identity['projection_ref']!==$old['ref']))throw new HttpError(409,'Ürün/varyasyon kimliği başka SKU ile eşleşiyor.');
        if($old&&$this->db->one('SELECT projection_ref FROM hub_projection_variant_keys WHERE projection_ref=? AND (product_ref<>? OR variant_digest<>?) FOR UPDATE',[$old['ref'],$productRef,$variantDigest]))throw new HttpError(409,'Ürün/varyasyon kimliği örtük değiştirilemez.');
        if($oldRevision!==$args['expected_revision']||$oldRevision>=2147483647)throw new HttpError(409,'Projeksiyon sürümü değişti.');
        $prior=$old&&$old['state']==='held'?(int)$old['quantity']:0;
        if($prior>$args['quantity'])throw new HttpError(409,'Uzak kapanış teyitsiz tahsis azaltılamaz.');
        if($this->totalHolds($s)-$prior+$args['quantity']>(int)$s['offered_quantity'])throw new HttpError(409,'Ayrılabilir kaynak stoğu yetersiz.');
        $ref=$old?$old['ref']:bin2hex(random_bytes(16));$revision=$oldRevision+1;
        $payload=['ref'=>$ref,'revision'=>$revision,'source_version'=>(int)$s['source_version'],'sku'=>$s['sku'],'product_ref'=>$productRef,'attributes'=>$args['attributes']??[],'title'=>$args['title'],'product_type'=>$s['product_type'],'country'=>$s['country'],'category_id'=>(int)$s['category_id'],'quantity'=>$args['quantity'],'price_minor'=>$args['price_minor'],'currency'=>$args['currency'],'currency_scale'=>$scale,'client_version'=>$clientVersion,'policy'=>$policy];
        $json=json_encode($payload,JSON_THROW_ON_ERROR);$digest=hash('sha256',$json);
        if($old)$this->db->execute("UPDATE hub_stock_projections SET revision=?,quantity=?,state='held' WHERE ref=?",[$revision,$args['quantity'],$ref]);
        else $this->db->execute("INSERT INTO hub_stock_projections(ref,tenant_id,pool_ref,sku,binding_id,sector_id,target_connection_id,target_app_id,revision,quantity,state) VALUES(?,?,?,?,?,?,?,?,?,?,'held')",[$ref,$key[0],$key[1],$key[2],$context['binding_id'],$context['sector_id'],$key[3],$policy['target_app_id'],$revision,$args['quantity']]);
        if(!$identity)$this->db->execute('INSERT INTO hub_projection_variant_keys(tenant_id,pool_ref,target_connection_id,product_ref,variant_digest,projection_ref) VALUES(?,?,?,?,?,?)',[$key[0],$key[1],$key[3],$productRef,$variantDigest,$ref]);
        $this->db->execute('INSERT INTO hub_projection_versions(projection_ref,revision,source_version,source_grant,app_revision,binding_revision,target_app_revision,source_policy_digest,target_policy_digest,request_digest,payload_digest,payload_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$ref,$revision,$args['source_version'],$context['id'],$context['app_revision'],$context['binding_revision'],$policy['target_app_revision'],self::digest($metadata),self::digest($targetMeta),$request,$digest,$json]);
        $config=Config::read();if(!$config)throw new \RuntimeException('Hub event configuration unavailable.');
        (new HubEventOutbox($this->db,$config,$this->identity))->enqueue((int)$policy['target_app_id'],(int)$context['tenant_id'],(int)$args['target_connection_id'],
            'stock.projection.held',['projection_ref'=>$ref,'revision'=>$revision,'sku'=>$s['sku'],'quantity'=>$args['quantity'],'payload_digest'=>$digest],
            'projection-held|'.$ref.'|'.$revision);
        Audit::record($this->db,['id'=>$context['owner_id'],'tenant_id'=>$context['tenant_id']],'hub.projection.hold','connection='.$key[3].'; revision='.$revision);
        return ['ref'=>$ref,'revision'=>$revision,'digest'=>$digest,'duplicate'=>false,'state'=>'held'];
    }

    private function version(string $ref,int $revision): array
    {
        $v=$this->db->one('SELECT * FROM hub_projection_versions WHERE projection_ref=? AND revision=? FOR UPDATE',[$ref,$revision]);
        if(!$v||!hash_equals($v['payload_digest'],hash('sha256',$v['payload_json'])))throw new HttpError(409,'Projeksiyon snapshot geçersiz.');
        return $v;
    }

    /** Direct target service assertions: independently reviewed target app, exact projection and version. */
    public function targetSigned(array $claim,string $signature,string $action,array $args): array
    {
        if(!in_array($action,['projection-fetch','projection-close','order-request','order-status','order-event'],true))throw new HttpError(403,'Hedef işlemi geçersiz.');
        $payload=json_encode(['h05.target',$action,$args],JSON_THROW_ON_ERROR);
        $result=$this->db->transaction(function()use($claim,$signature,$action,$args,$payload){
            $scope=['projection-fetch'=>'projection.fetch','projection-close'=>'projection.close','order-request'=>'order.request','order-status'=>'order.read','order-event'=>'order.read'][$action];
            $app=$this->identity->consume($claim,$signature,$scope,$payload);
            try{return $this->db->transaction(function()use($app,$action,$args,$claim){
                if(!$this->db->one('SELECT k.key_id FROM hub_service_keys k WHERE k.app_id=? AND k.key_id=? AND NOT EXISTS (SELECT 1 FROM hub_service_keys k2 WHERE k2.app_id<>k.app_id AND k2.public_key=k.public_key) FOR SHARE',[$app,$claim['key_id']]))throw new HttpError(403,'Hedef servis anahtarı başka uygulama ile paylaşılıyor.');
                $p=$this->db->one('SELECT * FROM hub_stock_projections WHERE ref=? AND target_app_id=? FOR UPDATE',[$args['ref'],$app]);
                if(!$p)throw new HttpError(403,'Projeksiyon hedefi yetkili değil.');
                if(in_array($action,['order-request','order-status','order-event'],true)){
                    $v=$this->version($p['ref'],$args['revision']);
                    if(!hash_equals($v['payload_digest'],$args['digest']))throw new HttpError(409,'Sipariş projeksiyon özeti geçersiz.');
                    return ['value'=>(new HubOrderLifecycle($this->db,$this->identity))->target($p,$v,$action,$args,fn()=>$this->fetch($p,$v))];
                }
                if((int)$p['revision']!==$args['revision'])throw new HttpError(409,'Hedef projeksiyon sürümü eski.');
                $v=$this->version($p['ref'],(int)$p['revision']);
                if(!hash_equals($v['payload_digest'],$args['digest']))throw new HttpError(409,'Hedef projeksiyon özeti geçersiz.');
                // Closure is allowed even after source cutoff or entitlement loss, but only from the bound target identity.
                if($action==='projection-close'){
                    if($p['state']==='closed')return ['value'=>['closed'=>true,'duplicate'=>true]];
                    (new HubOrderLifecycle($this->db,$this->identity))->requireSettled($p['ref']);
                    $this->db->execute("UPDATE hub_stock_projections SET state='closed' WHERE ref=?",[$p['ref']]);
                    $this->db->execute('UPDATE hub_projection_versions SET closed_at=UTC_TIMESTAMP() WHERE projection_ref=? AND revision=?',[$p['ref'],$p['revision']]);
                    $config=Config::read();if(!$config)throw new \RuntimeException('Hub event configuration unavailable.');
                    (new HubEventOutbox($this->db,$config,$this->identity))->enqueue((int)$app,(int)$p['tenant_id'],(int)$p['target_connection_id'],
                        'stock.projection.closed',['projection_ref'=>$p['ref'],'revision'=>(int)$p['revision'],'payload_digest'=>$v['payload_digest']],
                        'projection-closed|'.$p['ref'].'|'.$p['revision']);
                    Audit::record($this->db,['id'=>null,'tenant_id'=>$p['tenant_id']],'hub.projection.closed','target='.$app.'; revision='.$p['revision']);
                    return ['value'=>['closed'=>true,'duplicate'=>false]];
                }
                if($p['state']!=='held')throw new HttpError(409,'Projeksiyon kapalı.');
                return ['value'=>$this->fetch($p,$v)];
            });}catch(HttpError $e){return ['error'=>$e];}
        });
        if(isset($result['error']))throw $result['error'];
        return $result['value'];
    }

    private function requireGrant(array $projection,array $version,array $context): void
    {
        $g=$this->db->one("SELECT * FROM hub_delegations WHERE id=? AND app_id=? AND binding_id=? AND tenant_id=? AND sector_id=? AND connection_id=? AND scope_name='projection.write' AND revoked=0 AND expires_at>UTC_TIMESTAMP() FOR UPDATE",[$version['source_grant'],$context['app_id'],$projection['binding_id'],$projection['tenant_id'],$projection['sector_id'],$context['connection_id']]);
        if(!$g||(int)$g['app_revision']!==(int)$version['app_revision']||(int)$g['binding_revision']!==(int)$version['binding_revision'])throw new HttpError(403,'Kaynak delegasyonu güncel değil.');
        if($g['owner_id']!==null){
            $owner=(int)$g['owner_id'];
            if(!$this->db->one("SELECT id FROM account_identities WHERE id=? AND tenant_id=? AND role='owner' AND active=1 FOR UPDATE",[$owner,$projection['tenant_id']]))throw new HttpError(403,'Kaynak sahibi etkin değil.');
            $stamp=hash('sha256',(new AccountCredentials($this->db))->hash($owner));
            if(!is_string($g['owner_stamp'])||!hash_equals($stamp,$g['owner_stamp'])||!$this->db->one("SELECT id FROM user_sessions WHERE user_id=? AND token_hash=? AND credential_stamp=? AND revoked_at IS NULL AND last_seen>DATE_SUB(NOW(),INTERVAL 12 HOUR) AND created_at>DATE_SUB(NOW(),INTERVAL 7 DAY) FOR UPDATE",[$owner,$g['owner_session_hash'],$stamp]))throw new HttpError(403,'Kaynak oturumu geçersiz.');
        }else{
            $owner=$this->db->one('SELECT owner_subject_sha256 FROM hub_service_tenants WHERE binding_id=? AND tenant_id=? FOR UPDATE',[$projection['binding_id'],$projection['tenant_id']]);
            if(!$owner||!hash_equals($owner['owner_subject_sha256'],$g['subject_hash']))throw new HttpError(403,'Kaynak sahibi geçersiz.');
        }
    }

    private function fetch(array $p,array $v): array
    {
        $payload=json_decode($v['payload_json'],true,32,JSON_THROW_ON_ERROR);
        $c=$this->db->one('SELECT b.app_id,b.id binding_id,b.tenant_id,a.revision app_revision,b.revision binding_revision,h.sector_id,h.connection_id FROM hub_stock_authorities h JOIN hub_tenant_bindings b ON b.id=h.binding_id AND b.tenant_id=h.tenant_id JOIN hub_applications a ON a.id=b.app_id WHERE h.tenant_id=? AND h.pool_ref=? AND h.binding_id=? AND h.sector_id=? FOR UPDATE',[$p['tenant_id'],$p['pool_ref'],$p['binding_id'],$p['sector_id']]);
        if(!$c||(int)$c['app_revision']!==(int)$v['app_revision']||(int)$c['binding_revision']!==(int)$v['binding_revision'])throw new HttpError(403,'Kaynak bağlamı güncel değil.');
        $this->requireGrant($p,$v,$c);
        $a=$this->authority($c);
        $metadata=$this->hub->relatedMetadata($c,(int)$c['connection_id'],$payload['client_version']);
        $s=$this->snapshot($c,$metadata,$a,$p['sku'],(int)$v['source_version']);
        [$targetMeta,$policy]=$this->target($c,$s,(int)$p['target_connection_id'],$payload['client_version'],$payload['attributes']??[]);
        if(!isset($payload['product_ref'])||!$this->db->one('SELECT projection_ref FROM hub_projection_variant_keys WHERE projection_ref=? AND tenant_id=? AND pool_ref=? AND target_connection_id=? AND product_ref=? AND variant_digest=? FOR UPDATE',[$p['ref'],$p['tenant_id'],$p['pool_ref'],$p['target_connection_id'],$payload['product_ref'],self::digest($policy['variation_values'])])||!hash_equals($v['source_policy_digest'],self::digest($metadata))||!hash_equals($v['target_policy_digest'],self::digest($targetMeta))||$policy!==$payload['policy']||$this->currency($payload['currency'])!==$payload['currency_scale']||$this->totalHolds($s)>(int)$s['offered_quantity'])throw new HttpError(409,'Hedef projeksiyon güncel değil.');
        return ['digest'=>$v['payload_digest'],'projection'=>$payload];
    }
}
