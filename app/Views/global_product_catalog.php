<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as GCV; ?>
<?php if(!empty($globalCatalog['available'])):?>
<section class="panel mb-4"><h2>Merkezi ürün kategorisi</h2>
<p class="text-secondary">Geçiş aşaması: mevcut kategori ve satış kanalı bağlantıları korunur. Yalnızca merkezi katalogdaki son kategoriler seçilebilir.</p>
<?php if($globalCatalog['current']):?><p><strong><?=GCV::e($globalCatalog['current']['path'])?></strong></p><?php else:?><p>Henüz merkezi kategori atanmamış.</p><?php endif;?>
<form method="get" action="/panel/"><input type="hidden" name="r" value="product"><input type="hidden" name="id" value="<?=GCV::e($product['id'])?>"><?=GCV::field('global_q','Merkezi kategori ara','text',$globalCatalog['query'],false)?><button class="btn btn-outline-primary">Ara</button></form>
<?php if($globalCatalog['choices']):?><form method="post" class="mt-3"><?=GCV::csrf()?><input type="hidden" name="action" value="global-category"><input type="hidden" name="id" value="<?=GCV::e($product['id'])?>"><?=GCV::options('global_category_id','Merkezi son kategori',$globalCatalog['choices'])?><button class="btn btn-primary">Merkezi kategoriyi seç</button></form><?php elseif($globalCatalog['query']!==''):?><p>Uygun kategori bulunamadı.</p><?php endif;?>
<?php if($globalCatalog['attributes']):?><h3 class="mt-4">Merkezi nitelikler</h3><?php foreach($globalCatalog['attributes'] as $attr):if($attr['variation'])continue;?>
<form method="post" class="border-bottom py-2"><?=GCV::csrf()?><input type="hidden" name="action" value="global-value"><input type="hidden" name="id" value="<?=GCV::e($product['id'])?>"><input type="hidden" name="attribute_id" value="<?=GCV::e($attr['id'])?>">
<?php if($attr['data_type']==='enum'):?><?=GCV::options('global_value',$attr['name'],$attr['values'],$attr['value_id'],true)?><?php elseif($attr['data_type']==='text'):?><?=GCV::field('global_value',$attr['name'],'text',$attr['text_value']??'',false)?><?php else:continue;endif;?>
<button class="btn btn-sm btn-outline-primary">Kaydet</button></form><?php endforeach;endif;?>
<?php $globalAxes=array_values(array_filter($globalCatalog['attributes'],static fn($a)=>$a['variation']&&$a['data_type']==='enum'));if($globalAxes):?>
<h3 class="mt-4">Merkezi varyasyon değerleri</h3>
<details class="border rounded p-3 mb-3"><summary>Otomatik merkezi varyasyon oluştur</summary><form method="post" class="mt-2"><?=GCV::csrf()?><input type="hidden" name="action" value="global-variant-generate"><input type="hidden" name="id" value="<?=GCV::e($product['id'])?>">
<?php foreach($globalAxes as $axis):?><fieldset class="mb-3"><legend class="h6"><?=GCV::e($axis['name'])?></legend><?php foreach($axis['values'] as $value):?><label class="form-check"><input class="form-check-input" type="checkbox" name="global_axes[<?=GCV::e($axis['id'])?>][]" value="<?=GCV::e($value['id'])?>"> <?=GCV::e($value['name'])?></label><?php endforeach;?></fieldset><?php endforeach;?>
<p class="small text-secondary">En fazla 100 kombinasyon. Mevcut stok veya satış geçmişi olan tanımsız varyasyonlar dönüştürülmez.</p><button class="btn btn-primary">Kombinasyonları oluştur</button></form></details><p class="text-secondary">Mevcut SKU ve stok korunarak tanımlı değerler seçilir.</p>
<?php foreach($variants as $globalVariant):?><details class="border rounded p-3 mb-2"><summary><?=GCV::e($globalVariant['sku'])?></summary>
<form method="post" class="mt-2"><?=GCV::csrf()?><input type="hidden" name="action" value="global-variant-values"><input type="hidden" name="id" value="<?=GCV::e($product['id'])?>"><input type="hidden" name="variant_id" value="<?=GCV::e($globalVariant['id'])?>">
<?php foreach($globalAxes as $axis):?><?=GCV::options('global_variant_values['.$axis['id'].']',$axis['name'],$axis['values'],$globalCatalog['variantSelections'][$globalVariant['id']][$axis['id']]??null,true)?><?php endforeach;?>
<button class="btn btn-outline-primary">Varyasyon değerlerini kaydet</button></form></details><?php endforeach;endif;?>
</section><?php endif;?>
