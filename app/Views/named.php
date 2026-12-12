<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; $write=($route!=='brands'||empty($centralLocked))&&Permissions::allows($user,$route,true); ?>
<?=\KodPazar\Http\WorkspacePresentation::intro('box','Katalog yönetimi','Marka kayıtları',$write?'Katalogdaki markaları yönetin.':'Katalogdaki markaları görüntüleyin.',$write?['#new-name'=>'+ Yeni kayıt']:[])?>
<section class="panel workspace-list" data-workspace-list><h2>Kayıtlar</h2>
<?php if(!$rows):?><div class="empty-state">Henüz kayıt yok.</div><?php endif;foreach($rows as $r):?>
<?php if($write):?><form class="row g-2 align-items-center border-bottom py-2 mx-0" method="post">
    <?=V::csrf()?><input type="hidden" name="id" value="<?=V::e($r['id'])?>">
    <div class="col-12 col-md"><input class="form-control" name="name" aria-label="Ad" value="<?=V::e($r['name'])?>" required></div>
    <div class="col-auto d-flex gap-2 flex-shrink-0" data-record-actions><button class="btn btn-outline-secondary text-nowrap flex-shrink-0" name="action" value="rename">Güncelle</button><button class="btn btn-outline-danger text-nowrap flex-shrink-0" name="action" value="delete">Sil</button></div>
</form><?php else:?><div class="border-bottom py-3" data-readonly-catalog><?=V::e($r['name'])?></div><?php endif;?>
<?php endforeach;?></section>

<?php if($write):?><section class="panel mt-4 mb-4" id="new-name" data-workspace-create><h2>Yeni kayıt</h2><form method="post" action="<?=V::url($route)?>"><?=V::csrf()?><div class="row align-items-end"><div class="col-md-8"><?=V::field('name','Ad')?></div><div class="col-md-4 mb-3"><button class="btn btn-primary">Ekle</button></div></div></form></section><?php endif;?>
