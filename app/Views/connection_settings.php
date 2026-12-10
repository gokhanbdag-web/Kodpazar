<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel workspace-list" id="integration-connections">
    <h2>Kayıtlı bağlantılar</h2>
    <?php if(!$settings):?><div class="empty-state">Henüz bağlantı yok.</div><?php endif;?>
    <?php foreach($settings as $account):?>
    <details class="border rounded p-3 mb-3">
        <summary><?=V::e($account['name'])?> · <?=$account['active']?'Aktif':'Pasif'?></summary>
        <form method="post" class="mt-3">
            <?=V::csrf()?><input type="hidden" name="action" value="connection-update">
            <input type="hidden" name="connection_id" value="<?=V::e($account['id'])?>">
            <?=V::field('name','Hesap adı','text',$account['name'])?>
            <p class="text-secondary small">Değiştirmek istemediğiniz alanları boş bırakın. Mevcut API bilgileri tarayıcıya gönderilmez.</p>
            <?php foreach($manifest['fields'] as $key=>$field):?>
            <label class="form-label d-block"><?=V::e($field['label'])?>
                <input class="form-control mb-2" name="fields[<?=V::e($key)?>]" type="<?=($field['secret']??true)?'password':'text'?>" autocomplete="off">
            </label>
            <?php endforeach;?>
            <button class="btn btn-primary btn-sm">Bağlantıyı güncelle</button>
        </form>
        <form method="post" class="mt-2">
            <?=V::csrf()?><input type="hidden" name="action" value="connection-toggle">
            <input type="hidden" name="connection_id" value="<?=V::e($account['id'])?>">
            <button class="btn btn-outline-secondary btn-sm" name="enabled" value="<?=$account['active']?'0':'1'?>"><?=$account['active']?'Pasifleştir':'Aktifleştir'?></button>
        </form>
        <?php if($account['active']&&in_array('test_connection',$manifest['capabilities'],true)):?>
        <form method="post" class="mt-2">
            <?=V::csrf()?><input type="hidden" name="action" value="module-action">
            <input type="hidden" name="connection_id" value="<?=V::e($account['id'])?>">
            <button class="btn btn-outline-primary btn-sm" name="operation" value="test_connection">Bağlantıyı test et</button>
        </form>
        <?php endif;?>
    </details>
    <?php endforeach;?>
</section>
