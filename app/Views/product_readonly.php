<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mb-4" data-readonly-product>
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <h2 class="mb-0">Ürün bilgileri</h2><span class="badge text-bg-secondary">Salt okunur</span>
    </div>
    <dl class="row mb-0">
        <?php foreach(['name'=>'Ürün adı','sku'=>'SKU','cost'=>'Alış fiyatı (TL)','price'=>'Satış fiyatı (TL)'] as $key=>$label):?>
        <dt class="col-sm-5"><?=V::e($label)?></dt><dd class="col-sm-7"><?=V::e($product[$key]??'')?></dd>
        <?php endforeach;?>
        <?php foreach(['category_id'=>['Kategori',$categories],'brand_id'=>['Marka',$brands]] as $key=>[$label,$choices]):$names=array_column($choices,'name','id');?>
        <dt class="col-sm-5"><?=V::e($label)?></dt><dd class="col-sm-7"><?=V::e($names[$product[$key]??0]??'—')?></dd>
        <?php endforeach;?>
        <dt class="col-sm-5">Durum</dt><dd class="col-sm-7"><?=$product['active']?'Aktif':'Arşivde'?></dd>
        <?php foreach(\KodPazar\Domain\ProductSpecs::LABELS as $key=>$label):?>
        <dt class="col-sm-5"><?=V::e($label)?></dt><dd class="col-sm-7"><?=V::e($specs[$key]??'0')?></dd>
        <?php endforeach;?>
    </dl>
    <h3 class="h6 mt-3">Açıklama</h3><div class="site-copy"><?=\KodPazar\Domain\DescriptionMarkup::sanitize((string)($product['description']??''))?></div>
</section>
<?php require __DIR__.'/product_attributes.php';require __DIR__.'/product_images.php';?>
<section class="panel mb-4">
    <h2>Varyasyonlar</h2><div class="table-responsive"><table class="table">
        <thead><tr><th>SKU</th><th>Barkod</th><th>Nitelikler</th><th>Alış fiyatı</th><th>Satış fiyatı</th></tr></thead>
        <tbody><?php foreach($variants as $variant):?><tr>
            <td><?=V::e($variant['sku'])?></td><td><?=V::e($variant['barcode'])?></td>
            <td><?php foreach(json_decode($variant['attributes'],true)??[] as $key=>$value):?><span class="badge text-bg-light me-1"><?=V::e($key.': '.(is_scalar($value)?$value:json_encode($value)))?></span><?php endforeach;?></td>
            <td><?=V::e($variant['variant_cost']??$product['cost'])?></td><td><?=V::e($variant['price'])?></td>
        </tr><?php endforeach;?></tbody>
    </table></div>
</section>
