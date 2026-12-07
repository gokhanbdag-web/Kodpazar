<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; ?>
<section class="panel mb-4">
    <div class="d-flex justify-content-between align-items-center gap-2">
        <h2>Toplu ürün aktarımı</h2>
        <a class="btn btn-outline-secondary btn-sm" href="<?=V::e(V::url('products',['export'=>'csv']))?>">CSV indir</a>
    </div>
    <?php if(Permissions::allows($user,'products',true)):?>
    <p class="small text-secondary">UTF-8, noktalı virgülle ayrılmış CSV: sku;name;barcode;cost;price;description. Mevcut SKU üzerine yazılmaz.</p>
    <form method="post" enctype="multipart/form-data">
        <?=V::csrf()?><input type="hidden" name="action" value="import">
        <input class="form-control mb-2" type="file" name="catalog" accept=".csv,text/csv" required aria-label="CSV dosyası">
        <button class="btn btn-primary btn-sm">Ürünleri içe aktar</button>
    </form>
    <?php endif;?>
    <?php if($import!==null):?>
    <div class="alert alert-info mt-3"><?=V::e($import['created'])?> ürün eklendi, <?=count($import['errors'])?> satır başarısız.</div>
    <?php foreach($import['errors'] as $error):?><div class="small text-danger">Satır <?=V::e($error['line'])?>: <?=V::e($error['message'])?></div><?php endforeach;?>
    <?php endif;?>
</section>
