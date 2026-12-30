<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;
$profileOptions=array_map(static fn($p)=>['id'=>$p['profile_key'].'@'.$p['revision'],'name'=>$p['name'].' · '.$p['profile_key'].' v'.$p['revision']],$profiles);
foreach($starter_profiles as $key=>$p)$profileOptions[]=['id'=>'starter:'.$key,'name'=>$p['name'].' · kaynak şablonu'];
$selection=$preview??$draft;
$branchOptions=array_values(array_filter($categories,static fn($c)=>(bool)$c['has_children']));
?>
<section class="panel">
    <p><a href="<?=V::e(V::url('hub-admin'))?>">Universal Hub yönetimine dön</a></p>
    <h2>Hedef için merkezi kapsamı seç</h2>
    <p>Seçili köklerin güncel, onaylı, seçilebilir alt kategorileri dahil edilir. Hariç tutulan dallar atlanır. Profil yalnız kaydedildiği kimlikleri içerir; izin veya tarife değildir. Önizleme mevcut hedef kapsamının tamamının yerine geçecek farkı gösterir.</p>
    <?php if(!$targets):?><p>Önce kayıtlı kendi pazaryeri hedefini onaylayın.</p><?php else:?>
    <form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="preview">
        <?=V::options('app_id','Hedef pazaryeri',$targets,$selection['app_id']??null)?>
        <?=V::options('profile','Başlangıç profili',$profileOptions,$selection['profile']??null,true)?>
        <input type="hidden" name="category_page" value="<?=V::e($category_page)?>">
        <input type="hidden" name="category_parent" value="<?=V::e($category_parent)?>">
        <?=V::field('search','Türkçe kategori adı veya #merkezi kimlik','text',$query,false)?>
        <button class="btn btn-outline-primary" name="browse" value="search">Kategorileri bul</button>
        <button class="btn btn-outline-primary" name="browse" value="root">Kök dallar</button>
        <?php if($branchOptions):?>
        <?=V::options('branch_id','Alt dalları aç',$branchOptions,null,true)?>
        <button class="btn btn-outline-primary" name="browse" value="open">Dalı aç</button>
        <?php endif;?>
        <p class="mt-3"><?=V::e($category_branch['name']??'Kökler / arama')?> · <?=V::e($category_total)?> sonuç · sayfa <?=V::e($category_page)?></p>
        <?php if($category_page>1):?><button class="btn btn-outline-primary" name="browse" value="previous">Önceki sayfa</button><?php endif;?>
        <?php if($category_has_next):?><button class="btn btn-outline-primary" name="browse" value="next">Sonraki sayfa</button><?php endif;?>
        <p>Birikmiş seçim: <?=V::e(count($selection['roots']??[]))?> dal, <?=V::e(count($selection['singles']??[]))?> tekil kategori, <?=V::e(count($selection['exclusions']??[]))?> istisna<?=!empty($selection['exclusions'])?' · Kısmi kapsam (istisnalar var)':''?>.</p>
        <p>Bu sayfadan eklenen seçimler arama ve sayfa değişiminde aşağıdaki kimlik alanlarına taşınır. Birikmiş kimlikleri düzenleyebilir veya seçimi temizleyebilirsiniz.</p>
        <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="include_all" value="1" <?=($selection['include_all']??false)?'checked':''?>> Bu hedefin mevcut onaylı seçilebilir kapsamının tümünü koru (başka hedefe veya sektöre izin vermez).</label>
        <div class="mb-3"><label class="form-label" for="root-ids">Dahil edilecek dallar (çoklu seçim)</label><select class="form-select" id="root-ids" name="root_ids[]" multiple size="8">
            <?php foreach($categories as $c):?><option value="<?=V::e($c['id'])?>"><?=V::e($c['name'].' (#'.$c['id'].')')?></option><?php endforeach;?>
        </select></div>
        <?=V::field('roots_text','Birikmiş dahil edilecek kök kimlikleri (virgülle ayırın)','text',implode(',',$selection['roots']??[]),false)?>
        <div class="mb-3"><label class="form-label" for="single-ids">Yalnız tekil seçilebilir kategori ekle (alt dallar dahil edilmez)</label><select class="form-select" id="single-ids" name="single_ids[]" multiple size="6">
            <?php foreach($categories as $c):if(!(bool)$c['selectable'])continue;?><option value="<?=V::e($c['id'])?>"><?=V::e($c['name'].' (#'.$c['id'].')')?></option><?php endforeach;?>
        </select></div>
        <?=V::field('singles_text','Birikmiş tekil kategori kimlikleri','text',implode(',',$selection['singles']??[]),false)?>
        <div class="mb-3"><label class="form-label" for="exclude-ids">Hariç tutulacak dallar (çoklu seçim)</label><select class="form-select" id="exclude-ids" name="exclude_ids[]" multiple size="6">
            <?php foreach($categories as $c):?><option value="<?=V::e($c['id'])?>"><?=V::e($c['name'].' (#'.$c['id'].')')?></option><?php endforeach;?>
        </select></div>
        <?=V::field('exclude_text','Diğer hariç tutulan kök kimlikleri (virgülle ayırın)','text',implode(',',$selection['exclusions']??[]),false)?>
        <button class="btn btn-outline-primary" name="browse" value="clear">Seçimi temizle</button>
        <button class="btn btn-primary">Tam kapsamı önizle</button>
    </form>
    <?php endif;?>
