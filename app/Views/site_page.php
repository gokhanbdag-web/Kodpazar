<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?php if($home):
$highlights=array_values(array_filter(explode("\n",$site['settings']['highlights']),fn($line)=>trim($line)!==''));
$heroPreview=null;
foreach($site['marketing']['sections']??[] as $candidate){
    if($candidate['section_key']==='preview-dashboard'&&$candidate['image_mime']!==''){$heroPreview=$candidate;break;}
}
$hasAside=$highlights||$heroPreview;
?>
<section class="site-hero" data-site-home>
<div class="row align-items-center gy-4 gx-lg-5">
<div class="site-hero-main <?=$hasAside?'col-lg-7':'col-12'?>">
<p class="site-kicker"><?=V::e($site['settings']['tagline'])?></p>
<h1><?=V::e($page['title'])?></h1>
<p class="lead"><?=V::e($page['summary'])?></p>
<div class="site-hero-actions d-flex flex-wrap align-items-center gap-3">
<?php if($site['paid']):?><a class="btn btn-primary btn-lg" href="<?=V::e(V::url('plans-public'))?>">Paketleri keşfet <span aria-hidden="true">↗</span></a><?php elseif($site['registrationOpen']&&empty($signedInVisitor)):?><a class="btn btn-primary btn-lg" href="<?=V::e(V::url('register'))?>">Ücretsiz başvuru <span aria-hidden="true">↗</span></a><?php endif;?>
<a class="site-text-action" href="<?=V::e(V::url(!empty($signedInVisitor)?'dashboard':'login'))?>"><?=!empty($signedInVisitor)?'Panele dön':'Giriş yap'?> <span aria-hidden="true">→</span></a>
</div>
</div>
<?php if($hasAside):?><div class="col-lg-5 site-hero-aside">
<?php if($heroPreview):?><figure class="site-hero-visual">
<div class="site-preview-frame"><div class="site-preview-bar"><span class="site-preview-dots" aria-hidden="true"><i></i><i></i><i></i></span><span><?=V::e($site['settings']['brand'])?></span></div><img src="<?=V::e(V::url('site-media',['kind'=>'section','id'=>$heroPreview['section_key']]))?>" alt="<?=V::e($heroPreview['title'])?>" fetchpriority="high" class="img-fluid"></div>
<figcaption>Örnek panel görüntüsü</figcaption>
</figure><?php endif;?>
<?php if($highlights):?><div class="site-hero-card"><p class="site-hero-card-title"><?=V::e($site['settings']['highlights_title'])?></p><ul class="site-highlights list-unstyled mb-0"><?php foreach($highlights as $label):?><li class="site-hero-item"><span aria-hidden="true">✓</span><?=V::e($label)?></li><?php endforeach;?></ul></div><?php endif;?>
</div><?php endif;?>
</div>
</section>
<?php else:?><header class="site-inner-heading" data-site-page><p class="site-kicker"><?=V::e($site['settings']['brand'])?></p><h1><?=V::e($page['title'])?></h1><p class="lead"><?=V::e($page['summary'])?></p></header><?php endif;?>
<?php if($home):require __DIR__.'/site_marketing.php';endif;?>
<article class="site-copy<?=$home?' site-home-copy':''?>" data-site-content><?=$page['body']?></article>
<?php if(!empty($page['layout']))require __DIR__.'/site_components.php';?>
