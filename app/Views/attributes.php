<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; ?>
<?php $write=empty($centralLocked)&&Permissions::allows($user,'attributes',true); ?>
<?=\KodPazar\Http\WorkspacePresentation::intro('box','Katalog yönetimi','Nitelikler ve varyasyonlar','Ürün seçenekleri, nitelik değerleri ve kategori kurallarını yönetin.')?>
<div class="row g-3">
    <div class="col-lg-5">
        <?php if($write):?><section class="panel mb-3">
            <h2>Yeni nitelik</h2>
            <form method="post"><?=V::csrf()?><input type="hidden" name="action" value="attribute-add">
                <?=V::field('name','Nitelik adı')?>
                <label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="variation" value="1"> Varyasyon oluşturan nitelik</label>
                <button class="btn btn-primary">Oluştur</button>
            </form>
        </section><?php endif;?>
        <section class="panel">
            <h2>Kategori kuralları</h2>
            <p class="small text-secondary">Bir kategoriye bağlanmamış nitelik tüm kategorilerde kullanılabilir. Bağlanan nitelik yalnız seçilen kategorilerde görünür.</p>
            <?php if($write&&$categories&&$attributes):?><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="rule-save">
                <?=V::options('category_id','Kategori',$categories)?><?=V::options('attribute_id','Nitelik',$attributes)?>
                <label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="required" value="1"> Yayınlamada zorunlu</label>
                <button class="btn btn-primary">Kuralı kaydet</button>
            </form><?php endif;?>
            <?php foreach($rules as $rule):?><div class="border-top pt-2 mt-2 d-flex align-items-center gap-2"><span class="me-auto"><?=V::e($rule['category'].' / '.$rule['attribute'])?><?=$rule['required']?' · Zorunlu':''?></span>
                <?php if($write):?><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="rule-remove"><input type="hidden" name="category_id" value="<?=V::e($rule['category_id'])?>"><input type="hidden" name="attribute_id" value="<?=V::e($rule['attribute_id'])?>"><button class="btn btn-outline-danger btn-sm">Kaldır</button></form><?php endif;?>
            </div><?php endforeach;?>
        </section>
    </div>
    <div class="col-lg-7"><section class="panel">
        <h2>Nitelikler ve değerler</h2>
        <?php if(!$attributes):?><div class="empty-state">Henüz nitelik yok.</div><?php endif;?>
        <?php foreach($attributes as $attribute):?><div class="workspace-record border rounded p-3 mb-3">
            <div class="d-flex align-items-center justify-content-between gap-2"><h3 class="h6 mb-0"><?=V::e($attribute['name'])?></h3><span class="badge text-bg-light"><?=$attribute['variation']?'Varyasyon':'Ürün özelliği'?></span></div>
            <?php if($write):?><form method="post" class="mt-3"><?=V::csrf()?><input type="hidden" name="action" value="rename"><input type="hidden" name="kind" value="attribute"><input type="hidden" name="id" value="<?=V::e($attribute['id'])?>"><?=V::field('name','Nitelik adı','text',$attribute['name'])?><button class="btn btn-outline-secondary btn-sm">Yeniden adlandır</button></form><?php endif;?>
            <div class="d-flex flex-wrap gap-2 my-3"><?php foreach($attribute['values'] as $value):?><span class="border rounded px-2 py-1 d-inline-flex align-items-center gap-2"><?=V::e($value['name'])?>
                <?php if($write):?><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="remove"><input type="hidden" name="kind" value="attribute_value"><input type="hidden" name="id" value="<?=V::e($value['id'])?>"><button class="btn btn-sm btn-outline-danger" aria-label="<?=V::e($value['name'].' sil')?>">×</button></form><?php endif;?>
            </span><?php endforeach;?></div>
            <?php if($write):?><details class="mb-3"><summary>Değerleri yeniden adlandır</summary><?php foreach($attribute['values'] as $value):?><form method="post" class="border-top pt-2 mt-2"><?=V::csrf()?><input type="hidden" name="action" value="rename"><input type="hidden" name="kind" value="attribute_value"><input type="hidden" name="id" value="<?=V::e($value['id'])?>"><?=V::field('name','Değer adı','text',$value['name'])?><button class="btn btn-outline-secondary btn-sm">Kaydet</button></form><?php endforeach;?></details><form method="post"><?=V::csrf()?><input type="hidden" name="action" value="value-add"><input type="hidden" name="attribute_id" value="<?=V::e($attribute['id'])?>"><label class="form-label">Yeni değer<input class="form-control" name="name" required maxlength="120"></label> <button class="btn btn-outline-primary btn-sm">Ekle</button></form>
            <?php if(!$attribute['values']):?><form method="post" class="mt-2"><?=V::csrf()?><input type="hidden" name="action" value="remove"><input type="hidden" name="kind" value="attribute"><input type="hidden" name="id" value="<?=V::e($attribute['id'])?>"><button class="btn btn-outline-danger btn-sm">Kullanılmayan niteliği sil</button></form><?php endif;endif;?>
        </div><?php endforeach;?>
    </section></div>
</div>
