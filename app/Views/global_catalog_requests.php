<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?=\KodPazar\Http\WorkspacePresentation::intro('box','Katalog yönetimi','Merkezi katalog talepleri','Eksik ortak katalog kayıtlarını inceleme için bildirin. Talep, katalog tanımı veya yayın izni oluşturmaz.')?>
<?php if(!$platform):?><section class="panel mb-4" data-catalog-request-create><h2>Eksik kayıt bildir</h2><p class="text-secondary">Yalnız katalog adı ve genel sınıflandırma bilgisi girin. Ürün SKU, müşteri verisi, fiyat, API anahtarı veya özel firma verisi paylaşmayın.</p>
<form method="post" action="<?=V::e(V::url('global-catalog-requests'))?>"><?=V::csrf()?><input type="hidden" name="action" value="submit">
<?=V::options('kind','Kayıt türü',array_map(static fn($id,$name)=>['id'=>$id,'name'=>$name],array_keys($kinds),array_values($kinds)))?>
<?=V::field('label','Eksik kayıt adı')?><?=V::field('context','Genel kategori yolu / nitelik adı / sağlayıcı adı')?>
<button class="btn btn-primary">İncelemeye gönder</button></form></section><?php endif;?>
<section class="panel" data-workspace-list><h2><?=$platform?'Platform inceleme kayıtları':'Firmanızın talepleri'?></h2>
<?php if(!$rows):?><div class="empty-state">Henüz katalog talebi yok.</div><?php endif;?>
<?php foreach($rows as $row):?><div class="border-bottom py-3" data-catalog-request-row>
<h3 class="h6"><?=V::e($kinds[$row['kind']].' · '.$row['label'])?></h3>
<p class="small text-secondary"><?=V::e('#'.$row['id'].' · '.$row['created_at'])?><?=$platform?' · Firma #'.V::e($row['tenant_id']):''?></p>
<p><?=V::e($row['catalog_context'])?></p><p><?=V::e(['pending'=>'İnceleme bekliyor','reviewed'=>'İncelendi','rejected'=>'Reddedildi'][$row['status']])?><?php if($row['review_note']!==null):?> — <?=V::e($row['review_note'])?><?php endif;?></p>
<?php if($platform&&$row['status']==='pending'):?><form method="post" action="<?=V::e(V::url('global-catalog-requests'))?>"><?=V::csrf()?><input type="hidden" name="action" value="review"><input type="hidden" name="id" value="<?=V::e($row['id'])?>">
<?=V::options('status','İnceleme sonucu',[['id'=>'reviewed','name'=>'İncelendi'],['id'=>'rejected','name'=>'Reddedildi']],null,false,'request-status-'.$row['id'])?><?=V::field('note','İnceleme notu','text','',true,'request-note-'.$row['id'])?><button class="btn btn-outline-primary">İncelemeyi kaydet</button></form><?php endif;?>
</div><?php endforeach;?>
<?php if($next!==null):?><a class="btn btn-outline-primary mt-3" href="<?=V::e(V::url('global-catalog-requests',['before'=>$next]))?>">Önceki talepler</a><?php endif;?></section>
