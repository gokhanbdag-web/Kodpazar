<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Domain\PublicSiteMarketing as Marketing;?>
<section class="panel mb-4" id="site-marketing"><h2>Kurumsal tanıtım bölümleri</h2><p class="text-secondary">Etkin kurulum modeline özel başlık, metin, sıra, görünürlük ve görseller. Görseller için JPEG, PNG veya WebP kullanın (en fazla 1 MB). Panel görüntülerinde yalnız tanıtım için izinli örnek verileri kullanın.</p>
<?php foreach($marketingSections as $section):$prefix='marketing-'.$section['section_key'].'-';?>
<details class="border rounded-3 p-3 mb-2"><summary class="fw-semibold"><?=V::e($section['title'])?> · <?=$section['visible']?'Yayında':'Gizli'?></summary>
<form method="post" enctype="multipart/form-data" class="mt-3" data-marketing-section-form="<?=V::e($section['section_key'])?>"><?=V::csrf()?>
<input type="hidden" name="action" value="section-save"><input type="hidden" name="audience" value="<?=V::e($siteSettings['audience'])?>"><input type="hidden" name="section_key" value="<?=V::e($section['section_key'])?>"><input type="hidden" name="revision" value="<?=V::e($section['revision'])?>">
<?=V::field('title','Başlık','text',$section['title'],true,$prefix.'title')?><?=V::richText('body','Tanıtım metni',$section['body'])?>
<?=V::field('position','Sıra','number',$section['position'],true,$prefix.'position')?><?=V::options('visible','Yayımla',[['id'=>1,'name'=>'Evet'],['id'=>0,'name'=>'Hayır']],$section['visible'],false,$prefix.'visible')?>
<div class="mb-3"><label for="<?=V::e($prefix.'image')?>" class="form-label">Tanıtım görseli</label><input id="<?=V::e($prefix.'image')?>" class="form-control" type="file" name="marketing_image" accept="image/png,image/jpeg,image/webp"></div>
<?=V::options('remove_image','Mevcut görseli kaldır',[['id'=>0,'name'=>'Hayır'],['id'=>1,'name'=>'Evet']],0,false,$prefix.'remove')?>
<?php if($section['image_mime']!==''):?><p class="small text-secondary">Görsel kayıtlı.</p><?php endif;?>
<button class="btn btn-primary">Bölümü kaydet</button></form></details><?php endforeach;?>
</section>
<section class="panel mb-4" id="site-brand-catalog"><h2>Marka ve entegrasyon kataloğu</h2><p class="text-secondary">Marka görünürlüğü ve logosu tanıtım içindir. Durum kurulu modül ve bağımlılık kayıtlarından otomatik hesaplanır. Logo yüklemesi en fazla 128 KB.</p>
<?php foreach([...$marketingBrands,['id'=>0,'category'=>'marketplace','name'=>'','module_id'=>'','position'=>100,'visible'=>1,'revision'=>0,'image_mime'=>'','state'=>'uninstalled']] as $brand):$prefix='brand-'.$brand['id'].'-';$moduleChoices=[];foreach($marketingModules as $module)$moduleChoices[]=['id'=>$module['id'],'name'=>$module['name'].' · '.(Marketing::TYPES[$module['type']]??ucfirst((string)$module['type']))];if($brand['module_id']!==''&&!in_array($brand['module_id'],array_column($moduleChoices,'id'),true))$moduleChoices[]=['id'=>$brand['module_id'],'name'=>'Önceki modül eşlemesi (kurulu değil)'];?>
<details class="border rounded-3 p-3 mb-2"><summary><?=V::e($brand['id']?$brand['name']:'Yeni marka')?></summary>
<form method="post" enctype="multipart/form-data" class="mt-3" data-marketing-brand-form="<?=V::e($brand['id'])?>"><?=V::csrf()?><input type="hidden" name="audience" value="<?=V::e($siteSettings['audience'])?>"><input type="hidden" name="id" value="<?=V::e($brand['id'])?>"><input type="hidden" name="revision" value="<?=V::e($brand['revision'])?>">
<?=V::field('name','Marka','text',$brand['name'],true,$prefix.'name')?><?=V::options('category','Tür',array_map(fn($id)=>['id'=>$id,'name'=>Marketing::TYPES[$id]],array_keys(Marketing::TYPES)),$brand['category'],false,$prefix.'category')?>
<?=V::options('module_id','Kurulu modül eşlemesi',$moduleChoices,$brand['module_id'],true,$prefix.'module')?><?=V::field('position','Sıra','number',$brand['position'],true,$prefix.'position')?><?=V::options('visible','Yayımla',[['id'=>1,'name'=>'Evet'],['id'=>0,'name'=>'Hayır']],$brand['visible'],false,$prefix.'visible')?>
<div class="mb-3"><label for="<?=V::e($prefix.'image')?>" class="form-label">Marka logosu</label><input id="<?=V::e($prefix.'image')?>" class="form-control" name="marketing_image" type="file" accept="image/png,image/jpeg,image/webp"></div>
<?=V::options('remove_image','Mevcut logoyu kaldır',[['id'=>0,'name'=>'Hayır'],['id'=>1,'name'=>'Evet']],0,false,$prefix.'remove')?>
<?php if($brand['image_mime']!==''):?><p class="small text-secondary">Logo kayıtlı.</p><?php endif;?>
<button class="btn btn-primary" name="action" value="brand-save">Markayı kaydet</button><?php if($brand['id']):?> <button class="btn btn-outline-danger" name="action" value="brand-delete" formnovalidate>Sil</button><?php endif;?></form></details><?php endforeach;?>
</section>
