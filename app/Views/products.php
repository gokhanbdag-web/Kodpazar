<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; $write=Permissions::allows($user,'products',true);?>
<?=\KodPazar\Http\WorkspacePresentation::intro('box','Katalog yönetimi','Ürün kataloğunuz','Mevcut ürünlerinizi bulun, filtreleyin ve yetkili işlemleri uygulayın.',($write)?['#new-product'=>'+ Yeni ürün','#catalog-transfer'=>'Toplu aktarım']:['#catalog-transfer'=>'Dışa aktarım'])?>



<?php if($publication):?><section class="panel mb-3"><h2>Toplu yayın sonucu</h2><p><?=V::e($publication['queued'])?> iş kuyruğa alındı.</p><?php foreach($publication['errors'] as $error):?><p class="small text-danger"><?=V::e('Ürün #'.$error['product'].' / Mağaza #'.$error['connection'].': '.$error['message'])?></p><?php endforeach;?></section><?php endif;?>
<section class="panel workspace-list" data-workspace-list>
    <div class="workspace-list-heading"><h2>Ürün kataloğu</h2><span class="workspace-count"><?=count($rows)?> kayıt / sayfa</span></div>
    <form method="get" class="row g-2 align-items-end mb-3"><input type="hidden" name="r" value="products">
        <div class="col-lg-4"><?=V::field('q','Ürün, SKU veya barkod ara','text',$_GET['q']??'',false)?></div>
        <?php if(!empty($centralLocked)):?><div class="col-lg-5"><?php require __DIR__.'/central_catalog_filters.php';?></div><?php else:?>
        <div class="col-lg-3"><?=V::options('category_id','Kategori',$categories,$_GET['category_id']??null,true)?></div>
        <div class="col-lg-3"><?=V::options('brand_id','Marka',$brands,$_GET['brand_id']??null,true)?></div><?php endif;?><div class="col-lg-6"><?php require __DIR__.'/catalog_resource_filters.php';?></div>
        <div class="col-lg-2"><?=V::options('active','Durum',[['id'=>'1','name'=>'Aktif'],['id'=>'0','name'=>'Arşivde']],$_GET['active']??null,true)?></div>
        <div class="col-12"><button class="btn btn-outline-primary">Filtrele</button> <a class="btn btn-link" href="<?=V::e(V::url('products'))?>">Temizle</a></div>
    </form>
    <?php if($write):?><form method="post"><?=V::csrf()?> <?php endif;?>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Ürün tablosu, yatay kaydırılabilir"><table class="table align-middle catalog-data-table"><thead><tr><?php if($write):?><th>Seç</th><?php endif;?><th>SKU</th><th>Ürün</th><th>Tür / durum</th><th>Satış fiyatı</th><th></th></tr></thead><tbody>
    <?php foreach($rows as $r):?><tr><?php if($write):?><td><input type="checkbox" class="form-check-input" name="ids[]" value="<?=V::e($r['id'])?>" aria-label="<?=V::e($r['sku'].' seç')?>"></td><?php endif;?><td><?=V::e($r['sku'])?></td><td><span><?=V::e($r['name'])?></span><div class="small text-secondary"><?=V::e(($r['category']??'').' · '.($r['brand']??''))?></div></td><td><?=V::e((int)$r['variant_count']>1?'Varyasyonlu':'Tek varyasyon')?> · <?=!empty($r['cost_pending'])?'Maliyet onayı bekliyor':($r['active']?'Aktif':'Arşivde')?></td><td><?=V::e($r['price'])?> TL</td><td><a class="btn btn-sm btn-outline-secondary" href="<?=V::e(V::url('product',['id'=>$r['id']]))?>"><?=$write?'Düzenle':'Görüntüle'?></a></td></tr><?php endforeach;?>
    </tbody></table></div>
    <?php if(!$rows):?><div class="empty-state">Ürün bulunamadı.</div><?php endif;?>
    <?php if($write):?><div class="row align-items-end g-2"><div class="col-md-5"><?=V::field('bulk_price','Seçilen ürün ve tüm varyasyonlarına yeni fiyat (TL)','text','',false)?></div><div class="col-md-7 mb-3"><button class="btn btn-outline-primary" name="action" value="bulk-price">Seçilenlerin fiyatını güncelle</button></div></div>
    <div class="d-flex flex-wrap gap-2 mb-3"><button class="btn btn-outline-secondary" name="action" value="bulk-archive">Arşivle</button><button class="btn btn-outline-secondary" name="action" value="bulk-activate">Aktifleştir</button><button class="btn btn-outline-danger" name="action" value="bulk-delete">Arşivlenmiş ve bağlı kaydı olmayanları sil</button></div>
    <?php if($targets):?><details class="border rounded p-3"><summary>Seçilen ürünleri mağazalara yayınla</summary><?php foreach($targets as $target):?><label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="targets[]" value="<?=V::e($target['id'])?>"> <?=V::e($target['module_name'].' / '.$target['name'])?></label><?php endforeach;?><button class="btn btn-primary mt-3" name="action" value="bulk-publish">Yayın kuyruğuna al</button></details><?php endif;?>
    </form><?php endif;?>
    <?php if(count($rows)===50):?><a class="btn btn-outline-secondary" href="<?=V::e(V::url('products',['before'=>$rows[49]['id'],'q'=>$_GET['q']??'','category_id'=>$_GET['category_id']??'','brand_id'=>$_GET['brand_id']??'','global_category_filter'=>$_GET['global_category_filter']??'','global_brand_filter'=>$_GET['global_brand_filter']??'','active'=>$_GET['active']??'','warehouse_id'=>$_GET['warehouse_id']??'','connection_id'=>$_GET['connection_id']??'']))?>">Sonraki 50 ürün</a><?php endif;?>
</section>

<?php if($write):?><section id="new-product" data-workspace-create class="panel mb-4 mt-4"><h2>Yeni ürün</h2><?php require __DIR__.'/global_create_search.php';?><form method="post"><?=V::csrf()?><?php require __DIR__.'/product_fields.php';require __DIR__.'/global_create_select.php';require __DIR__.'/targets.php';?><button class="btn btn-primary">Ürünü kaydet</button></form></section><?php endif;?>
<?php require __DIR__.'/catalog_transfer.php';?>
