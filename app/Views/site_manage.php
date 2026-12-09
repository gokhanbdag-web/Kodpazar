<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<div class="alert alert-info">Etkin site: <?=$siteSettings['audience']==='paid'?'Ücretli SaaS':'Ücretsiz SaaS'?>. Diğer kurulum modelinin içerikleri ayrı saklanır. Sayfa adresleri oluşturulduktan sonra değişmez.</div>
<section class="panel mb-4"><h2>Site kimliği</h2>
<form method="post" data-site-settings><?=V::csrf()?><input type="hidden" name="action" value="settings"><input type="hidden" name="audience" value="<?=V::e($siteSettings['audience'])?>"><input type="hidden" name="revision" value="<?=V::e($siteSettings['revision'])?>">
<?=V::field('brand','Site adı','text',$siteSettings['brand'])?><?=V::field('tagline','Kısa açıklama','text',$siteSettings['tagline'],false)?><?=V::field('footer_text','Alt bilgi','text',$siteSettings['footer_text'],false)?><button class="btn btn-primary">Site kimliğini kaydet</button></form></section>
<section class="panel mb-4"><h2>Sayfalar</h2><p class="text-secondary">Taslaklar ziyaretçilere görünmez. Ana sayfa her zaman yayındadır.</p>
<?php foreach([...$pages,['id'=>0,'slug'=>'','title'=>'','summary'=>'','body'=>'','seo_title'=>'','seo_description'=>'','published'=>0,'revision'=>0]] as $record):?>
<details class="border rounded-3 p-3 mb-2" data-site-editor="<?=V::e($record['slug'])?>"><summary class="fw-semibold"><?=V::e($record['id']?$record['title']:'Yeni sayfa')?> <?php if($record['id']):?><span class="badge text-bg-light"><?=$record['published']?'Yayında':'Taslak'?></span><?php endif;?></summary>
<?php require __DIR__.'/site_page_form.php';?></details><?php endforeach;?></section>
<section class="panel"><h2>Üst ve alt menü</h2><p class="text-secondary">Sıra numarası küçük olan bağlantı önce gösterilir. Yayında olmayan sayfalar ve geçersiz mod hedefleri gösterilmez.</p>
<?php $choices=[];foreach($targets as $target=>$label)$choices[]=['id'=>$target,'name'=>$label];foreach([...$links,['id'=>0,'label'=>'','target'=>'home','position'=>10,'placement'=>'header','enabled'=>1,'revision'=>0]] as $record):?>
<details class="border rounded-3 p-3 mb-2" data-site-menu-editor="<?=V::e($record['id'])?>"><summary class="fw-semibold"><?=V::e($record['id']?$record['label']:'Yeni menü bağlantısı')?></summary><?php require __DIR__.'/site_link_form.php';?></details><?php endforeach;?></section>
