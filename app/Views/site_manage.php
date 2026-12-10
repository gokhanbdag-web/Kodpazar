<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?=\KodPazar\Http\WorkspacePresentation::intro('file','İçerik yönetimi','Web sitesi çalışma alanı','Etkin kurulum modelinin site kimliğini, sayfalarını ve menülerini düzenleyin.',['#site-identity'=>'Site kimliği','#site-pages'=>'Sayfalar','#site-navigation'=>'Menüler','#site-marketing'=>'Tanıtım','#site-brand-catalog'=>'Markalar']+($siteSettings['audience']==='paid'?['#site-plan-presentation'=>'Paket sunumu']:[]))?>

<div class="alert alert-info">Etkin site: <?=$siteSettings['audience']==='paid'?'Ücretli SaaS':'Ücretsiz SaaS'?>. Diğer kurulum modelinin içerikleri ayrı saklanır. Sayfa adresleri oluşturulduktan sonra değişmez.</div>
<section class="panel mb-4" id="site-identity"><h2>Site kimliği</h2>
<form method="post" data-site-settings><?=V::csrf()?><input type="hidden" name="action" value="settings"><input type="hidden" name="audience" value="<?=V::e($siteSettings['audience'])?>"><input type="hidden" name="revision" value="<?=V::e($siteSettings['revision'])?>">
<?=V::field('brand','Site adı','text',$siteSettings['brand'])?><?=V::field('tagline','Kısa açıklama','text',$siteSettings['tagline'],false)?><?=V::field('footer_text','Alt bilgi','text',$siteSettings['footer_text'],false)?>
<?=V::field('highlights_title','Ana sayfa özellik başlığı','text',$siteSettings['highlights_title'],false)?>
<div class="mb-3"><label class="form-label" for="site-highlights">Özellikler (satır başına bir özellik, en fazla 6)</label><textarea class="form-control" name="highlights" id="site-highlights" rows="5"><?=V::e($siteSettings['highlights'])?></textarea></div>
<?php if($siteSettings['audience']==='paid'):?>
<?=V::field('pricing_title','Paket sayfası başlığı','text',$siteSettings['pricing_title'])?><?=V::field('pricing_summary','Paket sayfası açıklaması','text',$siteSettings['pricing_summary'],false)?>
<?php endif;?><button class="btn btn-primary">Site kimliğini kaydet</button></form></section>
<?php require __DIR__.'/site_marketing_manage.php';?>
<section class="panel mb-4" id="site-pages"><div class="workspace-list-heading"><h2>Sayfalar</h2><span class="workspace-count"><?=count($pages)?> sayfa</span></div><p class="text-secondary">Taslaklar ziyaretçilere görünmez. Ana sayfa her zaman yayındadır.</p>
<?php foreach([...$pages,['id'=>0,'slug'=>'','title'=>'','summary'=>'','body'=>'','seo_title'=>'','seo_description'=>'','published'=>0,'revision'=>0]] as $record):?>
<details class="border rounded-3 p-3 mb-2" data-site-editor="<?=V::e($record['slug'])?>"><summary class="fw-semibold"><?=V::e($record['id']?$record['title']:'Yeni sayfa')?> <?php if($record['id']):?><?=\KodPazar\Http\PlatformPresentation::status($record['published']?'active':'pending',$record['published']?'Yayında':'Taslak')?><?php endif;?></summary>
<?php require __DIR__.'/site_page_form.php';?></details><?php endforeach;?></section>
<section class="panel" id="site-navigation"><div class="workspace-list-heading"><h2>Üst ve alt menü</h2><span class="workspace-count"><?=count($links)?> bağlantı</span></div><p class="text-secondary">Sıra numarası küçük olan bağlantı önce gösterilir. Yayında olmayan sayfalar ve geçersiz mod hedefleri gösterilmez.</p>
<?php $choices=[];foreach($targets as $target=>$label)$choices[]=['id'=>$target,'name'=>$label];foreach([...$links,['id'=>0,'label'=>'','target'=>'home','position'=>10,'placement'=>'header','enabled'=>1,'revision'=>0]] as $record):?>
<details class="border rounded-3 p-3 mb-2" data-site-menu-editor="<?=V::e($record['id'])?>"><summary class="fw-semibold"><?=V::e($record['id']?$record['label']:'Yeni menü bağlantısı')?></summary><?php require __DIR__.'/site_link_form.php';?></details><?php endforeach;?></section>

<?php if($siteSettings['audience']==='paid'):?><section class="panel mt-4" id="site-plan-presentation"><h2>Paket sunumu</h2><p class="text-secondary">Sıra, açıklama ve öne çıkarma yalnız web sitesini etkiler. Satıştan gizleme yeni satın alma başlatılmasını engeller; mevcut abonelik ve doğrulanmış satın almaları değiştirmez.</p>
<?php foreach($planProfiles as $plan):$prefix='plan-'.$plan['id'].'-';?><details class="border rounded-3 p-3 mb-2"><summary><?=V::e($plan['name'])?> · <?=V::e($plan['monthly_price'])?> TL / ay <?=$plan['listed']?'':' · Gizli'?></summary>
<form method="post" class="mt-3" data-site-plan-form="<?=V::e($plan['id'])?>"><?=V::csrf()?><input type="hidden" name="action" value="plan-presentation"><input type="hidden" name="audience" value="paid"><input type="hidden" name="plan_id" value="<?=V::e($plan['id'])?>"><input type="hidden" name="revision" value="<?=V::e($plan['revision'])?>">
<?=V::field('description','Tanıtım açıklaması','text',$plan['description'],false,$prefix.'description')?><?=V::field('position','Sıra','number',$plan['position'],true,$prefix.'position')?>
<?=V::options('listed','Yeni satışa açık',[['id'=>1,'name'=>'Evet'],['id'=>0,'name'=>'Hayır']],$plan['listed'],false,$prefix.'listed')?><?=V::options('featured','Öne çıkar',[['id'=>1,'name'=>'Evet'],['id'=>0,'name'=>'Hayır']],$plan['featured'],false,$prefix.'featured')?><button class="btn btn-primary">Paket sunumunu kaydet</button></form></details><?php endforeach;?>
</section><?php endif;?>
