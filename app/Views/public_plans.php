<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<header class="site-pricing-heading text-center mb-5"><p class="eyebrow">KodPazar / Paketler</p><h1 class="display-5 fw-bold">İşletmenize uygun paketi seçin</h1><p class="lead text-secondary">Etkin paketlerin güncel fiyatları ve kaynak limitleri. Ödeme doğrulandıktan sonra hesabınızı etkinleştirin.</p><a href="<?=V::e(V::url('purchase-activate'))?>">Ödenmiş paketi etkinleştir</a></header>
<div class="row g-4" data-site-plans><?php foreach($plans as $plan):?><div class="col-md-6 col-xl-4"><section class="panel site-price-card h-100 d-flex flex-column p-4"><h2 class="fs-4"><?=V::e($plan['name'])?></h2>
<?php if((float)$plan['monthly_price']>0):?><p class="site-price"><?=V::e($plan['monthly_price'])?> <small>TL / ay</small></p><?php endif;?>
<?php if((float)$plan['annual_price']>0):?><p class="fw-semibold"><?=V::e($plan['annual_price'])?> TL / yıl</p><?php endif;?>
<dl class="site-limits mb-4"><?php foreach($plan['limits'] as $label=>$limit):?><div class="d-flex justify-content-between gap-3 py-2"><dt><?=V::e($label)?></dt><dd class="mb-0"><?=V::e($limit??'Sınırsız')?></dd></div><?php endforeach;?></dl>
<?php if($plan['modules']):?><h3 class="fs-6">Etkin entegrasyon yetkileri</h3><ul class="small text-secondary"><?php foreach($plan['modules'] as $module):?><li><?=V::e($module)?></li><?php endforeach;?></ul><?php endif;?>
<div class="mt-auto d-grid gap-2"><?php if((float)$plan['monthly_price']>0):?><a class="btn btn-primary" href="<?=V::e(V::url('purchase',['plan_id'=>$plan['id'],'months'=>1]))?>">Aylık satın al</a><?php endif;?><?php if((float)$plan['annual_price']>0):?><a class="btn btn-outline-primary" href="<?=V::e(V::url('purchase',['plan_id'=>$plan['id'],'months'=>12]))?>">Yıllık satın al</a><?php endif;?></div>
</section></div><?php endforeach;?></div>
<?php if(!$plans):?><p class="empty-state">Henüz yayımlanmış paket yok.</p><?php endif;?>
