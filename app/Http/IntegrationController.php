<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class IntegrationController extends TenantContext
{
    public function dispatch(string $id,bool $post): void {
        $m=$this->registry->require($this->tenant,$id);$manifest=json_decode($m['manifest'],true,512,JSON_THROW_ON_ERROR);
        if(!is_array($manifest))throw new HttpError(409,'Modül bildirimi geçersiz.');
        // Older installed modules may predate optional manifest sections. Missing
        // sections grant no capabilities and expose no configurable fields/actions.
        foreach(['fields','capabilities','actions','reports','pages'] as $section){
            if(!isset($manifest[$section]))$manifest[$section]=[];
            elseif(!is_array($manifest[$section]))throw new HttpError(409,'Modül bildirimi geçersiz: '.$section);
        }
        if((new DocumentExchangeController($this->db,$this->config,$this->user,$this->menu,$this->registry))->handle($id,$post))return;
        if(!$post&&isset($_GET['action_file_job'])){
            if($this->user['role']!=='owner')throw new HttpError(403,'Firma yönetici yetkisi gerekli.');
            (new \KodPazar\Modules\ActionArtifacts($this->db,$this->registry,$this->config['key']))->download($this->tenant,$id,ApiInput::integer($_GET['action_file_job'],'job'),(string)($_GET['artifact']??''));
            return;
        }
        $mappings = new Mappings($this->db, $this->registry);
        $settings=new \KodPazar\Modules\ConnectionSettings($this->db,$this->config,$this->registry);
        $actions=new \KodPazar\Modules\Actions($this->db,$this->registry);
        $inbound=new \KodPazar\Domain\Inbound($this->db,$this->config,$this->registry);
        $inboundPolicies=new \KodPazar\Domain\InboundPolicies($this->db,$this->config,$this->registry);
        if($post&&($_POST['action']??'')==='provider-pending-revision-confirm'){
            if(($_POST['confirmed']??'')!=='1'||!is_string($_POST['reference']??null))throw new HttpError(422,'Bekleyen sipariş iptalini doğrulayın.');
            (new \KodPazar\Domain\ProviderPendingRevision($this->db,$this->registry))->apply($this->user,$id,ApiInput::integer($_POST['record_id']??null,'record_id'),ApiInput::integer($_POST['snapshot_job']??null,'snapshot_job'),$_POST['reference']);
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='provider-cancellation-custody'){
            if(($_POST['confirmed']??'')!=='1'||!is_string($_POST['claim_id']??null)||!is_string($_POST['reference']??null)||!is_string($_POST['shipment_reference']??null)||trim($_POST['shipment_reference'])==='')throw new HttpError(422,'Taşıyıcı paketi ve iptal kanıtını doğrulayın.');
            (new \KodPazar\Domain\ProviderCancellation($this->db,$this->registry))->apply($this->user,$id,ApiInput::integer($_POST['record_id']??null,'record_id'),ApiInput::integer($_POST['snapshot_job']??null,'snapshot_job'),$_POST['claim_id'],$_POST['reference'],$_POST['shipment_reference'],ApiInput::integer(($_POST['item_id']??'')===''?'0':$_POST['item_id'],'item_id',0));
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='provider-cancellation-confirm'){
            if(($_POST['confirmed']??'')!=='1'||!is_string($_POST['claim_id']??null)||!is_string($_POST['reference']??null))throw new HttpError(422,'Ödeme iadesini ve depodaki ürünü doğrulayın.');
            (new \KodPazar\Domain\ProviderCancellation($this->db,$this->registry))->apply($this->user,$id,ApiInput::integer($_POST['record_id']??null,'record_id'),ApiInput::integer($_POST['snapshot_job']??null,'snapshot_job'),$_POST['claim_id'],$_POST['reference'],null,ApiInput::integer(($_POST['item_id']??'')===''?'0':$_POST['item_id'],'item_id',0),isset($_POST['line_distribution'])&&$_POST['line_distribution']!==''?(is_string($_POST['line_distribution'])?$_POST['line_distribution']:throw new HttpError(422,'Geçersiz kalem dağılımı.')):null);
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='provider-package-review'){
            if(($_POST['confirmed']??'')!=='1')throw new HttpError(422,'Paket farkını doğrulayın.');
            (new \KodPazar\Domain\ProviderOrderSnapshot($this->db))->resolve($this->user,$this->registry,$id,ApiInput::integer($_POST['record_id']??null,'record_id'),ApiInput::integer($_POST['snapshot_job']??null,'snapshot_job'),(string)($_POST['reference']??''));
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='inbound-policy'){
            $inboundPolicies->save($this->tenant,$id,(int)$_POST['connection_id'],(string)$_POST['kind'],(string)$_POST['policy'],(int)($_POST['warehouse_id']??0),(int)$this->user['id']);
            Audit::record($this->db,$this->user,'inbound.policy',$id);View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='shipping-quote'){
            if($m['type']!=='shipping')throw new HttpError(404,'Kargo fiyat sorgusu bulunamadı.');
            (new \KodPazar\Domain\ShippingQuotes($this->db,$this->registry))->queue($this->user,$id,ApiInput::integer($_POST['connection_id']??null,'connection_id'),$_POST);
            View::redirect('integration:'.$id);
        }
        $charges=new \KodPazar\Domain\ShippingCharges($this->db,$this->registry);
        if($post&&($_POST['action']??'')==='shipping-observation-accept'){
            if($m['type']!=='shipping'||($_POST['confirmed']??'')!=='1')throw new HttpError(422,'Belgelenmiş maliyeti doğrulayın.');
            (new \KodPazar\Domain\ShippingProviderObservations($this->db,$this->registry))->accept($this->user,$id,ApiInput::integer($_POST['observation_id']??null,'observation_id'));
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='shipping-charge-revise'){
            if($m['type']!=='shipping')throw new HttpError(404,'Kargo işlemi bulunamadı.');
            if(($_POST['confirmed']??'')!=='1')throw new HttpError(422,'Revizyonu doğrulayın.');
            foreach(['record_kind','revision_action','reason'] as $field)if(!is_string($_POST[$field]??null))throw new HttpError(422,'Geçersiz revizyon.');
            $charges->revise($this->user,$id,ApiInput::integer($_POST['connection_id']??null,'connection_id'),$_POST['record_kind'],ApiInput::integer($_POST['record_id']??null,'record_id'),ApiInput::integer($_POST['revision_id']??null,'revision_id',0),$_POST['revision_action'],$_POST['reason'],$_POST);
            View::redirect('integration:'.$id);
        }
        $chargeHistory=[];
        if(!$post&&isset($_GET['charge_history'])){
            if($m['type']!=='shipping'||!is_string($_GET['charge_kind']??null))throw new HttpError(404,'Kargo işlemi bulunamadı.');
            $chargeHistory=$charges->history($this->tenant,$id,ApiInput::integer($_GET['charge_connection']??null,'charge_connection'),$_GET['charge_kind'],ApiInput::integer($_GET['charge_history'],'charge_history'));
        }
        if($post&&($_POST['action']??'')==='shipping-charge-record'){
            if($m['type']!=='shipping')throw new HttpError(404,'Kargo işlemi bulunamadı.');
            if(($_POST['confirmed']??'')!=='1')throw new HttpError(422,'Belge tutarını doğrulayın.');
            foreach(['record_kind','gross_amount','invoice_reference','billed_on'] as $field)if(!is_string($_POST[$field]??null))throw new HttpError(422,'Geçersiz maliyet kaydı.');
            $charges->record($this->user,$id,$_POST['record_kind'],ApiInput::integer($_POST['record_id']??null,'record_id'),$_POST['gross_amount'],$_POST['invoice_reference'],$_POST['billed_on']);
            View::redirect('integration:'.$id);
        }
        $tariffs=new \KodPazar\Domain\ShippingTariffs($this->db,$this->registry);
        if($post&&in_array($_POST['action']??'',['shipping-tariff-save','shipping-tariff-remove'],true)){
            if($m['type']!=='shipping')throw new HttpError(404,'Kargo işlemi bulunamadı.');
            if(!is_string($_POST['upper_desi']??null)||($_POST['action']==='shipping-tariff-save'&&!is_string($_POST['gross_price']??null)))throw new HttpError(422,'Geçersiz tarife.');
            $tariffs->change($this->user,$id,(int)($_POST['connection_id']??0),$_POST['upper_desi'],$_POST['action']==='shipping-tariff-remove'?null:$_POST['gross_price']);
            View::redirect('integration:'.$id);
        }
        $lifecycle=new \KodPazar\Domain\FulfillmentLifecycle($this->db,$this->registry);
        $files=new \KodPazar\Domain\FulfillmentFiles($this->db,$this->registry);
        $schedules=new \KodPazar\Modules\Schedules($this->db,$this->registry);
        $returnShipping=new \KodPazar\Domain\ReturnShipments($this->db,$this->registry);
        $rules=new \KodPazar\Domain\FulfillmentRules($this->db,$this->registry);
        $partial=new \KodPazar\Domain\PartialShipments($this->db,$this->registry);
        $channels=new \KodPazar\Domain\ChannelRecords($this->db,$this->registry);
        if($post&&in_array($_POST['action']??'',['channel-pull','channel-apply','channel-answer'],true)){
            if($m['type']!=='marketplace')throw new HttpError(404,'Pazaryeri işlemi bulunamadı.');
            $action=(string)$_POST['action'];
            if($action==='channel-pull')$channels->queue($this->tenant,$id,(int)$_POST['connection_id'],(string)$_POST['operation'],(string)($_POST['cursor']??''),$this->user);
            elseif($action==='channel-answer')$channels->answer($this->tenant,$id,(int)$_POST['record_id'],(string)$_POST['answer'],$this->user);
            else (new \KodPazar\Domain\ChannelRecordApply($this->db,$this->registry))->apply($this->tenant,$id,(int)$_POST['record_id'],(int)($_POST['local_id']??0),(string)($_POST['evidence']??''),(string)($_POST['snapshot_hash']??''),$this->user);
            Audit::record($this->db,$this->user,$action,$id);View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='label-archive'){
            if($m['type']!=='shipping')throw new HttpError(404,'Etiket işlemi bulunamadı.');
            (new \KodPazar\Domain\LabelArchive($files))->download($this->tenant,$id,$_POST['file_ids']??[]);return;
        }
        if($post&&($_POST['action']??'')==='partial-shipment'){
            if($m['type']!=='shipping')throw new HttpError(404,'Gönderi işlemi bulunamadı.');
            $operation=(string)$_POST['operation'];
            if($operation==='create_partial_shipment')$partial->create($this->tenant,$id,(int)$_POST['connection_id'],(int)$_POST['order_id'],$_POST['quantities']??[],(string)$_POST['desi'],(string)$_POST['weight']);
            else $partial->queue($this->tenant,$id,(int)$_POST['record_id'],$operation);
            Audit::record($this->db,$this->user,'shipment.partial',$id);View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='taxpayer-lookup'){
            (new \KodPazar\Domain\TaxpayerChecks($this->db,$this->registry))->queue($this->tenant,$id,(int)$_POST['task_id']);
            Audit::record($this->db,$this->user,'taxpayer.lookup',$id);
            View::redirect('integration:'.$id);
        }
        if($post&&in_array($_POST['action']??'',['fulfillment-rule','fulfillment-task','fulfillment-bulk'],true)){
            if(!in_array($m['type'],['shipping','invoice'],true))throw new HttpError(404,'İşlem bulunamadı.');
            $action=$_POST['action'];
            if($action==='fulfillment-task')$rules->queueTask($this->tenant,(int)$_POST['task_id'],(string)$_POST['kind'],$id);
            else{
                $connection=(int)$_POST['connection_id'];
                $accounts=array_filter($this->registry->connections($this->tenant,$m['type']),fn($a)=>$a['module_id']===$id);
                if(!in_array($connection,array_map('intval',array_column($accounts,'id')),true))throw new HttpError(404,'Bağlantı bulunamadı.');
                if($action==='fulfillment-rule')$rules->save($this->tenant,(string)$_POST['source_key'],$connection,(string)$_POST['kind'],($_POST['enabled']??'')==='1');
                else $_SESSION['fulfillment_bulk_'.$id]=$rules->bulk($this->tenant,$id,$connection,$_POST['orders']??[],(string)$_POST['kind']);
            }
            Audit::record($this->db,$this->user,$action,$id);
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='return-shipment'){
            $operation=(string)$_POST['operation'];
            if($operation==='create_return_shipment')$returnShipping->create($this->tenant,$id,(int)$_POST['connection_id'],(int)$_POST['return_request_id'],(int)$_POST['warehouse_id']);
            else $returnShipping->queue($this->tenant,$id,(int)$_POST['record_id'],$operation);
            Audit::record($this->db,$this->user,'return.shipment',$id);
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='schedule'){
            $schedules->save($this->tenant,$id,(int)$_POST['connection_id'],(string)$_POST['operation'],(int)$_POST['interval'],($_POST['enabled']??'')==='1');
            Audit::record($this->db,$this->user,'module.schedule',$id);
            View::redirect('integration:'.$id);
        }
        if(!$post&&isset($_GET['file_id'])){$files->download($this->tenant,$id,(int)$_GET['file_id']);return;}
        if($post&&($_POST['action']??'')==='job-review'){
            (new \KodPazar\Modules\JobReview($this->db,$this->registry))->resolve($this->tenant,$id,(int)$_POST['job_id'],$this->user,(string)$_POST['decision'],(string)$_POST['reference'],(string)($_POST['external_id']??''));
            $_SESSION['flash']='Mutabakat kaydedildi.';
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='fulfillment-lifecycle'){
            $lifecycle->queue($this->tenant,$id,(int)$_POST['record_id'],(string)$_POST['operation']);
            Audit::record($this->db,$this->user,'fulfillment.lifecycle',$id);
            View::redirect('integration:'.$id);
        }
        if($post&&in_array($_POST['action']??'',['inbound-pull','inbound-apply'],true)){
            if($_POST['action']==='inbound-pull')$inbound->queue($this->tenant,$id,(int)$_POST['connection_id'],(string)$_POST['kind'],(string)($_POST['cursor']??''),$this->user);
            else $inbound->apply($this->tenant,$id,(int)$_POST['record_id'],(int)($_POST['warehouse_id']??0),(int)($_POST['product_id']??0));
            Audit::record($this->db,$this->user,'inbound.'.$_POST['action'],$id);
            View::redirect('integration:'.$id);
        }
        if($post&&in_array($_POST['action']??'',['connection-update','connection-toggle','module-action'],true)){
            $connection=(int)$_POST['connection_id'];
            $action=(string)$_POST['action'];
            if($action==='connection-update')$settings->update($this->tenant,$id,$connection,(string)$_POST['name'],$_POST['fields']??[],(int)$this->user['id']);
            elseif($action==='connection-toggle')$settings->toggle($this->tenant,$id,$connection,($_POST['enabled']??'')==='1',(int)$this->user['id']);
            else $actions->queue($this->tenant,$id,$connection,(string)$_POST['operation'],$_POST['values']??[],null,$this->user,'@integration',$_FILES['action_files']??[]);
            Audit::record($this->db,$this->user,$action,$id);
            $_SESSION['flash']='İşlem kaydedildi.';
            View::redirect('integration:'.$id);
        }
        if ($post && in_array($_POST['action'] ?? '', ['mapping-save','mapping-remove'], true)) {
            $connection = (int)$_POST['connection_id'];
            if ($_POST['action'] === 'mapping-save') {
                $mappings->save($this->tenant, $id, $connection, (string)$_POST['kind'], (int)$_POST['local_id'], (string)$_POST['external_id']);
            } else {
                $mappings->remove($this->tenant, $id, $connection, (int)$_POST['mapping_id']);
            }
            Audit::record($this->db,$this->user,'mapping.'.$_POST['action'],$id);
            $_SESSION['flash']='Eşleştirme kaydedildi.';
            View::redirect('integration:'.$id);
        }
        if($post&&($_POST['action']??'')==='fulfill'){(new Fulfillment($this->db,$this->registry))->enqueue($this->tenant,$id,(int)$_POST['connection_id'],(int)$_POST['order_id'],(string)$_POST['kind']);Audit::record($this->db,$this->user,'fulfillment.queue',$id);$_SESSION['flash']='İşlem kuyruğa eklendi.';View::redirect('integration:'.$id);}
        if($post){$this->registry->addConnection($this->tenant,$id,(string)$_POST['name'],$_POST['fields']??[],(int)$this->user['id']);Audit::record($this->db,$this->user,'connection.create',$id);$_SESSION['flash']='Bağlantı bilgileri şifrelenerek kaydedildi.';View::redirect('integration:'.$id);}
        $bulkResult=$_SESSION['fulfillment_bulk_'.$id]??null;unset($_SESSION['fulfillment_bulk_'.$id]);
        $hasFulfillment=in_array($m['type'],['shipping','invoice'],true);
        $partialOrder=$m['type']==='shipping'&&in_array('create_partial_shipment',$manifest['capabilities'],true)?(int)($_GET['partial_order_id']??0):0;
        $tariffDesi='';$tariffComparison=[];$tariffBands=[];
        if($m['type']==='shipping'){
            $tariffBands=$tariffs->bands($this->tenant,$id);
            if(isset($_GET['tariff_desi'])){
                if(!is_string($_GET['tariff_desi']))throw new HttpError(422,'Geçersiz desi.');
                $tariffDesi=\KodPazar\Domain\ShippingTariffs::desi($_GET['tariff_desi']);
                $tariffComparison=$tariffs->compare($this->tenant,$tariffDesi);
            }
        }
        $this->render('integration',['centralLocked'=>(new \KodPazar\Domain\GlobalCatalogPolicy($this->db))->locked(),'connectionHealth'=>(new \KodPazar\Modules\ConnectionHealth($this->db,$this->registry))->rows($this->tenant,$id),'chargeHistory'=>$chargeHistory,'trackingEvents'=>$m['type']==='shipping'?(new \KodPazar\Domain\ShippingTrackingEvents($this->db))->rows($this->tenant,$id,$this->registry):[],'tariffSnapshots'=>$m['type']==='shipping'?(new \KodPazar\Domain\ShippingTariffSnapshots($this->db))->rows($this->tenant,$id,$this->registry):[],'shippingObservations'=>$m['type']==='shipping'?(new \KodPazar\Domain\ShippingProviderObservations($this->db,$this->registry))->rows($this->tenant,$id):[],'shippingCharges'=>$m['type']==='shipping'?$charges->rows($this->tenant,$id):[],'tariffDesi'=>$tariffDesi,'tariffComparison'=>$tariffComparison,'tariffBands'=>$tariffBands,'inboundPolicies'=>$m['type']==='marketplace'?$inboundPolicies->rows($this->tenant,$id):[],'channelRows'=>$m['type']==='marketplace'?$channels->rows($this->tenant,$id):[],'partialOrder'=>$partialOrder,'partialCandidates'=>$partialOrder?$partial->candidates($this->tenant,$partialOrder):[],'partialRows'=>$m['type']==='shipping'?$partial->rows($this->tenant,$id):[],'fulfillmentBulk'=>$bulkResult,'fulfillmentRules'=>$hasFulfillment?$rules->rows($this->tenant,$id,'fulfillment_rules'):[],'fulfillmentTasks'=>$hasFulfillment?$rules->rows($this->tenant,$id,'fulfillment_tasks'):[],'ruleSources'=>$hasFulfillment?$rules->sources($this->tenant):[],'title'=>$m['name'],'module'=>$m,'manifest'=>$manifest,'schedules'=>$schedules->rows($this->tenant,$id),'returnShippingRows'=>$m['type']==='shipping'?$returnShipping->rows($this->tenant,$id):[],'returnShippingCandidates'=>$m['type']==='shipping'?$returnShipping->candidates($this->tenant):[],'fulfillmentRows'=>$lifecycle->rows($this->tenant,$id),'fulfillmentFiles'=>in_array($m['type'],['invoice','shipping'],true)?$files->rows($this->tenant,$id):[],'inbound'=>$m['type']==='marketplace'?$inbound->rows($this->tenant,$id):[],'warehouses'=>$this->rows('warehouses'),'localProducts'=>$this->db->all("SELECT id,CONCAT(sku,' — ',name) name FROM products WHERE tenant_id=? ORDER BY sku",[$this->tenant]),'settings'=>$settings->rows($this->tenant,$id),'mappings'=>$m['type']==='marketplace'?$mappings->rows($this->tenant,$id):[],'carrierMappings'=>$m['type']==='marketplace'?$this->registry->connections($this->tenant,'shipping'):[],'attributeMappings'=>$m['type']==='marketplace'?$this->db->all('SELECT id,name FROM catalog_attributes WHERE tenant_id=? ORDER BY name',[$this->tenant]):[],'valueMappings'=>$m['type']==='marketplace'?$this->db->all("SELECT v.id,CONCAT(a.name,' / ',v.name) name FROM catalog_attribute_values v JOIN catalog_attributes a ON a.tenant_id=v.tenant_id AND a.id=v.attribute_id WHERE v.tenant_id=? ORDER BY a.name,v.name",[$this->tenant]):[],'categories'=>$this->rows('categories'),'brands'=>$this->rows('brands'),'connections'=>array_values(array_filter($this->registry->connections($this->tenant),fn($c)=>$c['module_id']===$id)),'orders'=>$this->db->all("SELECT id,external_id name FROM orders WHERE tenant_id=? AND status='paid' ORDER BY id DESC LIMIT 500",[$this->tenant]),'actionArtifacts'=>$this->db->all("SELECT a.job_id,a.name FROM module_action_artifacts a JOIN jobs j ON j.id=a.job_id JOIN connections c ON c.id=j.connection_id AND c.tenant_id=j.tenant_id WHERE j.tenant_id=? AND c.module_id=? AND c.active=1 AND j.status='done' AND a.expires_at>NOW() ORDER BY a.job_id DESC LIMIT 100",[$this->tenant,$id]),'operations'=>$this->db->all('SELECT j.id,j.operation,j.status,j.available_at,j.error,c.name account,r.result_json FROM jobs j JOIN connections c ON c.tenant_id=j.tenant_id AND c.id=j.connection_id LEFT JOIN job_results r ON r.job_id=j.id AND r.tenant_id=j.tenant_id AND r.connection_id=j.connection_id WHERE j.tenant_id=? AND c.module_id=? ORDER BY j.id DESC LIMIT 100',[$this->tenant,$id])]);
    }
}
