<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;
$profileOptions=array_map(static fn($p)=>['id'=>$p['profile_key'].'@'.$p['revision'],'name'=>$p['name'].' · '.$p['profile_key'].' v'.$p['revision']],$profiles);
?>
<section class="panel">
    <p><a href="<?=V::e(V::url('hub-admin'))?>">Universal Hub yönetimine dön</a></p>
    <h2>Hedef için merkezi kapsamı seç</h2>
    <p>Seçili köklerin güncel, onaylı, seçilebilir alt kategorileri dahil edilir. Hariç tutulan dallar atlanır. Profil yalnız kaydedildiği kimlikleri içerir; izin veya tarife değildir. Önizleme mevcut hedef kapsamının tamamının yerine geçecek farkı gösterir.</p>
    <form method="get" action="<?=V::e(V::url('hub-admin'))?>">
        <input type="hidden" name="r" value="hub-admin"><input type="hidden" name="catalog" value="1">
        <?=V::field('q','Kategori ara (boş: kökler)','text',$query,false)?>
        <button class="btn btn-outline-primary">Kategorileri bul</button>
    </form>
    <?php if(!$targets):?><p>Önce kayıtlı kendi pazaryeri hedefini onaylayın.</p><?php else:?>
    <form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="preview">
        <?=V::options('app_id','Hedef pazaryeri',$targets,$preview['app_id']??null)?>
        <?=V::options('profile','Başlangıç profili',$profileOptions,$preview['profile']??null,true)?>
        <div class="mb-3"><label class="form-label" for="root-ids">Dahil edilecek dallar (çoklu seçim)</label><select class="form-select" id="root-ids" name="root_ids[]" multiple size="8">
            <?php foreach($categories as $c):?><option value="<?=V::e($c['id'])?>"><?=V::e($c['name'].' (#'.$c['id'].')')?></option><?php endforeach;?>
        </select></div>
        <?=V::field('roots_text','Diğer dahil edilecek kök kimlikleri (virgülle ayırın)','text',implode(',',$preview['roots']??[]),false)?>
        <div class="mb-3"><label class="form-label" for="exclude-ids">Hariç tutulacak dallar (çoklu seçim)</label><select class="form-select" id="exclude-ids" name="exclude_ids[]" multiple size="6">
            <?php foreach($categories as $c):?><option value="<?=V::e($c['id'])?>"><?=V::e($c['name'].' (#'.$c['id'].')')?></option><?php endforeach;?>
        </select></div>
        <?=V::field('exclude_text','Diğer hariç tutulan kök kimlikleri (virgülle ayırın)','text',implode(',',$preview['exclusions']??[]),false)?>
        <button class="btn btn-primary">Tam kapsamı önizle</button>
    </form>
    <?php endif;?>
</section>
<?php if($preview): $hidden=static function(array $p): void {?>
    <input type="hidden" name="app_id" value="<?=V::e($p['app_id'])?>">
    <input type="hidden" name="roots_text" value="<?=V::e(implode(',',$p['roots']))?>">
    <input type="hidden" name="exclude_text" value="<?=V::e(implode(',',$p['exclusions']))?>">
    <input type="hidden" name="profile" value="<?=V::e($p['profile'])?>">
    <input type="hidden" name="digest" value="<?=V::e($p['digest'])?>">
<?php };?>
<section class="panel mt-3" id="catalog-bulk-preview">
    <h2>Tam kapsam önizlemesi — <?=V::e($preview['target_name'])?></h2>
    <dl>
        <dt>Seçili kategori</dt><dd><?=V::e($preview['selected_count'])?></dd>
        <dt>Gerekli yapısal üst düğümler</dt><dd><?=V::e($preview['node_count']-$preview['selected_count'])?></dd>
        <dt>Nitelik / varyasyon kuralı / değer</dt><dd><?=V::e($preview['attribute_count'].' / '.$preview['variation_count'].' / '.$preview['value_count'])?></dd>
        <dt>Eklenecek / kaldırılacak / hariç tutulan</dt><dd><?=V::e(count($preview['add']).' / '.count($preview['remove']).' / '.$preview['excluded_count'])?></dd>
        <dt>Onaylı olmayan dal kayıtları (aktarılmaz)</dt><dd><?=V::e($preview['ineligible_count'])?></dd>
    </dl>
    <h3>Seçili yollar (ilk 100)</h3><ul><?php foreach($preview['preview_paths'] as $p):?><li><?=V::e('#'.$p['id'].' · '.$p['path'])?></li><?php endforeach;?></ul>
    <?php if($preview['removed_preview']):?><h3>Kaldırılacak kapsam (ilk 100)</h3><ul><?php foreach($preview['removed_preview'] as $p):?><li><?=V::e('#'.$p['id'].' · '.$p['name'])?></li><?php endforeach;?></ul><?php endif;?>
    <?php if($preview['excluded_preview']):?><h3>Hariç tutulanlar (ilk 100)</h3><ul><?php foreach($preview['excluded_preview'] as $p):?><li><?=V::e('#'.$p['id'].' · '.$p['name'])?></li><?php endforeach;?></ul><?php endif;?>
    <p>Önizleme tamamı için sürüm ve içerik özeti bağlayıcıdır. Onay sırasında herhangi bir seçim veya şema değişirse işlem reddedilir. Geçmiş sipariş, tarife, stok ve kategori kimliği silinmez.</p>
    <form method="post" id="catalog-bulk-approve"><?=V::csrf()?><?php $hidden($preview);?><input type="hidden" name="action" value="approve">
        <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Bu hedefin mevcut kapsamını önizlemedeki tam kapsam ile değiştirmeyi onaylıyorum.</label>
        <button class="btn btn-primary">Tam kapsamı onayla</button>
    </form>
    <h3>Bu seçimi profil olarak kaydet</h3>
    <p>Hedef kapsamına dokunmadan seçili değişmez kimliklerden yeni profil sürümü oluşturur.</p>
    <form method="post" id="catalog-profile-save"><?=V::csrf()?><?php $hidden($preview);?><input type="hidden" name="action" value="save-profile">
        <?=V::field('profile_key','Profil anahtarı (örneğin perakende)')?>
        <?=V::field('profile_name','Profil adı')?>
        <?=V::field('expected_revision','Mevcut profil sürümü (yeniyse 0)','number','0')?>
        <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Bu seçimi yeni profil sürümü olarak kaydetmeyi onaylıyorum.</label>
        <button class="btn btn-outline-primary">Profil sürümünü kaydet</button>
    </form>
</section>
<?php endif;?>
