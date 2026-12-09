<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<?php if($home):?>
<section class="site-hero rounded-4 p-4 p-lg-5 mb-5" data-site-home>
<div class="row align-items-center g-5"><div class="col-lg-7">
<p class="site-kicker text-uppercase mb-3"><?=V::e($site['settings']['tagline'])?></p>
<h1 class="display-4 fw-bold mb-3"><?=V::e($page['title'])?></h1><p class="lead mb-4"><?=V::e($page['summary'])?></p>
<div class="d-flex flex-wrap gap-2"><?php if($site['paid']):?><a class="btn btn-light btn-lg" href="<?=V::e(V::url('plans-public'))?>">Paketleri keşfet</a><?php elseif($site['registrationOpen']):?><a class="btn btn-light btn-lg" href="<?=V::e(V::url('register'))?>">Ücretsiz başvuru</a><?php endif;?><a class="btn btn-outline-light btn-lg" href="<?=V::e(V::url('login'))?>">Giriş yap</a></div>
</div><div class="col-lg-5"><div class="site-hero-card p-4 rounded-4"><p class="fw-semibold mb-3">Merkezi çalışma alanı</p><div class="d-grid gap-2"><?php foreach(['Ürün ve varyasyon yönetimi','Depo ve stok işlemleri','Sipariş ve raporlama','Ekip ve yetki yönetimi'] as $label):?><div class="site-hero-item rounded-3 p-3"><?=V::e($label)?></div><?php endforeach;?></div></div></div></div>
</section>
<?php else:?><header class="mb-4" data-site-page><p class="eyebrow"><?=V::e($site['settings']['brand'])?></p><h1 class="display-5 fw-bold"><?=V::e($page['title'])?></h1><p class="lead text-secondary"><?=V::e($page['summary'])?></p></header><?php endif;?>
<article class="panel site-copy p-4 p-lg-5" data-site-content><?=$page['body']?></article>
