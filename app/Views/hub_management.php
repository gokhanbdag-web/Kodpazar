<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel">
    <h2>Uygulama ve mağaza bağlantıları</h2>
    <?php if(!$connections):?><p>Etkin ve yetkilendirilmiş Hub bağlantısı bulunmuyor.</p><?php else:?>
    <form method="get" action="/panel/">
        <input type="hidden" name="r" value="hub-management">
        <?=V::options('connection_id','Mağaza bağlantısı',$connections,$connection,true)?>
        <button class="btn btn-primary">Bağlantıyı aç</button>
    </form>
    <?php endif;?>
</section>
<?php if($selected): $meta=$selected['metadata'];?>
<section class="panel mt-3">
    <h2><?=V::e($selected['name'])?></h2>
    <dl><dt>Sektör</dt><dd><?=V::e($meta['sector'])?></dd><dt>Modül / sürüm</dt><dd><?=V::e($meta['module'].' / '.$meta['module_version'])?></dd><dt>Kimlik türü</dt><dd><?=V::e($meta['auth'])?></dd><dt>Sağlık bilgisi</dt><dd><?=V::e($meta['health'])?></dd></dl>
    <h3>Yetkili yetenekler</h3>
    <ul><?php foreach($meta['operations'] as $op):if(!$op['ui'])continue;?><li><?=V::e($op['label'])?></li><?php endforeach;?></ul>
    <?php if($meta['fields']):?><h3>Bağlantı alanları</h3><ul><?php foreach($meta['fields'] as $field):?><li><?=V::e($field['label'])?><?= $field['required']?' (zorunlu)':''?><?= $field['write_only']?' — yalnız yazma':''?></li><?php endforeach;?></ul><?php endif;?>
    <?php if($stockSource&&$stockSource['pool']!==null&&($meta['operations']['sync_stock']['ui']??false)):?>
    <h3>Fiziksel stok kaynağı</h3><p>İncelenmiş havuz: <?=V::e($stockSource['pool'])?> · <?= $stockSource['cutoff']?'Kaynak kesilmiş':($stockSource['registered']?'Onaylı':'Sahip onayı bekliyor')?></p>
    <?php if($stockSource['cutoff']&&$stockSource['review_ref']!==null):?>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="stock-recover"><input type="hidden" name="connection_id" value="<?=V::e($connection)?>"><input type="hidden" name="review_ref" value="<?=V::e($stockSource['review_ref'])?>">
        <p>Operatör incelemesi hazır. Her mevcut SKU için daha yeni kaynak stok sürümü ve yeni yazma delegasyonları gerekir.</p>
        <label class="form-check"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> İncelenen kaynağı yeniden etkinleştirmeyi onaylıyorum.</label>
        <button class="btn btn-primary">Stok kaynağını kurtar</button>
    </form><?php elseif($stockSource['cutoff']):?><p>Kesilmiş kaynak için yeni operatör incelemesi bekleniyor.</p><?php endif;?>
    <?php if(!$stockSource['registered']&&!$stockSource['cutoff']):?>
    <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="stock-register"><input type="hidden" name="connection_id" value="<?=V::e($connection)?>"><input type="hidden" name="pool_ref" value="<?=V::e($stockSource['pool'])?>">
        <label class="form-check"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> İncelenmiş tek fiziksel stok kaynağını onaylıyorum.</label>
        <button class="btn btn-primary">Stok kaynağını onayla</button>
    </form><?php endif;?>
    <?php endif;?>
    <h3>Yetki oluştur</h3>
    <form method="post"><?=V::csrf()?>
        <input type="hidden" name="connection_id" value="<?=V::e($connection)?>"><input type="hidden" name="action" value="delegate">
        <?=V::field('subject','Yetkili uygulama kullanıcı referansı')?>
        <?php $scopes=[['id'=>'connection.read','name'=>'Salt okunur keşif']];if($meta['operations']['category_map']['ui']??false)$scopes[]=['id'=>'category.manage','name'=>'Kategori hedefi yönetimi'];if($meta['auth']!=='none')$scopes[]=['id'=>'credential.write','name'=>'Kimlik bilgisi yazma'];if(($stockSource['registered']??false)&&($meta['operations']['sync_stock']['ui']??false)){$scopes[]=['id'=>'stock.write','name'=>'Kaynak stok snapshot'];$scopes[]=['id'=>'projection.write','name'=>'Stok projeksiyonu ve kesme'];}?>
        <?=V::options('scope','Delegasyon kapsamı',$scopes)?>
        <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Uygulama yetkisini beş dakika için onaylıyorum.</label>
        <button class="btn btn-outline-primary">Yetki oluştur</button>
    </form>
    <form method="post" class="mt-3"><?=V::csrf()?>
        <input type="hidden" name="connection_id" value="<?=V::e($connection)?>"><input type="hidden" name="action" value="delegate-revoke">
        <?=V::field('grant','İptal edilecek delegasyon kimliği')?>
        <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Delegasyonu iptal ediyorum.</label>
        <button class="btn btn-outline-danger">Yetkiyi iptal et</button>
    </form>
