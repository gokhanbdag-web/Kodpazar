<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mb-4">
    <h2>Stok rezervasyonu</h2>
    <form method="post">
        <?=V::csrf()?>
        <div class="row g-3">
            <div class="col-md-4"><?=V::options('variant_id','SKU',$variants)?></div>
            <div class="col-md-4"><?=V::options('warehouse_id','Depo',$warehouses)?></div>
            <div class="col-md-4"><?=V::field('quantity','Adet','number')?></div>
        </div>
        <button class="btn btn-primary" name="action" value="reserve">Rezerve et</button>
        <button class="btn btn-outline-secondary" name="action" value="release">Rezervasyonu bırak</button>
    </form>
</section>

<section class="panel mb-4"><h2>Süreli stok rezervasyonu</h2>
<?php if(\KodPazar\Core\Permissions::allows($user,'inventory',true)):?><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="reserve-timed"><div class="row g-2"><div class="col-md-3"><?=V::options('variant_id','SKU',$variants)?></div><div class="col-md-3"><?=V::options('warehouse_id','Depo',$warehouses)?></div><div class="col-md-3"><?=V::field('quantity','Adet','number',1)?></div><div class="col-md-3"><?=V::field('minutes','Süre (dakika)','number',60)?></div></div><button class="btn btn-primary">Süreli rezerve et</button></form><?php endif;?>
<p class="small text-secondary mt-3">Süre dolduğunda çalışan worker rezervasyonu bırakır. Süresiz rezervasyon bırakma işlemi bu kayıtları etkilemez.</p>
<?php foreach($manualReservations as $reservation):?><div class="border-top py-2 d-flex flex-wrap align-items-center gap-2"><span class="me-auto"><?=V::e($reservation['sku'].' · '.$reservation['warehouse'].' · '.$reservation['quantity'].' adet · '.$reservation['expires_at'])?></span><?php if(\KodPazar\Core\Permissions::allows($user,'inventory',true)):?><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="release-timed"><input type="hidden" name="id" value="<?=V::e($reservation['id'])?>"><button class="btn btn-outline-secondary btn-sm">Bırak</button></form><?php endif;?></div><?php endforeach;?></section>
