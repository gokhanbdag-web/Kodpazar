<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?php if($home):$highlights=array_values(array_filter(explode("\n",$site['settings']['highlights']),fn($line)=>trim($line)!==''));?>
<section class="site-hero rounded-4 p-4 p-lg-5 mb-5" data-site-home>
<div class="row align-items-center g-5"><div class="site-hero-main <?=$highlights?'col-lg-7':'col-lg-12'?>">
<p class="site-kicker text-uppercase mb-3"><?=V::e($site['settings']['tagline'])?></p>
<h1 class="display-4 fw-bold mb-3"><?=V::e($page['title'])?></h1><p class="lead mb-4"><?=V::e($page['summary'])?></p>
<div class="d-flex flex-wrap gap-2"><?php if($site['paid']):?><a class="btn btn-light btn-lg" href="<?=V::e(V::url('plans-public'))?>">Paketleri keşfet</a><?php elseif($site['registrationOpen']&&empty($signedInVisitor)):?><a class="btn btn-light btn-lg" href="<?=V::e(V::url('register'))?>">Ücretsiz başvuru</a><?php endif;?><a class="btn btn-outline-light btn-lg" href="<?=V::e(V::url(!empty($signedInVisitor)?'dashboard':'login'))?>"><?=!empty($signedInVisitor)?'Panele dön':'Giriş yap'?></a></div>
</div><?php if($highlights):?><div class="col-lg-5 site-hero-aside"><div class="site-hero-card p-4 rounded-4"><p class="fw-semibold mb-3"><?=V::e($site['settings']['highlights_title'])?></p><div class="d-grid gap-2"><?php foreach($highlights as $label):?><div class="site-hero-item rounded-3 p-3"><?=V::e($label)?></div><?php endforeach;?></div></div></div><?php endif;?></div>
</section>
<?php else:?><header class="mb-4" data-site-page><p class="eyebrow"><?=V::e($site['settings']['brand'])?></p><h1 class="display-5 fw-bold"><?=V::e($page['title'])?></h1><p class="lead text-secondary"><?=V::e($page['summary'])?></p></header><?php endif;?>
<?php if($home):require __DIR__.'/site_marketing.php';endif;?>
<article class="panel site-copy p-4 p-lg-5<?=$home?' site-home-copy':''?>" data-site-content><?=$page['body']?></article>
