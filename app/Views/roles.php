<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; use KodPazar\Core\Permissions; ?>
<section class="panel mt-4">
    <h2>Roller ve yetkiler</h2>
    <?php foreach(array_merge([['id'=>0,'name'=>'','permissions'=>[]]],$roles) as $role):?>
        <details class="border rounded p-3 mb-3" <?=$role['id']?'':'open'?>>
            <summary><?=V::e($role['id']?$role['name']:'Yeni rol')?></summary>
            <form method="post" class="mt-3">
                <?=V::csrf()?>
                <input type="hidden" name="action" value="role-save">
                <input type="hidden" name="role_id" value="<?=V::e($role['id'])?>">
                <?=V::field('name','Rol adı','text',$role['name'])?>
                <?php foreach(Permissions::LABELS as $permission=>$label):?>
                <label class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="permissions[]" value="<?=V::e($permission)?>" <?=in_array($permission,$role['permissions'],true)?'checked':''?>>
                    <span class="form-check-label"><?=V::e($label)?></span>
                </label>
                <?php endforeach;?>
                <button class="btn btn-primary mt-2">Rolü kaydet</button>
            </form>
        </details>
    <?php endforeach;?>
    <h2>Personele rol ata</h2>
    <?php foreach($rows as $person):if($person['role']!=='staff')continue;?>
    <form method="post" class="border-bottom pb-3 mb-3">
        <?=V::csrf()?>
        <input type="hidden" name="action" value="role-assign">
        <input type="hidden" name="user_id" value="<?=V::e($person['id'])?>">
        <?=V::options('role_id',$person['email'],array_merge([['id'=>0,'name'=>'Varsayılan personel yetkileri']],$roles),$person['role_id']??0)?>
        <button class="btn btn-outline-primary btn-sm">Yetkiyi kaydet</button>
    </form>
    <?php endforeach;?>
</section>
