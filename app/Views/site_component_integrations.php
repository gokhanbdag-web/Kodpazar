<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;
$states=['uninstalled'=>'Modül kurulu değil','inactive'=>'Kurulu · pasif','installed-active'=>'Kurulu ve etkin modül','dependency-blocked'=>'Bağımlılık eksik'];?>
<h2><?=V::e($block['title']!==''?$block['title']:\KodPazar\Domain\PublicSiteMarketing::TYPES[$block['category']])?></h2><div class="row g-2" data-component-integrations>
<?php foreach($site['marketing']['brands']??[] as $brand):if($brand['category']!==$block['category'])continue;?><div class="col-12 col-sm-6"><article class="site-brand-card h-100">
<?php if($brand['image_mime']!==''):?><img class="site-brand-logo" src="<?=V::e(V::url('site-media',['kind'=>'brand','id'=>$brand['id']]))?>" alt="" loading="lazy"><?php endif;?><strong><?=V::e($brand['name'])?></strong><span class="small text-secondary"><?=V::e($states[$brand['state']])?></span></article></div><?php endforeach;?></div>
<p class="small text-secondary mt-3">Modül durumu, canlı hesap bağlantısı veya sağlayıcı onayı anlamına gelmez.</p>
