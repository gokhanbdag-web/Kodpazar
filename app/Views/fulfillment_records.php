<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mt-4">
    <h2><?=$module['type']==='invoice'?'Belge kayıtları':'Gönderi kayıtları'?></h2>
    <?php if(!$fulfillmentRows):?><div class="empty-state">Henüz kayıt yok.</div><?php endif;?>
    <?php foreach($fulfillmentRows as $record):?>
    <div class="border-bottom py-3">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <strong><?=V::e($record['order_number'].' · '.$record['account'])?></strong>
            <span class="badge text-bg-light"><?=V::e($record['status'])?></span>
        </div>
        <div class="small text-secondary mt-1"><?=V::e($record['external_id']??'Uzak kimlik bekleniyor')?></div>
        <?php if(!empty($record['tracking_number'])):?><div>Takip: <?=V::e($record['tracking_number'])?></div><?php endif;?>
        <?php if($record['external_id']&&in_array($record['status'],['submitted','pending','completed','review','in_transit','delivered'],true)):?>
        <form method="post" class="d-flex flex-wrap gap-2 mt-2">
            <?=V::csrf()?><input type="hidden" name="action" value="fulfillment-lifecycle">
            <input type="hidden" name="record_id" value="<?=V::e($record['id'])?>">
            <?php $prefix=$module['type']==='invoice'?'document':'shipment';?>
            <?php if(in_array($prefix.'_status',$manifest['capabilities'],true)):?><button class="btn btn-outline-primary btn-sm" name="operation" value="<?=$prefix?>_status">Durumu sorgula</button><?php endif;?>
            <?php if($record['status']!=='delivered'&&in_array('cancel_'.$prefix,$manifest['capabilities'],true)):?><button class="btn btn-outline-danger btn-sm" name="operation" value="cancel_<?=$prefix?>">İptal isteği</button><?php endif;?>
        </form>
        <?php endif;?>
    </div>
    <?php endforeach;?>
</section>
