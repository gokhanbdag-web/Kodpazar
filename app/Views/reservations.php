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
