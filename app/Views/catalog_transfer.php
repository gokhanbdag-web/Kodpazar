<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; ?>
<section class="panel mt-4 mb-4" id="catalog-transfer" data-catalog-transfer>
    <div class="d-flex justify-content-between align-items-center gap-2">
        <h2>Toplu ürün aktarımı</h2>
        <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary btn-sm" href="<?=V::e(V::url('products',['export'=>'csv']))?>">Ürün CSV</a><a class="btn btn-outline-primary btn-sm" href="<?=V::e(V::url('products',['export'=>'xlsx']))?>">Ürün Excel</a><a class="btn btn-outline-secondary btn-sm" href="<?=V::e(V::url('products',['export'=>'csv','kind'=>'variants']))?>">Varyasyon CSV</a><a class="btn btn-outline-primary btn-sm" href="<?=V::e(V::url('products',['export'=>'xlsx','kind'=>'variants']))?>">Varyasyon Excel</a><a class="btn btn-outline-primary btn-sm" href="<?=V::e(V::url('products',['export'=>'xlsx','kind'=>'central-variants']))?>">Merkezi varyasyon Excel</a><a class="btn btn-outline-secondary btn-sm" href="<?=V::e(V::url('products',['export'=>'csv','kind'=>'central-variants']))?>">Merkezi varyasyon CSV</a></div>
    </div>
    <?php if(Permissions::allows($user,'products',true)):?>
    <p class="small text-secondary">CSV (UTF-8, noktalı virgül) veya XLSX: sku;name;barcode;cost;price;description (merkezi kimlikler için global_category_id ve isteğe bağlı global_brand_id; kilitli katalogda yeni ürün için merkezi kategori zorunlu). Varyasyon dosyası: product_sku;sku;barcode;price;attributes (JSON). Merkezi varyasyon için son sütun attribute_values (nitelik ID → değer ID JSON). Güncelleme açıkça seçilirse yalnız mevcut SKU düzenlenir.</p>
    <form method="post" enctype="multipart/form-data">
        <?=V::csrf()?><input type="hidden" name="action" value="import">
        <input class="form-control mb-2" type="file" name="catalog" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required aria-label="CSV dosyası">
        <?=V::options('import_kind','Kayıt türü',[['id'=>'products','name'=>'Ürün'],['id'=>'variants','name'=>'Varyasyon'],['id'=>'central-variants','name'=>'Merkezi varyasyon']])?><?=V::options('import_mode','Aktarım türü',[['id'=>'create','name'=>'Yalnız yeni ürün oluştur'],['id'=>'update','name'=>'Yalnız mevcut SKU güncelle']])?><button class="btn btn-primary btn-sm">Dosyayı içe aktar</button>
    </form>
    <?php endif;?>
    <?php if($import!==null):?>
    <div class="alert alert-info mt-3"><?=V::e($import['created'])?> kayıt eklendi, <?=V::e($import['updated']??0)?> kayıt güncellendi, <?=count($import['errors'])?> satır başarısız.</div>
    <?php foreach($import['errors'] as $error):?><div class="small text-danger">Satır <?=V::e($error['line'])?>: <?=V::e($error['message'])?></div><?php endforeach;?>
    <?php endif;?>
</section>
