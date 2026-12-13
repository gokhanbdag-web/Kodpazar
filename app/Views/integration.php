<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?php [$typeIcon,$typeLabel,$typeDescription]=\KodPazar\Http\WorkspacePresentation::moduleType($module['type']);?>
<?=\KodPazar\Http\WorkspacePresentation::intro($typeIcon,$typeLabel,$module['name'],$typeDescription,['#integration-connections'=>'Bağlantılar','#integration-operations'=>'İşlem geçmişi','#integration-create'=>'+ Yeni bağlantı'])?>
<div class="row g-3 mb-4" data-integration-overview data-integration-type="<?=V::e($module['type'])?>">
    <div class="col-6 col-lg-4"><section class="panel workspace-metric metric"><div class="metric-label">Kayıtlı bağlantı</div><strong><?=count($settings)?></strong></section></div>
    <div class="col-6 col-lg-4"><section class="panel workspace-metric metric"><div class="metric-label">Etkin bağlantı</div><strong><?=count(array_filter($settings,static fn($account)=>(bool)$account['active']))?></strong></section></div>
    <div class="col-12 col-lg-4"><section class="panel workspace-metric metric"><div class="metric-label">Görüntülenen işlem</div><strong><?=count($operations)?></strong></section></div>
</div>
<?php require __DIR__.'/connection_settings.php';?>
<section class="panel mt-4 mb-4" id="integration-create" data-workspace-create><h2>Yeni bağlantı</h2><p class="small text-secondary">Sağlayıcı tarafından verilen bağlantı bilgilerini kaydedin. Bağlantı kaydı tek başına sağlayıcı doğrulaması değildir.</p><form method="post"><?=V::csrf()?><?=V::field('name','Hesap adı')?><?php foreach($manifest['fields'] as $key=>$field):?><div class="mb-3"><label class="form-label" for="field-<?=V::e($key)?>"><?=V::e($field['label'])?></label><input class="form-control" id="field-<?=V::e($key)?>" name="fields[<?=V::e($key)?>]" type="<?=($field['secret']??true)?'password':'text'?>" <?=($field['required']??true)?'required':''?>></div><?php endforeach;?><button class="btn btn-primary">Bağlantı bilgilerini kaydet</button></form></section>
<?php $cap=$module['type']==='invoice'?'create_document':($module['type']==='shipping'?'create_shipment':'');$eligible=array_values(array_filter($connections,fn($c)=>in_array($cap,$c['capabilities'],true)));if($cap&&$eligible&&$orders):?><section class="panel mt-4"><h2>İşlem oluştur</h2><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="fulfill"><?=V::options('connection_id','Bağlantı',$eligible)?><?=V::options('order_id','Sipariş',$orders)?><?=V::options('kind','İşlem türü',$module['type']==='invoice'?[['id'=>'e_invoice','name'=>'e-Fatura'],['id'=>'e_archive','name'=>'e-Arşiv'],['id'=>'e_dispatch','name'=>'e-İrsaliye']]:[['id'=>'shipment','name'=>'Gönderi']])?><button class="btn btn-primary">Kuyruğa ekle</button></form></section><?php endif;?><section class="panel mt-4 workspace-list" id="integration-operations" data-workspace-list><h2>İşlem geçmişi</h2><?php if(!$operations):?><div class="empty-state">Henüz işlem yok.</div><?php endif;foreach($operations as $op):?><div class="d-flex justify-content-between border-bottom py-2"><div><strong><?=V::e($op['operation'].' · '.$op['account'])?></strong><div class="small text-secondary"><?=V::e($op['error']??'')?></div><?php foreach(json_decode($op['result_json']??'{}',true) as $key=>$value):?><div class="small"><?=V::e($key)?>: <?=V::e(is_bool($value)?($value?'Evet':'Hayır'):$value)?></div><?php endforeach;?></div><?=\KodPazar\Http\WorkspacePresentation::status($op['status'])?></div><?php if($op['status']==='review'):?><form method="post" class="border rounded p-3 mb-3"><?=V::csrf()?><input type="hidden" name="action" value="job-review"><input type="hidden" name="job_id" value="<?=V::e($op['id'])?>"><p class="small text-secondary">Yalnız sağlayıcıdan doğruladığınız sonucu kaydedin. Belirsiz işlemler tekrar gönderilmez.</p><div class="row"><div class="col-md-6"><?=V::field('reference','Doğrulama referansı')?></div><div class="col-md-6"><?=V::field('external_id','Doğrulanmış uzak kimlik','text','',false)?></div></div><?php if(in_array($op['operation'],['publish_product','create_document','create_shipment','create_partial_shipment'],true)):?><button class="btn btn-outline-success btn-sm" name="decision" value="confirmed">Uzak kayıt doğrulandı</button> <?php endif;?><button class="btn btn-outline-danger btn-sm" name="decision" value="not_applied">Uzakta uygulanmadığı doğrulandı</button> <?php if(in_array($op['operation'],\KodPazar\Modules\JobReview::READ_ONLY,true)):?><button class="btn btn-outline-primary btn-sm" name="decision" value="retry">Sorguyu yeniden dene</button><?php endif;?></form><?php endif; endforeach;?></section>

<?php if($module['type']==='marketplace' && $connections) require __DIR__.'/mappings.php'; ?>

<?php if(!empty($actionArtifacts)):?><section class="panel mt-4"><h2>İşlem dosyaları</h2><?php foreach($actionArtifacts as $artifact):?><div class="d-flex align-items-center justify-content-between border-bottom py-2"><span><?=V::e($artifact['name'])?> · #<?=V::e((string)$artifact['job_id'])?></span><a class="btn btn-outline-primary btn-sm" href="<?=V::e(V::url('integration:'.$module['id'],['action_file_job'=>$artifact['job_id'],'artifact'=>$artifact['name']]))?>">İndir</a></div><?php endforeach;?></section><?php endif;?>
<?php if($connections&&!empty($manifest['actions']))require __DIR__.'/module_actions.php';?>

<?php if($module['type']==='marketplace')require __DIR__.'/inbound.php';?>

<?php if(in_array($module['type'],['invoice','shipping'],true))require __DIR__.'/fulfillment_records.php';?>

<?php if(in_array($module['type'],['invoice','marketplace'],true)&&array_intersect($manifest['capabilities'],array_keys(\KodPazar\Domain\DocumentExchange::TYPES))):?><section class="panel mt-4"><h2>E-belge işlemleri</h2><a class="btn btn-outline-primary" href="<?=V::e(V::url('integration:'.$module['id'],['document_exchange'=>1]))?>">Belge arşivi ve işlemler</a></section><?php endif;?>
<?php require __DIR__.'/module_schedules.php';?>

<?php if($module['type']==='shipping')require __DIR__.'/return_shipments.php';?>

<?php if(in_array($module['type'],['invoice','shipping'],true))require __DIR__.'/fulfillment_rules.php';?>

<?php if($module['type']==='shipping')require __DIR__.'/partial_shipments.php';?>
<?php if($module['type']==='shipping'&&$fulfillmentFiles)require __DIR__.'/label_archive.php';?>

<?php if($module['type']==='marketplace')require __DIR__.'/channel_records.php';?>

<?php if($module['type']==='shipping'&&$connections)require __DIR__.'/shipping_tariffs.php';?>

<?php if($module['type']==='shipping'&&$connections){require __DIR__.'/shipping_charges.php';require __DIR__.'/shipping_sdk.php';}?>

<?php if($connectionHealth)require __DIR__.'/connection_health.php';?>
