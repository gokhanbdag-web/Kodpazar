<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\ChannelRecordData; ?>
<?php $ops=array_intersect_key(ChannelRecordData::OPERATIONS,array_flip($manifest['capabilities']));if($ops):?>
<section class="panel mt-4"><h2>Mağaza veri keşfi ve operasyonları</h2><p class="small text-secondary">Doğrulanmış uzak kayıtlar aktarılır. Yerel eşleştirme, iade ve finans işlemleri ayrı onay gerektirir.</p>
<?php foreach($ops as $op=>$kind):?><form method="post" class="border-bottom pb-3 mb-3"><?=V::csrf()?><input type="hidden" name="action" value="channel-pull"><input type="hidden" name="operation" value="<?=V::e($op)?>"><?=V::options('connection_id','Mağaza',array_values(array_filter($connections,fn($a)=>in_array($op,$a['capabilities'],true))))?><?=V::field('cursor','Sonraki sayfa (varsa)','text','',false)?><button class="btn btn-outline-primary"><?=V::e(ChannelRecordData::LABELS[$kind])?> kayıtlarını getir</button></form><?php endforeach;?>
<?php foreach($channelRows as $r):$data=json_decode($r['payload'],true);if(!in_array($r['kind'],$ops,true))continue;?>
<div class="border-bottom py-3"><h3 class="h6"><?=V::e(ChannelRecordData::LABELS[$r['kind']].' · '.$r['account'].' · '.$r['external_id'])?></h3>
<?php foreach($data as $key=>$value):if(!is_scalar($value)||$key==='external_id')continue;?><div class="small"><?=V::e($key.': '.$value)?></div><?php endforeach;?>
<?php if($r['kind']==='settlement'&&!empty($r['reconciliation_state'])):?>
<div class="border rounded p-2 mt-2 small">
    <strong>Otomatik tutar karşılaştırması</strong>
    <div><?=V::e(['unmatched'=>'Yerel sipariş bulunamadı','review'=>'Fark var — inceleme gerekli','matched'=>'Tutarlar eşleşiyor','partial'=>'Kısmi tahsilat','expected'=>'Tahsilat bekleniyor'][$r['reconciliation_state']]??'İnceleme gerekli')?></div>
    <div>Yerel net: <?=V::e($r['reconciliation_local_net']??'—')?> TL · Bildirilen tahsilat: <?=V::e($r['reconciliation_received']??'—')?> TL · Fark: <?=V::e($r['reconciliation_difference']??'—')?> TL</div>
    <span class="text-secondary">Karşılaştırma ödeme veya iade onayı değildir.</span>
</div>
<?php endif;?>
<?php if($r['local_id']):?><p class="small text-secondary mt-2">Yerel kayıt #<?=V::e($r['local_id'])?></p><?php endif;?>
<?php if(in_array($r['kind'],['category','brand','return','settlement'],true)):?><form method="post" class="mt-2"><?=V::csrf()?><input type="hidden" name="action" value="channel-apply"><input type="hidden" name="record_id" value="<?=V::e($r['id'])?>"><?php if(in_array($r['kind'],['category','brand'],true)):?><?=V::options('local_id','Yerel kayıt',$r['kind']==='category'?$categories:$brands,$r['local_id']??null)?><?php endif;?><?php if($r['kind']==='settlement'):?><input type="hidden" name="snapshot_hash" value="<?=V::e(hash('sha256',$r['payload']))?>"><?=V::field('evidence','Fark varsa doğrulanan ödeme belgesi referansı','text','',false)?><?php endif;?><button class="btn btn-outline-primary btn-sm"><?=in_array($r['kind'],['category','brand'],true)?'Eşleştir':($r['kind']==='settlement'?'Hakediş ile uzlaştır':'Yerel iade talebini bağla')?></button></form>
<?php elseif($r['kind']==='question'&&$data['status']==='open'&&in_array('answer_question',$manifest['capabilities'],true)):?><form method="post" class="mt-2"><?=V::csrf()?><input type="hidden" name="action" value="channel-answer"><input type="hidden" name="record_id" value="<?=V::e($r['id'])?>"><label class="form-label">Yanıt</label><textarea class="form-control mb-2" name="answer" maxlength="3000" required></textarea><button class="btn btn-primary btn-sm">Yanıtı kuyruğa al</button></form><?php endif;?></div>
<?php endforeach;?></section><?php endif;?>
