<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="mb-4">
    <p class="lead text-secondary">Ürün kataloğunuzu, depo stoklarınızı, siparişlerinizi ve ekip yetkilerinizi tek bir yönetim merkezinde düzenleyin.</p>
    <div class="row g-3 mb-4">
    <?php foreach(['Merkezi katalog'=>'Ürün, varyasyon ve görseller','Stok operasyonu'=>'Depolar, rezervasyon ve transfer','İşletme analizi'=>'Sipariş ve maliyet raporları'] as $heading=>$description):?>
        <div class="col-md-4"><div class="panel h-100"><h2><?=V::e($heading)?></h2><p class="mb-0 text-secondary"><?=V::e($description)?></p></div></div>
    <?php endforeach;?></div>
    <a class="btn btn-primary" href="<?=V::e(V::url('login'))?>">Giriş yap</a>
    <a class="btn btn-outline-primary" href="<?=V::e(V::url('purchase-activate'))?>">Ödenmiş paketi etkinleştir</a>
</section>
<h2>Abonelik paketleri</h2>
<div class="row g-3"><?php foreach($plans as $plan):?><div class="col-md-6 col-xl-4"><section class="panel h-100"><h2><?=V::e($plan['name'])?></h2><p class="h3"><?=V::e($plan['monthly_price'])?> TL <small class="text-secondary fs-6">/ ay</small></p><p>Ürün: <?=V::e($plan['product_limit']??'Sınırsız')?></p><p>Bağlantı: <?=V::e($plan['connection_limit']??'Sınırsız')?></p><?php if($plan['annual_price']!==null&&((float)$plan['annual_price'])>0):?><p>Yıllık: <?=V::e($plan['annual_price'])?> TL</p><?php endif;?><a class="btn btn-primary" href="<?=V::e(V::url('purchase',['plan_id'=>$plan['id']]))?>">Paket satın al</a></section></div><?php endforeach;?></div>
<?php if(!$plans):?><p class="empty-state">Henüz yayımlanmış paket yok.</p><?php endif;?>
