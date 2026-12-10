<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mt-4" id="billing-coupons"><h2>Abonelik kuponları</h2>
<form method="post"><?=V::csrf()?><input type="hidden" name="action" value="coupon-create">
<div class="row g-2"><div class="col-md-3"><?=V::field('code','Kod')?></div><div class="col-md-3"><?=V::field('percent','İndirim %','number')?></div><div class="col-md-3"><?=V::field('max_uses','Toplam kullanım (boş: sınırsız)','number','',false)?></div><div class="col-md-3"><?=V::field('expiry','Son gün','date','',false)?></div></div>
<button class="btn btn-primary">Kupon oluştur</button></form>
<?php foreach($coupons as $coupon):?><form method="post" class="border-top mt-3 pt-3 d-flex align-items-center gap-2"><?=V::csrf()?><input type="hidden" name="action" value="coupon-toggle"><input type="hidden" name="id" value="<?=V::e($coupon['id'])?>"><span class="me-auto"><?=V::e($coupon['code'].' · %'.$coupon['percent'].' · '.($coupon['active']?'Aktif':'Pasif'))?></span><button class="btn btn-outline-secondary btn-sm"><?=$coupon['active']?'Pasifleştir':'Etkinleştir'?></button></form><?php endforeach;?>
</section>