</section>
<?php if($meta['type']==='marketplace'&&($meta['operations']['category_map']['ui']??false)):?>
<section class="panel mt-3">
    <h2>Kategori hedefleme ve eşleme</h2>
    <p>Merkezi katalogdaki doğrulanmış eşlemeler ve yalnız bu mağazaya izin verilen kategoriler. Onay, ürün yayınlamaz.</p>
    <?php if(!$targets):?><p>Bu bağlantıda uygun doğrulanmış eşleme yok.</p><?php else:?>
    <?php foreach($targets as $target):?>
    <div class="border-bottom py-3">
        <p><strong><?=V::e($target['name'])?></strong> → <?=V::e($target['external_id'])?> · <?= $target['selected']?'Onaylı ve güncel':'Seçilmemiş / yeniden onay gerekli'?></p>
        <form method="post"><?=V::csrf()?>
            <input type="hidden" name="connection_id" value="<?=V::e($connection)?>"><input type="hidden" name="action" value="preview"><input type="hidden" name="mapping_id" value="<?=V::e($target['id'])?>">
            <button class="btn btn-outline-primary">Önizle</button>
        </form>
        <?php if($target['selected']):?>
        <form method="post" class="mt-2"><?=V::csrf()?>
            <input type="hidden" name="action" value="revoke"><input type="hidden" name="connection_id" value="<?=V::e($connection)?>"><input type="hidden" name="category_id" value="<?=V::e($target['category_id'])?>"><input type="hidden" name="revision" value="<?=V::e($target['target_revision'])?>">
            <label class="form-check"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Hedefi kaldırmayı onaylıyorum.</label>
            <button class="btn btn-outline-danger btn-sm">Hedefi kaldır</button>
        </form>
        <?php endif;?>
    </div>
    <?php endforeach;?>
    <?php if(count($targets)===100):?><a class="btn btn-outline-secondary mt-3" href="<?=V::e(V::url('hub-management',['connection_id'=>$connection,'after'=>end($targets)['id']]))?>">Sonraki kategoriler</a><?php endif;?>
    <?php endif;?>
</section>
<?php endif;?>
<?php if($preview):?>
<section class="panel mt-3" id="hub-preview">
    <h2>Eşleme önizlemesi</h2>
    <dl><dt>Merkezi kategori</dt><dd><?=V::e($preview['category_name'])?></dd><dt>Uzak kategori</dt><dd><?=V::e($preview['external_id'])?></dd><dt>Hedef</dt><dd><?=V::e($selected['name'])?></dd></dl>
    <form method="post"><?=V::csrf()?>
        <input type="hidden" name="action" value="approve"><input type="hidden" name="connection_id" value="<?=V::e($connection)?>"><input type="hidden" name="mapping_id" value="<?=V::e($preview['mapping_id'])?>"><input type="hidden" name="digest" value="<?=V::e($preview['digest'])?>">
        <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Bu mağaza için kategori hedefini onaylıyorum.</label>
        <button class="btn btn-primary">Hedefi kaydet</button>
    </form>
</section>
<?php endif;?>
<?php endif;?>