</section>
<?php if($profile_history):?>
<section class="panel mt-3" id="catalog-profile-history">
    <h2>Kaydedilmiş profil sürümleri</h2>
    <p>İptal işlemi o anahtara ait bütün sürümleri kullanıma kapatır; geçmiş kayıtları silmez. Yeni seçim, aynı anahtarla yeni bir sürüm olarak kaydedilebilir.</p>
    <table class="table">
        <thead><tr><th>Profil</th><th>Sürüm</th><th>Durum</th><th>İşlem</th></tr></thead>
        <tbody><?php foreach($profile_history as $item):?>
            <tr>
                <td><?=V::e($item['name'].' · '.$item['profile_key'])?></td>
                <td><?=V::e($item['revision'])?></td>
                <td><?=V::e(match($item['state']){'created'=>'Etkin','cancelled'=>'İptal edildi','restore_quarantine'=>'Geri yükleme karantinası',default=>'Geçmiş doğrulaması gerekli'})?></td>
                <td>
                    <?php if($item['state']==='created'):?>
                    <form method="post" class="d-inline"><?=V::csrf()?><input type="hidden" name="action" value="export-profile"><input type="hidden" name="profile_key" value="<?=V::e($item['profile_key'])?>"><input type="hidden" name="profile_revision" value="<?=V::e($item['revision'])?>">
                        <label class="form-check"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Dışa aktarmayı onaylıyorum</label><button class="btn btn-outline-primary">JSON dışa aktar</button>
                    </form>
                    <?php if((int)$item['revision']===(int)$item['latest_revision']):?>
                    <form method="post" class="d-inline"><?=V::csrf()?><input type="hidden" name="action" value="cancel-profile"><input type="hidden" name="profile_key" value="<?=V::e($item['profile_key'])?>"><input type="hidden" name="expected_revision" value="<?=V::e($item['latest_revision'])?>">
                        <label class="form-check"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Tüm sürümleri iptal et</label><button class="btn btn-outline-danger">Profili iptal et</button>
                    </form>
                    <?php endif;?>
                    <?php else:?>—<?php endif;?>
                </td>
            </tr>
        <?php endforeach;?></tbody>
    </table>
</section>
<?php endif;?>
<?php if($preview): $hidden=static function(array $p): void {?>
    <input type="hidden" name="app_id" value="<?=V::e($p['app_id'])?>">
    <input type="hidden" name="roots_text" value="<?=V::e(implode(',',$p['roots']))?>">
    <input type="hidden" name="exclude_text" value="<?=V::e(implode(',',$p['exclusions']))?>">
    <input type="hidden" name="profile" value="<?=V::e($p['profile'])?>">
    <input type="hidden" name="singles_text" value="<?=V::e(implode(',',$p['singles']))?>">
    <input type="hidden" name="include_all" value="<?=$p['include_all']?'1':'0'?>">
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
    <h3>Seçili yollar</h3><ul><?php foreach($preview['preview_paths'] as $p):?><li><?=V::e('#'.$p['id'].' · '.$p['path'])?></li><?php endforeach;?></ul>
    <?php if($preview['removed_preview']):?><h3>Kaldırılacak kapsam</h3><ul><?php foreach($preview['removed_preview'] as $p):?><li><?=V::e('#'.$p['id'].' · '.$p['name'])?></li><?php endforeach;?></ul><?php endif;?>
    <?php if($preview['excluded_preview']):?><h3>Hariç tutulanlar</h3><ul><?php foreach($preview['excluded_preview'] as $p):?><li><?=V::e('#'.$p['id'].' · '.$p['name'])?></li><?php endforeach;?></ul><?php endif;?>
    <p>Önizleme sayfası <?=V::e($preview['preview_page'])?> / <?=V::e($preview['preview_pages'])?></p>
    <?php if($preview['preview_pages']>1):?>
    <form method="post" id="catalog-preview-page"><?=V::csrf()?><?php $hidden($preview);?><input type="hidden" name="action" value="preview-page">
        <?php if($preview['preview_page']>1):?><button class="btn btn-outline-primary" name="preview_page" value="<?=V::e($preview['preview_page']-1)?>">Önceki önizleme</button><?php endif;?>
        <?php if($preview['preview_page']<$preview['preview_pages']):?><button class="btn btn-outline-primary" name="preview_page" value="<?=V::e($preview['preview_page']+1)?>">Sonraki önizleme</button><?php endif;?>
    </form>
    <?php endif;?>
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
