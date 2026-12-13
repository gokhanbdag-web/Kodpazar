<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mb-4">
<h2>Veri kaynakları</h2>
<?php if(!$releases):?><p>Henüz katalog aktarılmamış. Yetkili sunucu operatörü ilk aktarım aracını çalıştırmalıdır.</p><?php endif;?>
<?php foreach($releases as $release):?><p><?=V::e($release['source'].' '.$release['source_version'].' / '.$release['locale'].' — '.$release['status'])?></p><?php endforeach;?>
</section>
<section class="panel mb-4">
<h2>Merkezi markalar</h2>
<form method="post" action="<?=V::e(V::url('global-catalog'))?>"><?=V::csrf()?><input type="hidden" name="action" value="brand-create"><?=V::field('name','Marka adı')?><button class="btn btn-outline-primary">Marka tanımla</button></form>
<p class="text-secondary">Aşağıdaki ortak markalar aramaya göre listelenir. Uzak kimlikler yalnız incelenmiş kaynakla yetkili operatör tarafından onaylanır.</p>
<?php foreach($brands as $brand):?><span class="badge text-bg-light me-1"><?=V::e($brand['name'].' #'.$brand['id'])?></span><?php endforeach;?>
</section><section class="panel mb-4"><h2>Merkezi kategoriler</h2>
<form method="post" action="<?=V::e(V::url('global-catalog'))?>" data-central-category-create><?=V::csrf()?><input type="hidden" name="action" value="category-create"><?=V::field('name','Yeni kategori adı')?><?=V::field('parent_id','Üst kategori #ID (ana kategori için 0)','number',$selected['id']??0)?><button class="btn btn-outline-primary">Kategori ekle</button></form>
<form method="get" action="/panel/"><input type="hidden" name="r" value="global-catalog"><?=V::field('q','Kategori adı veya kaynak kimliği','text',$query,false)?><button class="btn btn-primary">Ara</button></form>
<div class="table-responsive"><table class="table"><thead><tr><th>Kategori</th><th>Üst kategori</th><th>Durum</th></tr></thead><tbody>
<?php foreach($rows as $row):?><tr><td><a href="<?=V::e(V::url('global-catalog',['category_id'=>$row['id'],'q'=>$query]))?>"><?=V::e($row['name'].' #'.$row['id'])?></a><div class="small text-secondary"><?=V::e($row['source_key'])?></div></td><td><?=V::e($row['parent_name']??'—')?></td><td><?=V::e(!$row['active']?'Pasif':($row['selectable']?'Son kategori':'Üst kategori'))?></td></tr><?php endforeach;?>
</tbody></table></div>
<?php if(!$rows):?><p>Kategori bulunamadı.</p><?php endif;?>
<?php if($next!==null):?><a class="btn btn-outline-primary" href="<?=V::e(V::url('global-catalog',['q'=>$query,'after'=>$next]))?>">Sonraki sayfa</a><?php endif;?>
</section>
<section class="panel mb-4"><h2>Merkezi nitelik tanımları</h2>
<form method="post" action="<?=V::e(V::url('global-catalog'))?>" data-central-attribute-create><?=V::csrf()?><input type="hidden" name="action" value="attribute-create"><?=V::field('name','Nitelik adı')?><label class="form-label" for="central-type">Nitelik türü</label><select id="central-type" name="data_type" class="form-select mb-3"><option value="enum">Seçimli</option><option value="text">Metin</option></select><button class="btn btn-outline-primary">Nitelik ekle</button></form>
<p class="text-secondary mt-3">Yukarıdaki aramaya göre ilk 30 nitelik; değer eklemek veya kategoriye bağlamak için #ID kullanın.</p>
<?php foreach($definitions as $definition):?><span class="badge text-bg-light me-1"><?=V::e($definition['name'].' #'.$definition['id'].' / '.$definition['data_type'])?></span><?php endforeach;?>
<form method="post" action="<?=V::e(V::url('global-catalog'))?>" data-central-value-create><?=V::csrf()?><input type="hidden" name="action" value="value-create"><?=V::field('attribute_id','Seçimli nitelik #ID','number')?><?=V::field('name','Yeni değer')?> <button class="btn btn-outline-primary">Değer ekle</button></form>
</section>
<?php if($selected):?><section class="panel mb-4"><h2><?=V::e($selected['name'])?> — nitelikler</h2>
<?php if($selected['active']&&$selected['selectable']):?><form method="post" action="<?=V::e(V::url('global-catalog'))?>" data-central-attribute-attach><?=V::csrf()?><input type="hidden" name="action" value="attribute-attach"><input type="hidden" name="category_id" value="<?=V::e($selected['id'])?>"><?=V::field('attribute_id','Bağlanacak nitelik #ID','number')?><button class="btn btn-outline-primary">Niteliği kategoriye bağla</button></form><?php endif;?>
<div class="table-responsive"><table class="table"><thead><tr><th>Nitelik</th><th>Tür</th><th>Değer sayısı</th><th>Kategori kuralı</th></tr></thead><tbody><?php foreach($attributes as $attribute):?><tr><td><?=V::e($attribute['name'])?></td><td><?=V::e($attribute['data_type'])?></td><td><?=V::e($attribute['value_count'])?></td><td><form method="post" action="<?=V::e(V::url('global-catalog'))?>"><?=V::csrf()?><input type="hidden" name="action" value="rule-save"><input type="hidden" name="category_id" value="<?=V::e($selected['id'])?>"><input type="hidden" name="attribute_id" value="<?=V::e($attribute['id'])?>"><label class="form-check"><input type="checkbox" class="form-check-input" name="required" value="1" <?=$attribute['required']?'checked':''?>> Zorunlu</label><?php if($attribute['data_type']==='enum'):?><label class="form-check"><input type="checkbox" class="form-check-input" name="variation" value="1" <?=$attribute['variation']?'checked':''?>> Varyasyon</label><?php endif;?><button class="btn btn-sm btn-outline-primary">Kaydet</button></form></td></tr><?php endforeach;?></tbody></table></div>
</section>
<section class="panel mb-4"><h2>Pazaryeri eşleştirme adayları</h2><p>Adaylar yayınlama için kullanılamaz. Gerçek sağlayıcı kimliği ve kaynak doğrulaması gereklidir.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Modül</th><th>Uzak kimlik</th><th>Durum</th><th>Kaynak</th></tr></thead><tbody><?php foreach($mappings as $mapping):?><tr><td><?=V::e($mapping['provider'])?></td><td><?=V::e($mapping['external_id'])?></td><td><?=V::e($mapping['status'])?></td><td><?=V::e($mapping['provenance'])?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($selected['active']&&$selected['selectable']):?><form method="post" action="<?=V::e(V::url('global-catalog'))?>"><?=V::csrf()?><input type="hidden" name="action" value="candidate-add"><input type="hidden" name="category_id" value="<?=V::e($selected['id'])?>"><?=V::field('provider','Kurulu pazaryeri modül kimliği')?><?=V::field('external_id','Gerçek uzak kategori kimliği')?><?=V::field('provenance','Veri kaynağı')?> <button class="btn btn-primary">Aday kaydet</button></form><?php endif;?>
</section><?php endif;?>
