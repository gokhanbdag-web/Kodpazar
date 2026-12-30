<?php
declare(strict_types=1);
namespace KodPazar\Modules;
use KodPazar\Core\{Database,Security};
final class Worker {
    private Database $db;private array $config;private Registry $registry;
    public function __construct(Database $db,array $config){$this->db=$db;$this->config=$config;$this->registry=new Registry($db,$config);}
    /**
     * Call only while holding the worker lock. Never repeat an ambiguous remote mutation.
     */
    public function recoverStale(int $minutes = 60): int {
        return (new \KodPazar\Core\DatabaseLease($this->db))->run('worker',fn()=>$this->recoverLocked($minutes),0);
    }
    private function recoverLocked(int $minutes): int {
        if ($minutes < 1 || $minutes > 1440) throw new \InvalidArgumentException('Invalid recovery interval');
        return $this->db->transaction(function () use ($minutes) {
            $rows = $this->db->all("SELECT * FROM jobs WHERE status='running' AND claimed_at < DATE_SUB(NOW(), INTERVAL $minutes MINUTE) ORDER BY claimed_at,id LIMIT 100 FOR UPDATE");
            foreach ($rows as $job) {
                $payload = json_decode($job['payload'], true, 512, JSON_THROW_ON_ERROR);
                if (in_array($job['operation'],['publish_product','update_product','unpublish_product','republish_product'],true)) {
                    $this->db->execute("UPDATE listings SET status='review' WHERE tenant_id=? AND product_id=? AND connection_id=?", [$job['tenant_id'],$payload['product_id'],$job['connection_id']]);
                } elseif (in_array($job['operation'],\KodPazar\Domain\PartialShipments::OPERATIONS,true)) {
                    $this->db->execute("UPDATE partial_shipments SET status='review' WHERE tenant_id=? AND connection_id=? AND id=? AND status IN ('queued','submitted','pending','review')",[$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
                } elseif (in_array($job['operation'],\KodPazar\Domain\ReturnShipments::OPERATIONS,true)) {
                    $this->db->execute("UPDATE return_shipments SET status='review' WHERE tenant_id=? AND connection_id=? AND id=? AND status IN ('queued','submitted','pending','review')",[$job['tenant_id'],$job['connection_id'],$payload['record_id']]);
                } elseif (in_array($job['operation'], ['create_document','create_shipment'], true)) {
                    $table = $job['operation'] === 'create_document' ? 'documents' : 'shipments';
                    $this->db->execute("UPDATE $table SET status='review' WHERE tenant_id=? AND id=? AND connection_id=?", [$job['tenant_id'],$payload['record_id'],$job['connection_id']]);
                }
                $this->db->execute("UPDATE jobs SET status='review',error='Kesintiye uğramış işlem; uzak sonuç doğrulanmalı.' WHERE id=?", [$job['id']]);
                (new \KodPazar\Domain\NotificationEvents($this->db))->review($job);
                (new \KodPazar\Domain\TaxpayerChecks($this->db,$this->registry))->fail($job);
            }
            return count($rows);
        });
    }
    public function runOne(): bool {
        return (new \KodPazar\Core\DatabaseLease($this->db))->run('worker',fn()=>$this->runLocked(),false);
    }
    private function runLocked(): bool {
        if(\KodPazar\Core\Mode::packages($this->config))(new \KodPazar\Domain\SubscriptionLifecycle($this->db))->tick();
        $this->recoverLocked(60);
        $job=$this->db->transaction(function(){
            $sql="SELECT j.* FROM jobs j JOIN tenants t ON t.id=j.tenant_id AND t.active=1
                JOIN connections c ON c.tenant_id=j.tenant_id AND c.id=j.connection_id AND c.active=1
                JOIN modules m ON m.id=c.module_id AND m.installed=1 AND m.active=1
                JOIN tenant_modules tm ON tm.tenant_id=j.tenant_id AND tm.module_id=m.id AND tm.active=1";
            if(\KodPazar\Core\Mode::packages($this->config)){
                $sql.=" JOIN subscriptions s ON s.tenant_id=j.tenant_id AND s.status IN ('active','trial') AND (s.ends_at IS NULL OR s.ends_at>NOW())
                    JOIN plans p ON p.id=s.plan_id AND p.active=1
                    JOIN plan_modules pm ON pm.plan_id=p.id AND pm.module_id=m.id";
            }
            $after=0;$allowed=[];
            do{
                $rows=$this->db->all($sql." WHERE j.status='queued' AND j.available_at<=NOW() AND j.id>? ORDER BY j.id LIMIT 100",[$after]);
                foreach($rows as $j){
                    $after=(int)$j['id'];$tenant=(int)$j['tenant_id'];
                    $allowed[$tenant]??=array_map('intval',array_column($this->registry->connections($tenant),'id'));
                    if(!in_array((int)$j['connection_id'],$allowed[$tenant],true))continue;
                    if($this->db->execute("UPDATE jobs SET status='running',attempts=attempts+1,claimed_at=NOW() WHERE id=? AND status='queued' AND available_at<=NOW() AND attempts=?",[$j['id'],$j['attempts']])->rowCount()===1)return $j;
                }
            }while(count($rows)===100);
            return null;
        });
        if(!$job)return false;
        try {
            $tenant=(int)$job['tenant_id'];$c=$this->db->one('SELECT * FROM connections WHERE tenant_id=? AND id=? AND active=1',[$tenant,$job['connection_id']]);if(!$c)throw new \RuntimeException('Connection disabled');
            $m=$this->registry->require($tenant,$c['module_id']);$manifest=json_decode($m['manifest'],true);if(!in_array($job['operation'],$manifest['capabilities'],true))throw new \RuntimeException('Unsupported operation');
            if($this->db->one('SELECT connection_id FROM hub_connection_bindings WHERE connection_id=?',[$job['connection_id']]))throw new \RuntimeException('Hub connection requires dedicated dispatch.');
            $credentials=json_decode(Security::decrypt($c['credentials'],$this->config['key']),true,512,JSON_THROW_ON_ERROR);
            $payload=json_decode($job['payload'],true,512,JSON_THROW_ON_ERROR);
            unset($payload['_core_root'],$payload['_core_seen']);
            $payload=(new \KodPazar\Domain\DocumentExchange($this->db,$this->registry))->payload($job,$payload);
            if(in_array($job['operation'],['publish_product','sync_stock','sync_price','update_product','republish_product'],true)) {
                if(in_array($job['operation'],['sync_stock','sync_price'],true)) {
                    $listing=$this->db->one("SELECT external_id,price_override FROM listings WHERE tenant_id=? AND connection_id=? AND product_id=? AND status='published'",[$tenant,$c['id'],$payload['product_id']]);
                    if(!$listing||!$listing['external_id']) throw new \RuntimeException('Published listing missing');
                    $payload['external_id']=$listing['external_id'];
                    $payload['price_override']=$listing['price_override'];
                }
                $p=$this->db->one('SELECT * FROM products WHERE tenant_id=? AND id=?',[$tenant,$payload['product_id']]);if(!$p)throw new \RuntimeException('Product missing');
                if(in_array($job['operation'],['publish_product','update_product','republish_product'],true)){
                    if(!$p['active']||$this->db->one('SELECT product_id FROM catalog_cost_drafts WHERE tenant_id=? AND product_id=?',[$tenant,$p['id']]))throw new \RuntimeException('Product is not approved for publication.');
                    if(!(new \KodPazar\Domain\GlobalCatalogPublication($this->db))->enabled($manifest))(new \KodPazar\Domain\Attributes($this->db))->validatePublication($tenant,(int)$p['id']);
                }
                $payload['product']=$p;$payload['product']['specs']=(new \KodPazar\Domain\ProductSpecs($this->db))->read($tenant,(int)$p['id']);if(in_array($job['operation'],['publish_product','update_product','republish_product'],true))$payload['images']=(new \KodPazar\Domain\ProductImages($this->db))->forAdapter($tenant,(int)$p['id']);$payload['variants']=$this->db->all('SELECT v.*,COALESCE(SUM(GREATEST(0,CAST(i.quantity AS SIGNED)-CAST(i.reserved AS SIGNED)-CAST(COALESCE(ip.safety_stock,0) AS SIGNED))),0) available FROM variants v LEFT JOIN inventory i ON i.tenant_id=v.tenant_id AND i.variant_id=v.id LEFT JOIN inventory_policies ip ON ip.tenant_id=i.tenant_id AND ip.variant_id=i.variant_id AND ip.warehouse_id=i.warehouse_id WHERE v.tenant_id=? AND v.product_id=? GROUP BY v.id,v.tenant_id,v.product_id,v.sku,v.barcode,v.attributes,v.price',[$tenant,$p['id']]);
                $payload['product_attributes']=$this->db->all('SELECT a.id attribute_id,a.name,v.id value_id,v.name value FROM product_attribute_values p JOIN catalog_attributes a ON a.tenant_id=p.tenant_id AND a.id=p.attribute_id JOIN catalog_attribute_values v ON v.tenant_id=p.tenant_id AND v.id=p.value_id WHERE p.tenant_id=? AND p.product_id=?',[$tenant,$p['id']]);
                foreach($payload['variants'] as &$variant)$variant['attribute_values']=(new \KodPazar\Domain\Attributes($this->db))->selected($tenant,(int)$variant['id'],true);
                unset($variant);
                $payload['channel_overrides']=(new \KodPazar\Domain\ListingOperations($this->db,$this->registry))->overrides($tenant,(int)$p['id'],(int)$c['id']);
                $payload=(new \KodPazar\Domain\ChannelPolicies($this->db,$this->registry))->apply($tenant,(int)$p['id'],(int)$c['id'],$payload,$job['operation']);
                if((!empty($manifest['product_fields'])||!empty($manifest['variant_fields'])||($manifest['category_schemas']??false)||($manifest['central_catalog']??false))&&in_array($job['operation'],['publish_product','update_product','republish_product'],true))$payload=(new \KodPazar\Domain\ProviderProductFields($this->db,$this->registry))->payload($tenant,(int)$p['id'],(int)$c['id'],$manifest,$payload);
                $payload['mappings']=$this->db->all('SELECT kind,local_id,external_id FROM mappings WHERE tenant_id=? AND connection_id=?',[$tenant,$c['id']]);
                if(in_array($job['operation'],['publish_product','update_product','republish_product'],true)){
                    $central=(new \KodPazar\Domain\GlobalCatalogPublication($this->db))->snapshot($tenant,(int)$p['id'],(int)$c['id'],$manifest);
                    if($central!==null){
                        $payload['central_catalog']=$central;
                        $payload['mappings']=array_values(array_filter($payload['mappings'],static fn($m)=>in_array($m['kind'],['warehouse','carrier'],true)));
                    }
                }
                if(\KodPazar\Domain\GlobalCatalogPayload::required($job['operation'],$manifest,(new \KodPazar\Domain\GlobalCatalogPolicy($this->db))->locked()))$payload=\KodPazar\Domain\GlobalCatalogPayload::project($payload,$job['operation']);
            }
            if(in_array($job['operation'],['create_document','create_shipment','create_return_shipment','create_partial_shipment'],true)) {
                $payload['order']=$this->db->one('SELECT * FROM orders WHERE tenant_id=? AND id=?',[$tenant,$payload['order_id']]);
                $payload['seller']=(new \KodPazar\Domain\CompanyProfile($this->db))->read($tenant);
                $payload['details']=$this->db->one('SELECT * FROM order_details WHERE tenant_id=? AND order_id=?',[$tenant,$payload['order_id']]);
                $payload['items']=$this->db->all('SELECT oi.*,v.sku,p.name,d.warehouse_id,d.vat_rate,d.vat_total,COALESCE(a.discount,0) discount FROM order_items oi JOIN variants v ON v.tenant_id=oi.tenant_id AND v.id=oi.variant_id JOIN products p ON p.tenant_id=v.tenant_id AND p.id=v.product_id LEFT JOIN order_line_details d ON d.item_id=oi.id AND d.tenant_id=oi.tenant_id AND d.order_id=oi.order_id LEFT JOIN order_line_adjustments a ON a.item_id=oi.id AND a.tenant_id=oi.tenant_id AND a.order_id=oi.order_id WHERE oi.tenant_id=? AND oi.order_id=?',[$tenant,$payload['order_id']]);
            }
            $payload=(new \KodPazar\Domain\ReturnShipments($this->db,$this->registry))->payload($job,$payload);
            $payload=(new \KodPazar\Domain\PartialShipments($this->db,$this->registry))->payload($job,$payload);
            if(($manifest['public_product_images']??false)&&isset($payload['images']))$payload['images']=(new \KodPazar\Domain\ProviderProductMedia($this->db,$this->registry,$this->config['key']))->urls($tenant,(int)$c['id'],$payload['images']);
            if($manifest['provider_context']??false){
                $payload['_core_connection']=['id'=>(int)$c['id'],'webhook_url'=>ProviderContext::callback((int)$c['id'])];
                if($manifest['type']==='marketplace')$payload['_core_connection']['logistics_mappings']=(new \KodPazar\Domain\Mappings($this->db,$this->registry))->logistics($tenant,$manifest['id'],(int)$c['id']);
            }
            if(($manifest['state_version']??0)>0){
                $payload['module_state']=(new ModuleState($this->db,$this->config['key']))->read($tenant,(int)$c['id'],$manifest['state_version']);
            }
            try{
                $result=(new AuthorizedDispatch($this->db,$this->registry))->run($job,$c,$manifest,$payload,function()use($m,$job,$credentials,$payload){
                    $adapter=require PackageManager::location($m['id'],$m['version']).'/adapter.php';
                    if(!$adapter instanceof Adapter)throw new \RuntimeException('Adapter contract invalid');
                    return $adapter->execute($job['operation'],$credentials,!Actions::systemOperation($job['operation'])?ActionFiles::open($payload,$this->config['key']):$payload,$job['dedupe_key']);
                });
            }catch(DispatchDenied $e){
                $this->db->transaction(function()use($job){
                    $this->db->execute("UPDATE jobs SET status='review',error='Yetki değişti; uzak işlem başlatılmadı.' WHERE id=? AND status='running' AND attempts=?",[$job['id'],(int)$job['attempts']+1]);
                    (new \KodPazar\Domain\NotificationEvents($this->db))->review($job);
                });
                return true;
            }
            if(in_array($job['operation'],['webhook_event','domain_event'],true)&&($result['status']??null)!=='completed')throw new \RuntimeException('Webhook processing not confirmed');
            if(in_array($job['operation'],['sync_stock','sync_price'],true)&&($result['status']??null)!=='completed') {
                throw new \RuntimeException('Synchronization outcome requires confirmation');
            }
            $this->db->transaction(function()use($job,$payload,$result,$tenant,$manifest){
                $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
                if(!$this->db->one("SELECT id FROM jobs WHERE id=? AND tenant_id=? AND status='running' AND attempts=? FOR UPDATE",[$job['id'],$tenant,(int)$job['attempts']+1]))throw new \RuntimeException('Worker claim changed before result application.');
                if(array_key_exists('module_state',$result)){
                    if(($manifest['state_version']??0)<1||!is_array($result['module_state']))throw new \RuntimeException('Unexpected module state.');
                    $module=$this->db->one('SELECT version,manifest FROM modules WHERE id=? AND installed=1 FOR SHARE',[$manifest['id']]);
                    if(!$module||$module['version']!==$manifest['version']||!AuthorizedDispatch::sameManifest(json_decode($module['manifest'],true,512,JSON_THROW_ON_ERROR),$manifest))throw new \RuntimeException('Module state changed after remote dispatch; review required.');
                    (new ModuleState($this->db,$this->config['key']))->save($tenant,(int)$job['connection_id'],$manifest['state_version'],$result['module_state']);
                }
                (new MetricRegistry($this->db))->record($job,$manifest,$result);
                (new Actions($this->db,$this->registry))->record($job,$manifest,$result);
                (new ActionArtifacts($this->db,$this->registry,$this->config['key']))->record($job,$manifest,$result);
                (new \KodPazar\Domain\Inbound($this->db,$this->config,$this->registry))->stage($job,$result);
                $channelRecords=new \KodPazar\Domain\ChannelRecords($this->db,$this->registry);
                $channelRecords->stage($job,$result);$channelRecords->applyAnswer($job,$payload,$result);
                (new \KodPazar\Domain\TaxpayerChecks($this->db,$this->registry))->apply($job,$payload,$result);
                (new \KodPazar\Domain\IncomingDocuments($this->db,$this->registry))->stage($job,$result);
                (new \KodPazar\Domain\DocumentExchange($this->db,$this->registry))->apply($job,$payload,$result);
                (new \KodPazar\Domain\FulfillmentLifecycle($this->db,$this->registry))->apply($job,$payload,$result);
                (new \KodPazar\Domain\ListingOperations($this->db,$this->registry))->apply($job,$payload,$result);
                (new \KodPazar\Domain\ReturnShipments($this->db,$this->registry))->apply($job,$payload,$result);
                (new \KodPazar\Domain\PartialShipments($this->db,$this->registry))->apply($job,$payload,$result);
                if($job['operation']==='publish_product'){$state=$result['status']??'submitted';if(!in_array($state,['submitted','published','pending','rejected'],true))throw new \RuntimeException('Invalid remote status');$this->db->execute('UPDATE listings SET status=?,external_id=COALESCE(?,external_id) WHERE tenant_id=? AND product_id=? AND connection_id=?',[$state,$result['external_id']??null,$tenant,$payload['product_id'],$job['connection_id']]);}
                if(in_array($job['operation'],['create_document','create_shipment'],true)) {
                    $state=$result['status']??'submitted';if(!in_array($state,['submitted','completed','pending','rejected'],true))throw new \RuntimeException('Invalid remote status');
                    $external=$result['external_id']??null;
                    if(($external!==null&&(!is_string($external)||strlen($external)>190))||($state==='completed'&&(!is_string($external)||trim($external)==='')))throw new \RuntimeException('Confirmed fulfillment identity missing or invalid.');
                    if($job['operation']==='create_document')$this->db->execute('UPDATE documents SET status=?,external_id=? WHERE tenant_id=? AND connection_id=? AND id=?',[$state,$external,$tenant,$job['connection_id'],$payload['record_id']]);
                    else {
                        $tracking=$result['tracking_number']??null;
                        if($tracking!==null&&(!is_string($tracking)||strlen($tracking)>190))throw new \RuntimeException('Invalid tracking number.');
                        $this->db->execute('UPDATE shipments SET status=?,external_id=?,tracking_number=? WHERE tenant_id=? AND connection_id=? AND id=?',[$state,$external,$tracking,$tenant,$job['connection_id'],$payload['record_id']]);
                    }
                }
                (new \KodPazar\Domain\FulfillmentFiles($this->db,$this->registry))->record($job,$payload,$result);
                (new \KodPazar\Domain\ShippingProviderObservations($this->db,$this->registry))->record($job,$payload,$result);
                (new \KodPazar\Domain\ShippingQuotes($this->db,$this->registry))->apply($job,$result);
                (new ImportPagination($this->db))->advance($job,$result,$manifest);
                (new WebhookOrderRefresh($this->db,$this->registry))->enqueue($job,$manifest,$result);
                if(!Actions::systemOperation($job['operation'])&&isset($payload['_core_action_files']))$this->db->execute("UPDATE jobs SET payload=JSON_REMOVE(payload,'$._core_action_files') WHERE id=?",[$job['id']]);
                $this->db->execute("UPDATE jobs SET status='done',error=NULL WHERE id=?",[$job['id']]);
            });
        }catch(\Throwable $e){
            if($e instanceof SafeRetry&&(int)$job['attempts']+1<5){
                $delay=30*(2**(int)$job['attempts']);
                $this->db->execute("UPDATE jobs SET status='queued',claimed_at=NULL,available_at=DATE_ADD(NOW(),INTERVAL $delay SECOND),error='Güvenli yeniden deneme planlandı.' WHERE id=? AND status='running' AND attempts=?",[$job['id'],(int)$job['attempts']+1]);
                return true;
            }
            // Remote outcome may be unknown. Never blindly retry a financial or publishing mutation.
            $this->db->transaction(function()use($job){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$job['tenant_id']]);
            if($this->db->execute('UPDATE jobs SET status=\'review\',error=\'İşlem sonucu doğrulanmalı.\' WHERE id=? AND status=\'running\' AND attempts=?',[$job['id'],(int)$job['attempts']+1])->rowCount()!==1)return;
            (new \KodPazar\Domain\NotificationEvents($this->db))->review($job);
                (new \KodPazar\Domain\TaxpayerChecks($this->db,$this->registry))->fail($job);
            if(in_array($job['operation'],['publish_product','update_product','unpublish_product','republish_product'],true)){$p=json_decode($job['payload'],true);$this->db->execute('UPDATE listings SET status=\'review\' WHERE tenant_id=? AND product_id=? AND connection_id=?',[$job['tenant_id'],$p['product_id'],$job['connection_id']]);}
            if(in_array($job['operation'],\KodPazar\Domain\PartialShipments::OPERATIONS,true)){$p=json_decode($job['payload'],true);$this->db->execute("UPDATE partial_shipments SET status='review' WHERE tenant_id=? AND connection_id=? AND id=? AND status IN ('queued','submitted','pending','review')",[$job['tenant_id'],$job['connection_id'],$p['record_id']]);}
            if(in_array($job['operation'],\KodPazar\Domain\ReturnShipments::OPERATIONS,true)){$p=json_decode($job['payload'],true);$this->db->execute("UPDATE return_shipments SET status='review' WHERE tenant_id=? AND connection_id=? AND id=? AND status IN ('queued','submitted','pending','review')",[$job['tenant_id'],$job['connection_id'],$p['record_id']]);}
            if(in_array($job['operation'],['create_document','create_shipment'],true)){$p=json_decode($job['payload'],true);$table=$job['operation']==='create_document'?'documents':'shipments';$this->db->execute("UPDATE $table SET status='review' WHERE tenant_id=? AND id=?",[$job['tenant_id'],$p['record_id']]);}
            });
        }
        return true;
    }
}
