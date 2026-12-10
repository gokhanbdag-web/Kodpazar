<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V; ?>
<section class="panel mt-4">
    <h2>Modül işlemleri</h2>
    <?php foreach($manifest['actions'] as $definition):?>
    <details class="border rounded p-3 mb-3">
        <summary><?=V::e($definition['label'])?></summary>
        <form method="post" class="mt-3">
            <?=V::csrf()?><input type="hidden" name="action" value="module-action">
            <input type="hidden" name="operation" value="<?=V::e($definition['operation'])?>">
            <?=V::options('connection_id','Bağlantı',$connections)?>
            <?php foreach($definition['fields']??[] as $key=>$field):?>
            <?php if(($definition['resource_scope']??'store')==='warehouse'&&$key==='warehouse_id'&&isset($actionWarehouses)):?><?=V::options('values[warehouse_id]',$field['label'],$actionWarehouses)?><?php else:?>
            <label class="form-label d-block"><?=V::e($field['label'])?>
                <input class="form-control mb-2" name="values[<?=V::e($key)?>]" type="<?=V::e($field['type']??'text')?>" <?=($field['type']??'text')==='number'?'step="any"':''?> <?=($field['required']??true)?'required':''?>>
            </label><?php endif;?>
            <?php endforeach;?>
            <button class="btn btn-primary btn-sm">İşlemi kuyruğa al</button>
        </form>
    </details>
    <?php endforeach;?>
</section>
