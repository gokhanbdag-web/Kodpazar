<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; ?>
<section class="panel mb-4">
    <h2>Ürün görselleri</h2>
    <div class="row g-3 mb-3">
        <?php foreach($images as $image):?>
        <div class="col-6 col-lg-3">
            <div class="border rounded p-2">
                <img src="<?=V::e(V::url('product-image',['id'=>$image['id']]))?>" class="img-fluid rounded" alt="Ürün görseli" loading="lazy">
                <?php if(Permissions::allows($user,'product',true)):?>
                <form method="post" class="mt-2">
                    <?=V::csrf()?><input type="hidden" name="id" value="<?=V::e($product['id'])?>"><input type="hidden" name="image_id" value="<?=V::e($image['id'])?>">
                    <label class="form-label">Sıra<input class="form-control form-control-sm" type="number" name="position" min="0" value="<?=V::e($image['position'])?>"></label>
                    <button class="btn btn-outline-primary btn-sm" name="action" value="image-position">Kaydet</button>
                    <button class="btn btn-outline-danger btn-sm" name="action" value="image-remove">Sil</button>
                </form>
                <?php endif;?>
            </div>
        </div>
        <?php endforeach;?>
    </div>
    <?php if(Permissions::allows($user,'product',true)):?>
    <form method="post" enctype="multipart/form-data">
        <?=V::csrf()?><input type="hidden" name="id" value="<?=V::e($product['id'])?>"><input type="hidden" name="action" value="image-add">
        <label class="form-label d-block">Görsel (JPEG, PNG, WebP; en fazla 5 MB)<input type="file" class="form-control" name="image" accept="image/jpeg,image/png,image/webp" required></label>
        <?=V::options('variant_id','Varyasyon (isteğe bağlı)',array_map(static fn($v)=>['id'=>$v['id'],'name'=>$v['sku']],$variants),null,true)?>
        <button class="btn btn-primary">Görsel yükle</button>
    </form>
    <?php endif;?>
</section>
