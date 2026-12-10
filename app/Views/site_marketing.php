<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;
$marketing=$site['marketing']??[];
$states=['uninstalled'=>'Modül kurulu değil','inactive'=>'Kurulu · pasif','installed-active'=>'Kurulu ve etkin modül','dependency-blocked'=>'Bağımlılık eksik'];
?>
<div data-site-marketing class="site-marketing">
<?php foreach($marketing['sections']??[] as $section):$key=$section['section_key'];$type=isset(\KodPazar\Domain\PublicSiteMarketing::TYPES[$key]);$preview=str_starts_with($key,'preview-');$hasMedia=$section['image_mime']!==''||$preview;$sectionClass=$type?'site-section-integrations':($preview?'site-section-preview':($key==='cta'?'site-section-cta':($key==='pricing'?'site-section-pricing':($key==='faq'?'site-section-faq':'site-section-editorial'))));?>
<section class="site-marketing-section <?=V::e($sectionClass)?>" data-marketing-section="<?=V::e($key)?>">
<div class="row gy-4 gx-lg-5 align-items-center site-section-intro">
<div class="<?=$hasMedia?'col-lg-6 site-marketing-half':'col-12'?>">
<p class="site-section-kicker"><?=V::e($type?\KodPazar\Domain\PublicSiteMarketing::TYPES[$key]:$site['settings']['brand'])?></p>
<h2><?=V::e($section['title'])?></h2>
<div class="site-section-copy"><?=$section['body']?></div>
</div>
<?php if($section['image_mime']!==''):?><div class="col-lg-6 site-marketing-half"><figure class="mb-0"><img class="img-fluid site-showcase-image" src="<?=V::e(V::url('site-media',['kind'=>'section','id'=>$key]))?>" alt="<?=V::e($section['title'])?>" loading="lazy"><?php if($preview):?><figcaption class="small text-secondary mt-2">Örnek panel görüntüsü.</figcaption><?php endif;?></figure></div>
<?php elseif($preview):?><div class="col-lg-6 site-marketing-half"><p class="text-secondary small mb-0">Panel görseli henüz yayımlanmadı.</p></div><?php endif;?>
</div>
<?php if($type):?><div class="row g-0 site-integration-grid" data-integration-catalog="<?=V::e($key)?>">
<?php foreach($marketing['brands']??[] as $brand):if($brand['category']!==$key)continue;?>
<div class="col-6 col-md-4 col-xl-3"><div class="site-brand-card h-100" data-marketing-brand="<?=V::e($brand['id'])?>" data-integration-state="<?=V::e($brand['state'])?>">
<?php if($brand['image_mime']!==''):?><img class="site-brand-logo" src="<?=V::e(V::url('site-media',['kind'=>'brand','id'=>$brand['id']]))?>" alt="" loading="lazy"><?php endif;?>
<strong><?=V::e($brand['name'])?></strong><span class="site-integration-state <?=$brand['state']==='installed-active'?'text-success':'text-secondary'?>"><?=V::e($states[$brand['state']])?></span>
</div></div><?php endforeach;?>
</div><p class="small text-secondary mt-3 mb-0">Modül durumu, canlı hesap bağlantısı veya sağlayıcı onayı anlamına gelmez.</p><?php endif;?>
<?php if($key==='pricing'&&$site['paid']):?><div class="row g-3 mt-2" data-home-plans><?php foreach($marketing['plans']??[] as $plan):?><div class="col-md-6 col-xl-4"><article class="site-home-plan h-100"><h3 class="fs-5"><?=V::e($plan['name'])?></h3><p class="text-secondary"><?=V::e($plan['description'])?></p><?php if((float)$plan['monthly_price']>0):?><strong><?=V::e($plan['monthly_price'])?> TL / ay</strong><?php endif;?><?php if((float)$plan['annual_price']>0):?><p class="mb-0"><?=V::e($plan['annual_price'])?> TL / yıl</p><?php endif;?></article></div><?php endforeach;?></div><a class="btn btn-primary mt-3" href="<?=V::e(V::url('plans-public'))?>">Paketleri incele</a><?php endif;?>
<?php if(in_array($key,['pricing','cta'],true)&&!($key==='pricing'&&$site['paid'])):?><div class="d-flex flex-wrap gap-2 mt-3"><?php if($site['paid']):?><a class="btn btn-primary" href="<?=V::e(V::url('plans-public'))?>">Paketleri incele</a><?php elseif($site['registrationOpen']&&empty($signedInVisitor)):?><a class="btn btn-primary" href="<?=V::e(V::url('register'))?>">Ücretsiz başvuru</a><?php endif;?><a class="btn btn-outline-primary" href="<?=V::e(V::url(!empty($signedInVisitor)?'dashboard':'login'))?>"><?=!empty($signedInVisitor)?'Panele dön':'Giriş yap'?></a></div><?php endif;?>
</section>
<?php endforeach;?>
</div>
